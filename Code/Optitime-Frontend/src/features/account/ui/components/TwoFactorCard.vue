<template>
  <SettingsCard
    anchor="us-twoFactor"
    data-reveal
    :description="t('account.twoFactor.subtitle')"
    icon="bi bi-phone-vibrate"
    :note="note"
    note-icon="bi bi-info-circle"
    :revealed="revealed"
    :style="{ '--reveal-delay': `${revealDelay}ms` }"
    :title="t('account.twoFactor.title')"
  >
    <SettingsRow
      align="end"
      :hint="status.enabled ? enabledHint : t('account.twoFactor.scanHint')"
      :index="0"
      :label="t('account.twoFactor.title')"
    >
      <div class="tfc__chips">
        <span class="tfc__chip" :class="{ 'is-on': status.enabled }">
          <span class="tfc__dot" aria-hidden="true"></span>
          {{ status.enabled ? t('account.twoFactor.statusOn') : t('account.twoFactor.statusOff') }}
        </span>
        <span v-if="status.required" class="tfc__chip tfc__chip--required">
          <i class="bi bi-lock-fill" aria-hidden="true"></i>
          {{ t('account.twoFactor.required') }}
        </span>
      </div>
    </SettingsRow>

    <SettingsRow
      v-if="status.enabled"
      align="end"
      :hint="t('account.twoFactor.regenerateBody')"
      :index="1"
      :label="t('account.twoFactor.codesLeft', { count: status.recoveryCodesLeft })"
    >
      <AppActionButton
        icon="bi bi-arrow-repeat"
        :loading="regenerating"
        @click="confirm = 'regenerate'"
      >
        {{ t('account.twoFactor.regenerate') }}
      </AppActionButton>
    </SettingsRow>

    <template #actions>
      <AppActionButton
        v-if="!status.enabled"
        icon="bi bi-shield-plus"
        :loading="loading"
        variant="primary"
        @click="setupOpen = true"
      >
        {{ t('account.twoFactor.enable') }}
      </AppActionButton>
      <AppActionButton
        v-else-if="!status.required"
        icon="bi bi-shield-x"
        :loading="disabling"
        variant="danger"
        @click="confirm = 'disable'"
      >
        {{ t('account.twoFactor.disable') }}
      </AppActionButton>
    </template>
  </SettingsCard>

  <AppDialog :open="setupOpen" :title="t('account.twoFactor.setupTitle')" @close="closeSetup">
    <TwoFactorSetupFlow v-if="setupOpen" :email="authStore.user?.email || ''" @done="finishSetup" />
  </AppDialog>

  <AppDialog
    :open="freshCodes.length > 0"
    :title="t('account.twoFactor.recoveryTitle')"
    @close="freshCodes = []"
  >
    <div class="tfc__codes">
      <p class="tfc__codes-hint">{{ t('account.twoFactor.recoveryHint') }}</p>
      <RecoveryCodes :codes="freshCodes" :email="authStore.user?.email || ''" />
      <div class="tfc__codes-foot">
        <AppActionButton icon="bi bi-check2-all" variant="primary" @click="freshCodes = []">
          {{ t('account.twoFactor.done') }}
        </AppActionButton>
      </div>
    </div>
  </AppDialog>

  <AppConfirmDialog
    :open="confirm === 'disable'"
    :title="t('account.twoFactor.disableTitle')"
    :message="t('account.twoFactor.disableBody')"
    :confirm-text="t('account.twoFactor.disable')"
    :cancel-text="t('account.stepUp.cancel')"
    @cancel="confirm = ''"
    @confirm="disable"
  />
  <AppConfirmDialog
    :open="confirm === 'regenerate'"
    :title="t('account.twoFactor.regenerateTitle')"
    :message="t('account.twoFactor.regenerateBody')"
    :confirm-text="t('account.twoFactor.regenerate')"
    :cancel-text="t('account.stepUp.cancel')"
    @cancel="confirm = ''"
    @confirm="regenerate"
  />
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import AppActionButton from '@/components/common/AppActionButton.vue'
import AppConfirmDialog from '@/components/common/AppConfirmDialog.vue'
import AppDialog from '@/components/common/AppDialog.vue'
import RecoveryCodes from '@/features/account/ui/components/RecoveryCodes.vue'
import TwoFactorSetupFlow from '@/features/account/ui/components/TwoFactorSetupFlow.vue'
import { authService } from '@/features/auth/api/auth.service'
import SettingsCard from '@/features/user-settings/ui/components/SettingsCard.vue'
import SettingsRow from '@/features/user-settings/ui/components/SettingsRow.vue'
import { describeApiError } from '@/lib/apiErrors'
import { useAuthStore } from '@/store/auth.store'

defineProps({
  revealed: { type: Boolean, default: false },
  revealDelay: { type: Number, default: 0 },
})

const { t, locale } = useI18n()
const toast = useToast()
const authStore = useAuthStore()

const status = reactive({
  enabled: false,
  required: false,
  confirmedAt: null,
  recoveryCodesLeft: 0,
})
const loading = ref(true)
const setupOpen = ref(false)
const confirm = ref('')
const disabling = ref(false)
const regenerating = ref(false)
const freshCodes = ref([])

const enabledHint = computed(() => {
  if (!status.confirmedAt) return ''
  const date = new Date(status.confirmedAt)
  if (Number.isNaN(date.getTime())) return ''
  const formatted = new Intl.DateTimeFormat(locale.value === 'ar' ? 'ar-EG-u-nu-latn' : 'en-GB', {
    day: 'numeric',
    month: 'long',
    year: 'numeric',
  }).format(date)
  return t('account.twoFactor.enabledOn', { date: formatted })
})

const note = computed(() =>
  status.required ? t('account.twoFactor.required') : t('account.stepUp.validFor'),
)

async function load() {
  loading.value = true
  try {
    Object.assign(status, await authService.twoFactorStatus())
  } catch (error) {
    toast.error(describeApiError(error))
  } finally {
    loading.value = false
  }
}

function closeSetup() {
  setupOpen.value = false
  load()
}

async function finishSetup() {
  setupOpen.value = false
  toast.success(t('account.twoFactor.enabled'))
  await load()
}

async function disable() {
  confirm.value = ''
  disabling.value = true
  try {
    // A step-up dialog opens first when the server asks for it.
    const user = await authService.disableTwoFactor()
    if (user) authStore.applySession(user)
    toast.success(t('account.twoFactor.disabled'))
    await load()
  } catch (error) {
    if (error?.code !== 'AUTH_STEP_UP_REQUIRED') toast.error(describeApiError(error))
  } finally {
    disabling.value = false
  }
}

async function regenerate() {
  confirm.value = ''
  regenerating.value = true
  try {
    freshCodes.value = await authService.regenerateRecoveryCodes()
    await load()
  } catch (error) {
    if (error?.code !== 'AUTH_STEP_UP_REQUIRED') toast.error(describeApiError(error))
  } finally {
    regenerating.value = false
  }
}

onMounted(load)
</script>

<style scoped>
.tfc__chips {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  justify-content: flex-end;
}

.tfc__chip {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  padding: 6px 12px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-2);
  border: 1px solid var(--ot-border);
  color: var(--ot-text-muted);
  font-size: var(--ot-t-xs);
  font-weight: 700;
}

.tfc__dot {
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background: var(--ot-text-faint);
}

.tfc__chip.is-on {
  background: color-mix(in srgb, var(--ot-success) 12%, transparent);
  border-color: color-mix(in srgb, var(--ot-success) 40%, transparent);
  color: var(--ot-success);
}

.tfc__chip.is-on .tfc__dot {
  background: var(--ot-success);
  box-shadow: 0 0 0 4px color-mix(in srgb, var(--ot-success) 20%, transparent);
}

.tfc__chip--required {
  background: color-mix(in srgb, var(--ot-warning) 12%, transparent);
  border-color: color-mix(in srgb, var(--ot-warning) 40%, transparent);
  color: var(--ot-warning);
}

.tfc__codes {
  display: grid;
  gap: var(--ot-s-4);
}

.tfc__codes-hint {
  margin: 0;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
}

.tfc__codes-foot {
  display: flex;
  justify-content: flex-end;
  padding-top: var(--ot-s-3);
  border-top: 1px solid var(--ot-border);
}
</style>
