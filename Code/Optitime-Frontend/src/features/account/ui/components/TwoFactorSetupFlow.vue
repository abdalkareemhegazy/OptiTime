<template>
  <div class="tf" :class="`tf--${variant}`">
    <AuthStepRail
      class="tf__rail"
      :current="step"
      :steps="railSteps"
      label-key="account.twoFactor.title"
    />

    <transition name="tf-swap" mode="out-in">
      <!-- 1. Scan -->
      <section v-if="step === 'scan'" key="scan" class="tf__stage">
        <h3 class="tf__title">{{ t('account.twoFactor.scanTitle') }}</h3>
        <p class="tf__hint">{{ t('account.twoFactor.scanHint') }}</p>

        <div v-if="loadError" class="tf__alert" role="alert">
          <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
          <span>{{ loadError }}</span>
          <button type="button" class="tf__link" @click="start">
            {{ t('account.twoFactor.restart') }}
          </button>
        </div>

        <template v-else>
          <QrCode :value="otpauthUri" :label="t('account.twoFactor.scanTitle')" />

          <div class="tf__key">
            <span class="tf__key-label">{{ t('account.twoFactor.manualKey') }}</span>
            <div class="tf__key-row">
              <code dir="ltr">{{ groupedSecret || '••••' }}</code>
              <button type="button" class="tf__chip" :disabled="!secret" @click="copySecret">
                <i
                  :class="copied ? 'bi bi-clipboard-check' : 'bi bi-clipboard'"
                  aria-hidden="true"
                ></i>
                {{ copied ? t('account.twoFactor.copied') : t('account.twoFactor.copy') }}
              </button>
            </div>
          </div>

          <div class="tf__actions">
            <slot name="secondary" />
            <AppButton
              :icon="uiStore.isRtl ? 'bi bi-arrow-left' : 'bi bi-arrow-right'"
              :disabled="!secret"
              :loading="loading"
              @click="step = 'verify'"
            >
              {{ t('account.twoFactor.next') }}
            </AppButton>
          </div>
        </template>
      </section>

      <!-- 2. Verify -->
      <section v-else-if="step === 'verify'" key="verify" class="tf__stage">
        <h3 class="tf__title">{{ t('account.twoFactor.verifyTitle') }}</h3>
        <p class="tf__hint">{{ t('account.twoFactor.verifyHint') }}</p>

        <form class="tf__form" novalidate @submit.prevent="verify">
          <CodeInput
            v-model="code"
            input-id="tf-code"
            :label="t('account.twoFactor.codeLabel')"
            :error="codeError"
            :disabled="busy"
            autofocus
            @complete="verify"
          />
          <div class="tf__actions">
            <button type="button" class="tf__link" :disabled="busy" @click="step = 'scan'">
              {{ t('account.twoFactor.back') }}
            </button>
            <AppButton
              type="submit"
              icon="bi bi-shield-check"
              :loading="busy"
              :disabled="code.length !== 6"
            >
              {{ t('account.twoFactor.verify') }}
            </AppButton>
          </div>
        </form>
      </section>

      <!-- 3. Save the recovery codes -->
      <section v-else key="save" class="tf__stage">
        <div class="tf__success" aria-hidden="true">
          <span class="tf__success-ring"></span>
          <i class="bi bi-shield-fill-check"></i>
        </div>
        <h3 class="tf__title">{{ t('account.twoFactor.recoveryTitle') }}</h3>
        <p class="tf__hint">{{ t('account.twoFactor.recoveryHint') }}</p>

        <RecoveryCodes :codes="recoveryCodes" :email="email" />

        <label class="tf__confirm">
          <input v-model="saved" type="checkbox" />
          <span>{{ t('account.twoFactor.savedConfirm') }}</span>
        </label>

        <div class="tf__actions">
          <AppButton icon="bi bi-check2-all" :disabled="!saved" @click="$emit('done')">
            {{ t('account.twoFactor.done') }}
          </AppButton>
        </div>
      </section>
    </transition>
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import CodeInput from '@/features/account/ui/components/CodeInput.vue'
import QrCode from '@/features/account/ui/components/QrCode.vue'
import RecoveryCodes from '@/features/account/ui/components/RecoveryCodes.vue'
import { authService } from '@/features/auth/api/auth.service'
import AuthStepRail from '@/features/auth/ui/components/AuthStepRail.vue'
import { apiErrorCode, describeApiError } from '@/lib/apiErrors'
import { useAuthStore } from '@/store/auth.store'
import { useUiStore } from '@/store/ui.store'

/**
 * Turning two-factor sign-in on, in three steps: scan the code into an
 * authenticator app, prove it works with the first code, then keep the
 * recovery codes. Nothing changes on the account until the second step.
 */
defineProps({
  /** 'page' inside the sign-in frame, 'panel' inside the settings screen. */
  variant: { type: String, default: 'panel' },
  email: { type: String, default: '' },
})

defineEmits(['done'])

const { t } = useI18n()
const authStore = useAuthStore()
const uiStore = useUiStore()

const railSteps = [
  { key: 'scan', icon: 'bi bi-qr-code-scan', labelKey: 'account.twoFactor.steps.scan' },
  { key: 'verify', icon: 'bi bi-123', labelKey: 'account.twoFactor.steps.verify' },
  { key: 'save', icon: 'bi bi-key', labelKey: 'account.twoFactor.steps.save' },
]

const step = ref('scan')
const secret = ref('')
const otpauthUri = ref('')
const loading = ref(false)
const loadError = ref('')
const copied = ref(false)

const code = ref('')
const codeError = ref('')
const busy = ref(false)

const recoveryCodes = ref([])
const saved = ref(false)

const groupedSecret = computed(() => secret.value.replace(/(.{4})/g, '$1 ').trim())

async function start() {
  loading.value = true
  loadError.value = ''
  step.value = 'scan'
  code.value = ''
  try {
    const setup = await authService.startTwoFactorSetup()
    secret.value = setup.secret
    otpauthUri.value = setup.otpauthUri
  } catch (error) {
    loadError.value = describeApiError(error)
  } finally {
    loading.value = false
  }
}

async function copySecret() {
  try {
    await navigator.clipboard.writeText(secret.value)
    copied.value = true
    window.setTimeout(() => (copied.value = false), 2000)
  } catch {
    copied.value = false
  }
}

async function verify() {
  if (busy.value) return
  if (!/^\d{6}$/.test(code.value)) {
    codeError.value = t('account.twoFactor.errors.codeFormat')
    return
  }
  busy.value = true
  codeError.value = ''
  try {
    const result = await authService.confirmTwoFactor(code.value)
    recoveryCodes.value = result.recoveryCodes
    if (result.user) authStore.applySession(result.user)
    step.value = 'save'
  } catch (error) {
    if (apiErrorCode(error) === 'AUTH_2FA_NOT_STARTED') {
      loadError.value = t('account.twoFactor.expired')
      step.value = 'scan'
      secret.value = ''
      return
    }
    codeError.value = describeApiError(error)
    code.value = ''
  } finally {
    busy.value = false
  }
}

onMounted(start)
</script>

<style scoped>
.tf {
  display: grid;
  gap: var(--ot-s-5);
}

.tf__stage {
  display: grid;
  gap: var(--ot-s-4);
}

.tf__title {
  margin: 0;
  font-size: var(--ot-t-lg);
  font-weight: 800;
  letter-spacing: -0.02em;
  color: var(--ot-text);
}

.tf__hint {
  margin: -8px 0 0;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
}

.tf__key {
  display: grid;
  gap: 6px;
  justify-items: center;
}

.tf__key-label {
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: var(--ot-text-faint);
}

.tf__key-row {
  display: flex;
  align-items: center;
  gap: var(--ot-s-2);
  flex-wrap: wrap;
  justify-content: center;
}

.tf__key-row code {
  padding: 8px 12px;
  border-radius: var(--ot-r-sm);
  background: var(--ot-surface-2);
  border: 1px solid var(--ot-border);
  font-family: ui-monospace, 'SFMono-Regular', Consolas, monospace;
  font-size: 13px;
  font-weight: 700;
  letter-spacing: 0.08em;
  color: var(--ot-text);
  word-break: break-all;
}

.tf__chip {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 7px 12px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  color: var(--ot-text-muted);
  font-size: var(--ot-t-xs);
  font-weight: 700;
  cursor: pointer;
}

.tf__chip:hover:not(:disabled) {
  border-color: var(--ot-brand-500);
  color: var(--ot-brand-500);
}

.tf__form {
  display: grid;
  gap: var(--ot-s-4);
}

.tf__actions {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--ot-s-3);
  padding-top: var(--ot-s-3);
  border-top: 1px solid var(--ot-border);
}

.tf__actions > :only-child {
  margin-inline-start: auto;
}

.tf__link {
  padding: 0;
  border: none;
  background: none;
  color: var(--ot-brand-500);
  font-size: var(--ot-t-sm);
  font-weight: 700;
  cursor: pointer;
}

.tf__link:hover:not(:disabled) {
  text-decoration: underline;
}

.tf__alert {
  display: flex;
  align-items: center;
  gap: var(--ot-s-3);
  padding: 12px 14px;
  border-radius: var(--ot-r-sm);
  background: color-mix(in srgb, var(--ot-danger) 10%, transparent);
  border: 1px solid color-mix(in srgb, var(--ot-danger) 40%, transparent);
  color: var(--ot-danger);
  font-size: var(--ot-t-sm);
  font-weight: 600;
}

.tf__alert .tf__link {
  margin-inline-start: auto;
}

.tf__success {
  position: relative;
  display: grid;
  place-items: center;
  width: 58px;
  height: 58px;
  border-radius: 50%;
  background: color-mix(in srgb, var(--ot-success) 16%, transparent);
  color: var(--ot-success);
  font-size: 26px;
}

.tf__success-ring {
  position: absolute;
  inset: 0;
  border-radius: 50%;
  border: 2px solid color-mix(in srgb, var(--ot-success) 55%, transparent);
  animation: tf-pulse 1.8s var(--ot-ease-out) infinite;
}

.tf__confirm {
  display: flex;
  align-items: center;
  gap: 10px;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text);
  cursor: pointer;
}

.tf__confirm input {
  width: 18px;
  height: 18px;
  accent-color: var(--ot-brand-500);
}

@keyframes tf-pulse {
  0% {
    transform: scale(1);
    opacity: 0.9;
  }
  100% {
    transform: scale(1.5);
    opacity: 0;
  }
}

.tf-swap-enter-active,
.tf-swap-leave-active {
  transition:
    opacity 240ms var(--ot-ease),
    transform 300ms var(--ot-ease-out);
}

.tf-swap-enter-from {
  opacity: 0;
  transform: translateY(10px);
}

.tf-swap-leave-to {
  opacity: 0;
  transform: translateY(-10px);
}

@media (prefers-reduced-motion: reduce) {
  .tf__success-ring {
    animation: none;
  }

  .tf-swap-enter-active,
  .tf-swap-leave-active {
    transition: none;
  }
}
</style>
