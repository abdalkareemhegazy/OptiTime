import { computed, onUnmounted, reactive, ref, unref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { useToast } from 'vue-toastification'
import { resolveAuthError } from '@/features/auth/lib/authApiErrors'
import {
  createForgotPasswordCodeSchema,
  createForgotPasswordEmailSchema,
  createForgotPasswordResetSchema,
} from '@/features/auth/model/schemas/forgot-password.schema'
import { useAuthStore } from '@/store/auth.store'

const KEY = 'pages.forgotPassword'
const RESEND_COOLDOWN_SECONDS = 30
const SCHEMAS = {
  email: createForgotPasswordEmailSchema,
  code: createForgotPasswordCodeSchema,
  reset: createForgotPasswordResetSchema,
}

/**
 * A forgotten password, in three steps with an address each: the e-mail a code
 * is sent to, the code, the new password. The server judges the code only with
 * the new password, so one it refuses leads back to its own step.
 */
export function useForgotPasswordFlow(stepRef) {
  const router = useRouter()
  const route = useRoute()
  const toast = useToast()
  const authStore = useAuthStore()
  const { t } = useI18n()

  const form = reactive({
    email: authStore.passwordRecovery.email || '',
    code: authStore.passwordRecovery.code || '',
    password: '',
    confirmPassword: '',
  })
  const errors = reactive({ email: '', code: '', password: '', confirmPassword: '', form: '' })

  /** '' | 'send' | 'resend' */
  const busy = ref('')
  const codeSentAt = ref(authStore.passwordRecovery.codeSentAt || 0)
  const now = ref(Date.now())
  let ticker = null

  const isLoading = computed(() => Boolean(busy.value))
  const resendIn = computed(() =>
    codeSentAt.value
      ? Math.max(0, RESEND_COOLDOWN_SECONDS - Math.floor((now.value - codeSentAt.value) / 1000))
      : 0,
  )

  /** Where the person was going when they were asked to sign in. */
  const query = computed(() => {
    const to = route.query.redirect
    return typeof to === 'string' && to.startsWith('/') && to !== '/login' ? { redirect: to } : {}
  })
  const goTo = (name, way = 'push') => router[way]({ name, query: query.value })

  function wrongNow() {
    const result = SCHEMAS[unref(stepRef)](t).safeParse(form)
    return result.success ? {} : result.error.flatten().fieldErrors
  }

  function validate() {
    const wrong = wrongNow()
    for (const field of Object.keys(errors)) errors[field] = wrong[field]?.[0] ?? ''
    return !Object.keys(wrong).length
  }

  /** On leaving a field: what was written in it, not that it is still empty. */
  function checkWritten(field) {
    if (form[field]) errors[field] = wrongNow()[field]?.[0] ?? ''
  }

  async function ensureStepAccess() {
    const step = unref(stepRef)
    if (step === 'email') return
    if (!authStore.passwordRecovery.email) await goTo('forgot-password-email', 'replace')
    else if (step === 'reset' && !authStore.passwordRecovery.code) {
      await goTo('forgot-password-code', 'replace')
    }
  }

  /** What went wrong is said in the form itself, per field where it belongs to one. */
  async function showFailure(error) {
    const reset = unref(stepRef) === 'reset'
    const resolved = resolveAuthError(error, t, {
      context: 'recovery',
      fallbackKey: reset ? `${KEY}.errors.resetFailed` : `${KEY}.errors.generic`,
    })
    errors.email = resolved.fields.email ?? ''
    errors.code = resolved.fields.otp ?? ''
    errors.password = resolved.fields.password ?? ''
    errors.confirmPassword = resolved.fields.password_confirmation ?? ''
    const beside = errors.email || errors.code || errors.password || errors.confirmPassword
    errors.form = beside ? '' : resolved.form
    if (reset && errors.code) {
      form.code = ''
      await goTo('forgot-password-code', 'replace')
    }
  }

  async function submitStep() {
    if (isLoading.value || !validate()) return
    busy.value = 'send'
    try {
      const step = unref(stepRef)
      if (step === 'email') {
        await authStore.requestPasswordReset(form.email)
        codeSentAt.value = authStore.passwordRecovery.codeSentAt
        await goTo('forgot-password-code')
      } else if (step === 'code') {
        authStore.savePasswordResetCode(form.code)
        await goTo('forgot-password-reset')
      } else {
        await authStore.resetPassword({ code: form.code, password: form.password })
        toast.success(t(`${KEY}.toasts.passwordResetSuccess`))
        await goTo('login')
      }
    } catch (error) {
      await showFailure(error)
    } finally {
      busy.value = ''
    }
  }

  async function resendCode() {
    if (resendIn.value || isLoading.value) return
    busy.value = 'resend'
    errors.code = ''
    errors.form = ''
    try {
      await authStore.resendPasswordResetCode()
      codeSentAt.value = authStore.passwordRecovery.codeSentAt
      toast.success(t(`${KEY}.toasts.codeResent`))
    } catch (error) {
      await showFailure(error)
    } finally {
      busy.value = ''
    }
  }

  function goToLogin() {
    authStore.clearPasswordRecovery()
    goTo('login')
  }

  // A field being put right stops being wrong.
  for (const field of ['email', 'code', 'password', 'confirmPassword']) {
    watch(
      () => form[field],
      () => {
        if (form[field]) errors.form = ''
        if (errors[field]) errors[field] = ''
      },
    )
  }

  watch(
    codeSentAt,
    (sent) => {
      window.clearInterval(ticker)
      if (!sent) return
      now.value = Date.now()
      ticker = window.setInterval(() => {
        now.value = Date.now()
        if (!resendIn.value) window.clearInterval(ticker)
      }, 1000)
    },
    { immediate: true },
  )
  onUnmounted(() => window.clearInterval(ticker))

  return {
    form,
    errors,
    isLoading,
    resendIn,
    checkWritten,
    ensureStepAccess,
    submitStep,
    resendCode,
    goToLogin,
  }
}
