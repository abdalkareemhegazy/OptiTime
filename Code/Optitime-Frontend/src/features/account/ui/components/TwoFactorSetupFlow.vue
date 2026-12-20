<template>
  <div class="auth-form">
    <AuthStepRail :current="step" :steps="STEPS" label-key="account.twoFactor.title" />

    <Transition name="auth-step" mode="out-in">
      <!-- 1. Scan -->
      <section v-if="step === 'scan'" key="scan" class="auth-form">
        <AuthHead :tag="titleTag" :title="t(`${KEY}.scanTitle`)" :text="t(`${KEY}.scanHint`)" />

        <template v-if="loadError">
          <p class="ot-note is-danger" role="alert">
            <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>{{ loadError }}
          </p>
          <AppButton block size="large" variant="primary" @click="start">
            {{ t(`${KEY}.restart`) }}
          </AppButton>
        </template>

        <template v-else>
          <QrCode :value="otpauthUri" :label="t(`${KEY}.scanTitle`)" />

          <div class="setup__key">
            <span class="ot-caption">{{ t(`${KEY}.manualKey`) }}</span>
            <code dir="ltr">{{ secret.replace(/(.{4})(?=.)/g, '$1 ') || '…' }}</code>
            <AppButton
              :disabled="!secret"
              :icon="copied ? 'bi bi-clipboard-check' : 'bi bi-clipboard'"
              size="small"
              @click="copy(secret)"
            >
              {{ t(`${KEY}.${copied ? 'copied' : 'copy'}`) }}
            </AppButton>
          </div>

          <AppButton
            arrow
            block
            :disabled="!secret"
            :loading="loading"
            size="large"
            variant="primary"
            @click="step = 'verify'"
          >
            {{ t(`${KEY}.next`) }}
          </AppButton>
        </template>

        <div v-if="$slots.else" class="auth-form__else"><slot name="else" /></div>
      </section>

      <!-- 2. Verify -->
      <section v-else-if="step === 'verify'" key="verify" class="auth-form">
        <AuthHead :tag="titleTag" :title="t(`${KEY}.verifyTitle`)" :text="t(`${KEY}.verifyHint`)" />

        <form class="auth-form__fields" novalidate @submit.prevent="verify">
          <CodeInput
            v-model="code"
            autofocus
            :disabled="busy"
            :error="codeError"
            input-id="setup-code"
            :label="t(`${KEY}.codeLabel`)"
            @complete="verify"
          />
          <AppButton block :loading="busy" size="large" type="submit" variant="primary">
            {{ t(`${KEY}.verify`) }}
          </AppButton>
        </form>

        <div class="auth-form__else">
          <button type="button" class="ot-link" :disabled="busy" @click="step = 'scan'">
            {{ t(`${KEY}.back`) }}
          </button>
        </div>
      </section>

      <!-- 3. Save the recovery codes -->
      <section v-else key="save" class="auth-form">
        <span class="ot-seal setup__seal" aria-hidden="true">
          <i class="bi bi-shield-fill-check"></i>
        </span>
        <AuthHead
          :tag="titleTag"
          :title="t(`${KEY}.recoveryTitle`)"
          :text="t(`${KEY}.recoveryHint`)"
        />

        <RecoveryCodes :codes="recoveryCodes" />

        <label class="setup__saved">
          <input v-model="saved" type="checkbox" />
          {{ t(`${KEY}.savedConfirm`) }}
        </label>

        <AppButton block :disabled="!saved" size="large" variant="primary" @click="emit('done')">
          {{ t(`${KEY}.done`) }}
        </AppButton>
      </section>
    </Transition>
  </div>
</template>

<script setup>
import { onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import CodeInput from '@/features/account/ui/components/CodeInput.vue'
import QrCode from '@/features/account/ui/components/QrCode.vue'
import RecoveryCodes from '@/features/account/ui/components/RecoveryCodes.vue'
import { authService } from '@/features/auth/api/auth.service'
import AuthHead from '@/features/auth/ui/components/AuthHead.vue'
import AuthStepRail from '@/features/auth/ui/components/AuthStepRail.vue'
import '@/features/auth/ui/styles/auth-form.css'
import { apiErrorCode, describeApiError } from '@/lib/apiErrors'
import { useCopied } from '@/lib/copyText'
import { useAuthStore } from '@/store/auth.store'

/**
 * Turning two-factor sign-in on, in three steps: scan the code into an
 * authenticator app, prove it works with the first code, then keep the
 * recovery codes. Nothing changes on the account until the second step.
 */
defineProps({
  /** A step's title is the page's own, or stands in a dialog that has one. */
  titleTag: { type: String, default: 'h3' },
})

const emit = defineEmits(['done'])

const KEY = 'account.twoFactor'
const STEPS = [
  { key: 'scan', icon: 'bi bi-qr-code-scan', labelKey: `${KEY}.steps.scan` },
  { key: 'verify', icon: 'bi bi-123', labelKey: `${KEY}.steps.verify` },
  { key: 'save', icon: 'bi bi-key', labelKey: `${KEY}.steps.save` },
]

const { t } = useI18n()
const authStore = useAuthStore()
const { copied, copy } = useCopied()

const step = ref('scan')
const secret = ref('')
const otpauthUri = ref('')
const loading = ref(false)
const loadError = ref('')

const code = ref('')
const codeError = ref('')
const busy = ref(false)

const recoveryCodes = ref([])
const saved = ref(false)

watch(code, (value) => value && (codeError.value = ''))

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

async function verify() {
  if (busy.value) return
  if (code.value.length !== 6) {
    codeError.value = t(`${KEY}.errors.codeFormat`)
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
      loadError.value = t(`${KEY}.expired`)
      step.value = 'scan'
      secret.value = ''
      return
    }
    code.value = ''
    codeError.value = describeApiError(error)
  } finally {
    busy.value = false
  }
}

onMounted(start)
</script>

<style scoped>
.setup__key {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: center;
  gap: var(--ot-s-2) var(--ot-s-3);
  text-align: center;
}

.setup__key > .ot-caption {
  flex-basis: 100%;
}

.setup__key code {
  font: 600 var(--ot-t-sm) / var(--ot-lh-base) var(--ot-font-en);
  color: var(--ot-text);
  overflow-wrap: anywhere;
}

.setup__seal {
  justify-self: center;
}

.setup__saved {
  display: flex;
  align-items: center;
  gap: var(--ot-s-3);
  font-size: var(--ot-t-sm);
  font-weight: 600;
  cursor: pointer;
}

.setup__saved input {
  flex: none;
  inline-size: 20px;
  block-size: 20px;
  accent-color: var(--ot-brand-600);
}
</style>
