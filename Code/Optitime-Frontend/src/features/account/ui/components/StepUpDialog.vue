<template>
  <AppDialog :open="stepUp.open" :title="t(`${KEY}.title`)" @close="cancel">
    <form class="step-up" novalidate @submit.prevent="confirm">
      <p class="step-up__text">
        {{ t(`${KEY}.${byPassword ? 'bodyPassword' : 'bodyTwoFactor'}`) }}
      </p>

      <AppTextField
        v-if="byPassword"
        v-model="value"
        ltr
        autocomplete="current-password"
        :disabled="busy"
        :error="error"
        icon="bi bi-lock"
        :label="t(`${KEY}.password`)"
        type="password"
      />
      <AppTextField
        v-else-if="useRecovery"
        v-model="value"
        ltr
        :disabled="busy"
        :error="error"
        icon="bi bi-key"
        :label="t(`${KEY}.recoveryCode`)"
        :maxlength="11"
        placeholder="XXXXX-XXXXX"
      />
      <CodeInput
        v-else
        v-model="value"
        autofocus
        :disabled="busy"
        :error="error"
        input-id="step-up-code"
        :label="t(`${KEY}.code`)"
        @complete="confirm"
      />

      <button
        v-if="!byPassword"
        type="button"
        class="ot-link"
        :disabled="busy"
        @click="toggleRecovery"
      >
        {{ t(`${KEY}.${useRecovery ? 'useApp' : 'useRecovery'}`) }}
      </button>

      <p class="ot-field__help">{{ t(`${KEY}.validFor`) }}</p>

      <footer class="ot-form__actions">
        <AppButton :disabled="busy" @click="cancel">{{ t(`${KEY}.cancel`) }}</AppButton>
        <AppButton :disabled="!value.trim()" :loading="busy" type="submit" variant="primary">
          {{ t(`${KEY}.confirm`) }}
        </AppButton>
      </footer>
    </form>
  </AppDialog>
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppDialog from '@/components/common/AppDialog.vue'
import AppTextField from '@/components/common/AppTextField.vue'
import { authService } from '@/features/auth/api/auth.service'
import { useStepUpStore } from '@/features/account/model/stores/stepUp.store'
import CodeInput from '@/features/account/ui/components/CodeInput.vue'
import { describeApiError } from '@/lib/apiErrors'
import { westernDigits } from '@/lib/digits'

/** Asks again who is there, before something that cannot be undone: a password, or a code. */
const KEY = 'account.stepUp'
const { t } = useI18n()
const stepUp = useStepUpStore()

const value = ref('')
const error = ref('')
const busy = ref(false)
const useRecovery = ref(false)
const byPassword = computed(() => stepUp.method === 'password')

watch(
  () => stepUp.open,
  (open) => {
    if (!open) return
    value.value = ''
    error.value = ''
    useRecovery.value = false
  },
)
watch(value, (written) => written && (error.value = ''))

function toggleRecovery() {
  useRecovery.value = !useRecovery.value
  value.value = ''
  error.value = ''
}

async function confirm() {
  if (!value.value.trim() || busy.value) return
  busy.value = true
  error.value = ''
  try {
    await authService.stepUp(
      byPassword.value
        ? { password: value.value }
        : { [useRecovery.value ? 'recoveryCode' : 'code']: westernDigits(value.value).trim() },
    )
    stepUp.settle(true)
  } catch (failure) {
    if (!byPassword.value) value.value = ''
    error.value = describeApiError(failure)
  } finally {
    busy.value = false
  }
}

function cancel() {
  if (!busy.value) stepUp.settle(false)
}
</script>

<style scoped>
.step-up {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: var(--ot-s-4);
}

.step-up__text {
  margin: 0;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
}

.step-up > .ot-link {
  justify-self: start;
}
</style>
