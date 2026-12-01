<template>
  <AppDialog :open="stepUp.open" :title="t('account.stepUp.title')" @close="cancel">
    <form class="su" novalidate @submit.prevent="confirm">
      <div class="su__emblem" aria-hidden="true">
        <span class="su__ring"></span>
        <i class="bi bi-shield-lock-fill"></i>
      </div>

      <p class="su__body">
        {{
          stepUp.method === 'two_factor'
            ? t('account.stepUp.bodyTwoFactor')
            : t('account.stepUp.bodyPassword')
        }}
      </p>

      <AppInputField
        v-if="stepUp.method === 'password'"
        v-model="value"
        input-id="step-up-password"
        :label="t('account.stepUp.password')"
        icon="bi bi-lock"
        :input-type="reveal ? 'text' : 'password'"
        autocomplete="current-password"
        revealable
        :revealed="reveal"
        :error="error"
        :disabled="busy"
        @toggle-visibility="reveal = !reveal"
      />
      <AppInputField
        v-else
        v-model="value"
        input-id="step-up-code"
        :label="useRecovery ? t('account.stepUp.recoveryCode') : t('account.stepUp.code')"
        :icon="useRecovery ? 'bi bi-key' : 'bi bi-123'"
        :placeholder="useRecovery ? 'XXXXX-XXXXX' : '000000'"
        autocomplete="one-time-code"
        :error="error"
        :disabled="busy"
      />

      <button
        v-if="stepUp.method === 'two_factor'"
        type="button"
        class="su__link"
        :disabled="busy"
        @click="toggleRecovery"
      >
        {{ useRecovery ? t('account.stepUp.useApp') : t('account.stepUp.useRecovery') }}
      </button>

      <p class="su__note">
        <i class="bi bi-clock-history" aria-hidden="true"></i>
        {{ t('account.stepUp.validFor') }}
      </p>

      <footer class="su__actions">
        <AppButton variant="outline" type="button" :disabled="busy" @click="cancel">
          {{ t('account.stepUp.cancel') }}
        </AppButton>
        <AppButton
          type="submit"
          icon="bi bi-check2-circle"
          :loading="busy"
          :disabled="!value.trim()"
        >
          {{ t('account.stepUp.confirm') }}
        </AppButton>
      </footer>
    </form>
  </AppDialog>
</template>

<script setup>
import { ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppDialog from '@/components/common/AppDialog.vue'
import AppInputField from '@/components/common/AppInputField.vue'
import { authService } from '@/features/auth/api/auth.service'
import { useStepUpStore } from '@/features/account/model/stores/stepUp.store'
import { describeApiError } from '@/lib/apiErrors'

const { t } = useI18n()
const stepUp = useStepUpStore()

const value = ref('')
const error = ref('')
const busy = ref(false)
const reveal = ref(false)
const useRecovery = ref(false)

watch(
  () => stepUp.open,
  (open) => {
    if (!open) return
    value.value = ''
    error.value = ''
    reveal.value = false
    useRecovery.value = false
  },
)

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
    const payload =
      stepUp.method === 'password'
        ? { password: value.value }
        : useRecovery.value
          ? { recoveryCode: value.value }
          : { code: value.value }
    await authService.stepUp(payload)
    stepUp.settle(true)
  } catch (failure) {
    error.value = describeApiError(failure)
  } finally {
    busy.value = false
  }
}

function cancel() {
  if (busy.value) return
  stepUp.settle(false)
}
</script>

<style scoped>
.su {
  display: grid;
  gap: var(--ot-s-4);
}

.su__emblem {
  position: relative;
  display: grid;
  place-items: center;
  width: 64px;
  height: 64px;
  margin: 0 auto;
  border-radius: 50%;
  background: radial-gradient(
    circle at 30% 30%,
    color-mix(in srgb, var(--ot-brand-500) 30%, transparent),
    color-mix(in srgb, var(--ot-violet) 18%, transparent)
  );
  color: var(--ot-brand-500);
  font-size: 26px;
}

.su__ring {
  position: absolute;
  inset: -6px;
  border-radius: 50%;
  border: 1.5px dashed color-mix(in srgb, var(--ot-brand-500) 45%, transparent);
  animation: su-spin 14s linear infinite;
}

@keyframes su-spin {
  to {
    transform: rotate(360deg);
  }
}

.su__body {
  margin: 0;
  text-align: center;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
}

.su__link {
  justify-self: start;
  padding: 0;
  border: none;
  background: none;
  color: var(--ot-brand-500);
  font-size: var(--ot-t-xs);
  font-weight: 700;
  cursor: pointer;
}

.su__link:hover {
  text-decoration: underline;
}

.su__note {
  display: flex;
  align-items: center;
  gap: 6px;
  margin: 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
}

.su__actions {
  display: flex;
  justify-content: flex-end;
  gap: var(--ot-s-2);
  padding-top: var(--ot-s-3);
  border-top: 1px solid var(--ot-border);
}

@media (prefers-reduced-motion: reduce) {
  .su__ring {
    animation: none;
  }
}
</style>
