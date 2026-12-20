<template>
  <AuthShell :long="step === 'reset'">
    <div class="auth-form">
      <AuthStepRail :current="step" />

      <Transition name="auth-step" mode="out-in">
        <div :key="step" class="auth-form" :style="{ '--ot-back': goingBack ? -1 : 1 }">
          <AuthHead :title="t(`${KEY}.${step}.title`)" :text="text" />

          <p v-if="errors.form" class="ot-note is-danger" role="alert">
            <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>{{ errors.form }}
          </p>

          <form class="auth-form__fields" novalidate @submit.prevent="submitStep">
            <AppTextField
              v-if="step === 'email'"
              v-model="form.email"
              large
              ltr
              autocapitalize="none"
              autocomplete="email"
              :disabled="isLoading"
              :error="errors.email"
              icon="bi bi-envelope"
              inputmode="email"
              :label="t(`${KEY}.email.label`)"
              :placeholder="t(`${KEY}.email.placeholder`)"
              spellcheck="false"
              @blur="checkWritten('email')"
            />

            <CodeInput
              v-else-if="step === 'code'"
              v-model="form.code"
              autofocus
              :disabled="isLoading"
              :error="errors.code"
              input-id="forgot-code"
              :label="t(`${KEY}.code.label`)"
              @complete="submitStep"
            />

            <template v-else>
              <AppTextField
                v-model="form.password"
                large
                ltr
                autocomplete="new-password"
                :disabled="isLoading"
                :error="errors.password"
                icon="bi bi-lock"
                :label="t(`${KEY}.reset.passwordLabel`)"
                type="password"
                @blur="checkWritten('password')"
              />
              <PasswordRules :value="form.password" />
              <AppTextField
                v-model="form.confirmPassword"
                large
                ltr
                autocomplete="new-password"
                :disabled="isLoading"
                :error="errors.confirmPassword"
                icon="bi bi-shield-check"
                :label="t(`${KEY}.reset.confirmPasswordLabel`)"
                type="password"
                @blur="checkWritten('confirmPassword')"
              />
            </template>

            <AppButton
              :arrow="step !== 'reset'"
              block
              :loading="isLoading"
              :loading-label="t(`${KEY}.actions.processing`)"
              size="large"
              type="submit"
              variant="primary"
            >
              {{ t(`${KEY}.actions.${ACTIONS[step]}`) }}
            </AppButton>
          </form>

          <div class="auth-form__else">
            <button
              v-if="step === 'code'"
              type="button"
              class="ot-link"
              :disabled="Boolean(resendIn) || isLoading"
              @click="resendCode"
            >
              {{
                resendIn
                  ? t(`${KEY}.code.resendDisabled`, { seconds: resendIn })
                  : t(`${KEY}.code.resend`)
              }}
            </button>
            <button type="button" class="ot-link" :disabled="isLoading" @click="goToLogin">
              {{ t(`${KEY}.actions.backToLogin`) }}
            </button>
          </div>
        </div>
      </Transition>
    </div>
  </AuthShell>
</template>

<script setup>
import { computed, onMounted, ref, toRef, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppTextField from '@/components/common/AppTextField.vue'
import CodeInput from '@/features/account/ui/components/CodeInput.vue'
import PasswordRules from '@/features/account/ui/components/PasswordRules.vue'
import { useForgotPasswordFlow } from '@/features/auth/model/composables/useForgotPasswordFlow'
import AuthHead from '@/features/auth/ui/components/AuthHead.vue'
import AuthShell from '@/features/auth/ui/components/AuthShell.vue'
import AuthStepRail from '@/features/auth/ui/components/AuthStepRail.vue'

const KEY = 'pages.forgotPassword'
const STEPS = ['email', 'code', 'reset']
const ACTIONS = { email: 'sendCode', code: 'continue', reset: 'resetPassword' }

const props = defineProps({
  step: { type: String, required: true },
})

const { t } = useI18n()
const {
  form,
  errors,
  isLoading,
  resendIn,
  checkWritten,
  ensureStepAccess,
  submitStep,
  resendCode,
  goToLogin,
} = useForgotPasswordFlow(toRef(props, 'step'))

/** The step with the code says which address it went to. */
const text = computed(() =>
  props.step === 'code' && form.email
    ? t(`${KEY}.code.sentTo`, { email: form.email })
    : t(`${KEY}.${props.step}.subtitle`),
)

const goingBack = ref(false)
watch(
  () => props.step,
  (next, previous) => {
    goingBack.value = STEPS.indexOf(next) < STEPS.indexOf(previous)
  },
)

onMounted(ensureStepAccess)
</script>
