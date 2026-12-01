<template>
  <AuthShell>
    <div class="recover">
      <AuthStepRail :current="step" class="recover__rail" />

      <transition :name="transitionName" mode="out-in">
        <div :key="step" class="recover__stage">
          <header class="recover__head">
            <h2 class="recover__title">{{ t(stepContent.titleKey) }}</h2>
            <p class="recover__subtitle">{{ t(stepContent.subtitleKey) }}</p>
          </header>

          <transition name="alert">
            <div v-if="errors.form" class="recover__alert" role="alert">
              <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
              <span>{{ errors.form }}</span>
            </div>
          </transition>

          <form class="recover__form" novalidate @submit.prevent="submitCurrentStep">
            <div class="recover__fields">
              <AuthInput
                v-if="step === 'email'"
                v-model="form.email"
                autocomplete="email"
                :disabled="isLoading"
                :error="errors.email"
                :focused="focusedField === 'email'"
                icon="bi bi-envelope"
                input-id="forgot-email"
                input-type="email"
                :label="t('pages.forgotPassword.email.label')"
                :placeholder="t('pages.forgotPassword.email.placeholder')"
                @blur="handleFieldBlur('email')"
                @focus="setFocusedField('email')"
              />

              <AuthInput
                v-if="step === 'code'"
                v-model="form.code"
                autocomplete="one-time-code"
                :disabled="isLoading"
                :error="errors.code"
                :focused="focusedField === 'code'"
                icon="bi bi-shield-lock"
                input-id="forgot-code"
                input-type="text"
                :label="t('pages.forgotPassword.code.label')"
                :placeholder="t('pages.forgotPassword.code.placeholder')"
                @blur="handleFieldBlur('code')"
                @focus="setFocusedField('code')"
              />

              <template v-if="step === 'reset'">
                <AuthInput
                  v-model="form.code"
                  autocomplete="one-time-code"
                  :disabled="isLoading"
                  :error="errors.code"
                  :focused="focusedField === 'code'"
                  icon="bi bi-shield-lock"
                  input-id="forgot-reset-code"
                  input-type="text"
                  :label="t('pages.forgotPassword.code.label')"
                  :placeholder="t('pages.forgotPassword.code.placeholder')"
                  @blur="handleFieldBlur('code')"
                  @focus="setFocusedField('code')"
                />

                <AuthInput
                  v-model="form.password"
                  autocomplete="new-password"
                  :disabled="isLoading"
                  :error="errors.password"
                  :focused="focusedField === 'password'"
                  icon="bi bi-lock"
                  input-id="forgot-password"
                  :input-type="showPassword ? 'text' : 'password'"
                  :label="t('pages.forgotPassword.reset.passwordLabel')"
                  :placeholder="t('pages.forgotPassword.reset.passwordPlaceholder')"
                  revealable
                  :revealed="showPassword"
                  @blur="handleFieldBlur('password')"
                  @focus="setFocusedField('password')"
                  @toggle-visibility="togglePassword"
                />

                <AuthInput
                  v-model="form.confirmPassword"
                  autocomplete="new-password"
                  :disabled="isLoading"
                  :error="errors.confirmPassword"
                  :focused="focusedField === 'confirmPassword'"
                  icon="bi bi-shield-check"
                  input-id="forgot-confirm-password"
                  :input-type="showConfirmPassword ? 'text' : 'password'"
                  :label="t('pages.forgotPassword.reset.confirmPasswordLabel')"
                  :placeholder="t('pages.forgotPassword.reset.confirmPasswordPlaceholder')"
                  revealable
                  :revealed="showConfirmPassword"
                  @blur="handleFieldBlur('confirmPassword')"
                  @focus="setFocusedField('confirmPassword')"
                  @toggle-visibility="toggleConfirmPassword"
                />
              </template>
            </div>

            <div v-if="step === 'code'" class="recover__resend">
              <AuthButton
                variant="link"
                type="button"
                :disabled="isResendDisabled"
                @click="resendCode"
              >
                <i class="bi bi-arrow-clockwise" aria-hidden="true"></i>
                {{
                  isResendDisabled
                    ? t('pages.forgotPassword.code.resendDisabled', {
                        seconds: remainingResendSeconds,
                      })
                    : t('pages.forgotPassword.code.resend')
                }}
              </AuthButton>
            </div>

            <AuthButton
              block
              class="recover__submit"
              :disabled="isLoading"
              :icon="stepContent.buttonIcon"
              :loading="isLoading"
              :loading-label="t('pages.forgotPassword.actions.processing')"
              type="submit"
            >
              {{ t(stepContent.buttonLabelKey) }}
            </AuthButton>
          </form>
        </div>
      </transition>

      <AuthButton block variant="ghost" icon="bi bi-arrow-left" @click="goToLogin">
        {{ t('pages.forgotPassword.actions.backToLogin') }}
      </AuthButton>
    </div>
  </AuthShell>
</template>

<script setup>
import { computed, onMounted, ref, toRef, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useForgotPasswordFlow } from '@/features/auth/model/composables/useForgotPasswordFlow'
import AuthButton from '@/features/auth/ui/components/AuthButton.vue'
import AuthInput from '@/features/auth/ui/components/AuthInput.vue'
import AuthShell from '@/features/auth/ui/components/AuthShell.vue'
import AuthStepRail from '@/features/auth/ui/components/AuthStepRail.vue'

const props = defineProps({
  step: { type: String, required: true },
})

const { t } = useI18n()
const stepRef = toRef(props, 'step')

const {
  form,
  errors,
  focusedField,
  showPassword,
  showConfirmPassword,
  isLoading,
  isResendDisabled,
  remainingResendSeconds,
  setFocusedField,
  handleFieldBlur,
  togglePassword,
  toggleConfirmPassword,
  ensureStepAccess,
  submitCurrentStep,
  resendCode,
  goToLogin,
} = useForgotPasswordFlow(stepRef)

const STEP_ORDER = ['email', 'code', 'reset']
const transitionName = ref('step-forward')

watch(
  () => props.step,
  (next, previous) => {
    const from = STEP_ORDER.indexOf(previous)
    const to = STEP_ORDER.indexOf(next)
    transitionName.value = to < from ? 'step-back' : 'step-forward'
  },
)

const stepContent = computed(() => {
  if (props.step === 'code') {
    return {
      titleKey: 'pages.forgotPassword.code.title',
      subtitleKey: 'pages.forgotPassword.code.subtitle',
      buttonLabelKey: 'pages.forgotPassword.actions.continue',
      buttonIcon: 'bi bi-arrow-right-circle-fill',
    }
  }

  if (props.step === 'reset') {
    return {
      titleKey: 'pages.forgotPassword.reset.title',
      subtitleKey: 'pages.forgotPassword.reset.subtitle',
      buttonLabelKey: 'pages.forgotPassword.actions.resetPassword',
      buttonIcon: 'bi bi-shield-lock-fill',
    }
  }

  return {
    titleKey: 'pages.forgotPassword.email.title',
    subtitleKey: 'pages.forgotPassword.email.subtitle',
    buttonLabelKey: 'pages.forgotPassword.actions.sendCode',
    buttonIcon: 'bi bi-send-fill',
  }
})

onMounted(() => {
  ensureStepAccess()
})
</script>

<style scoped>
.recover {
  display: flex;
  flex-direction: column;
  gap: clamp(14px, 2.2vh, 24px);
}

.recover__rail {
  animation: recover-rise 640ms var(--ot-ease-out) both 300ms;
}

.recover__head {
  margin-bottom: var(--ot-s-5);
}

.recover__title {
  margin: 0 0 6px;
  font-size: var(--ot-t-lg);
  font-weight: 800;
  letter-spacing: -0.025em;
  color: var(--ot-text);
}

.recover__subtitle {
  margin: 0;
  font-size: var(--ot-t-sm);
  line-height: var(--ot-lh-snug);
  color: var(--ot-text-muted);
}

.recover__alert {
  display: flex;
  align-items: center;
  gap: var(--ot-s-3);
  margin-bottom: var(--ot-s-5);
  padding: 13px 16px;
  border-radius: var(--ot-r-sm);
  background: color-mix(in srgb, var(--ot-danger) 12%, #ffffff);
  border: 1px solid color-mix(in srgb, var(--ot-danger) 45%, transparent);
  color: #b91c1c;
  font-size: var(--ot-t-sm);
  font-weight: 600;
}

.recover__alert i {
  flex-shrink: 0;
  font-size: 16px;
}

.recover__fields {
  display: grid;
  /* An implicit auto column is sized to the widest child and never shrinks. */
  grid-template-columns: minmax(0, 1fr);
  gap: var(--ot-s-4);
}

.recover__resend {
  display: flex;
  justify-content: flex-end;
  margin-top: var(--ot-s-3);
}

.recover__resend :deep(.btn__label) {
  display: inline-flex;
  align-items: center;
  gap: 6px;
}

.recover__submit {
  margin-top: var(--ot-s-5);
}

/* ---- Step transitions ---------------------------------------------------- */

.step-forward-enter-active,
.step-forward-leave-active,
.step-back-enter-active,
.step-back-leave-active {
  transition:
    opacity var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-out);
}

.step-forward-enter-from {
  opacity: 0;
  transform: translateX(28px);
}

.step-forward-leave-to {
  opacity: 0;
  transform: translateX(-28px);
}

.step-back-enter-from {
  opacity: 0;
  transform: translateX(-28px);
}

.step-back-leave-to {
  opacity: 0;
  transform: translateX(28px);
}

html[dir='rtl'] .step-forward-enter-from {
  transform: translateX(-28px);
}

html[dir='rtl'] .step-forward-leave-to {
  transform: translateX(28px);
}

html[dir='rtl'] .step-back-enter-from {
  transform: translateX(28px);
}

html[dir='rtl'] .step-back-leave-to {
  transform: translateX(-28px);
}

.alert-enter-active,
.alert-leave-active {
  transition:
    opacity var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-out);
}

.alert-enter-from,
.alert-leave-to {
  opacity: 0;
  transform: translateY(-8px) scale(0.98);
}

@keyframes recover-rise {
  0% {
    opacity: 0;
    transform: translateY(12px);
  }
  100% {
    opacity: 1;
    transform: translateY(0);
  }
}

/* Short viewports: tighten so the reset step (3 fields) still fits. */
@media (max-height: 760px) {
  .recover__head {
    margin-bottom: var(--ot-s-4);
  }

  .recover__subtitle {
    display: none;
  }

  .recover__fields {
    gap: var(--ot-s-3);
  }

  .recover__submit {
    margin-top: var(--ot-s-4);
  }
}

@media (prefers-reduced-motion: reduce) {
  .recover__rail {
    animation: none;
  }

  .step-forward-enter-active,
  .step-forward-leave-active,
  .step-back-enter-active,
  .step-back-leave-active {
    transition: opacity 1ms;
  }
}
</style>
