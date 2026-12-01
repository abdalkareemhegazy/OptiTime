import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue'
import { useToast } from 'vue-toastification'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { resolveAuthError } from '@/features/auth/lib/authApiErrors'
import {
  createLoginSchema,
  createRecoveryCodeSchema,
  createTwoFactorSchema,
} from '@/features/auth/model/schemas/login.schema'
import { landingAfterSignIn } from '@/lib/authLanding'
import { useAuthStore } from '@/store/auth.store'

/**
 * Signing in, in up to two steps.
 *
 * Step one takes an e-mail, a university number or an employee number and the
 * password. An account with two-factor sign-in then gets step two: a code from
 * its authenticator app, or one of its recovery codes, before the challenge
 * runs out. Where the person lands afterwards depends on what their account
 * still needs (a forced password change, a required two-factor setup).
 */
export function useLoginForm() {
  const router = useRouter()
  const route = useRoute()
  const toast = useToast()
  const authStore = useAuthStore()
  const { t } = useI18n()

  const form = reactive({
    identifier: '',
    password: '',
  })

  const errors = reactive({
    identifier: '',
    password: '',
    code: '',
    form: '',
  })

  /** 'credentials' | 'two_factor' */
  const step = ref('credentials')
  const challenge = reactive({ token: '', expiresAt: 0 })
  const twoFactor = reactive({ code: '', useRecovery: false })
  const secondsLeft = ref(0)
  let countdown = null

  const focusedField = ref('')
  const showPassword = ref(false)
  const loadingMode = ref('')

  const isLoading = computed(() => Boolean(loadingMode.value))
  const isLoginLoading = computed(() => loadingMode.value === 'login')
  const isVerifying = computed(() => loadingMode.value === 'verify')
  const redirectTarget = computed(() => {
    const redirect = route.query.redirect
    return typeof redirect === 'string' && redirect.startsWith('/') && redirect !== '/login'
      ? redirect
      : '/dashboard'
  })

  /** Why the person was sent back here, when it was not their choice. */
  const reasonNotice = computed(() => {
    const reason = route.query.reason
    if (reason === 'expired') return t('pages.login.reasons.expired')
    if (reason === 'inactive') return t('pages.login.reasons.inactive')
    if (reason === 'signed_out_everywhere') return t('pages.login.reasons.signedOutEverywhere')
    return ''
  })

  function clearErrors() {
    errors.identifier = ''
    errors.password = ''
    errors.code = ''
    errors.form = ''
  }

  function validate() {
    const result = createLoginSchema(t).safeParse(form)

    errors.identifier = ''
    errors.password = ''

    if (result.success) return true

    const fieldErrors = result.error.flatten().fieldErrors
    errors.identifier = fieldErrors.identifier?.[0] ?? ''
    errors.password = fieldErrors.password?.[0] ?? ''
    return false
  }

  function validateField(field) {
    const result = createLoginSchema(t).safeParse(form)

    if (result.success) {
      errors[field] = ''
      return true
    }

    const fieldErrors = result.error.flatten().fieldErrors
    errors[field] = fieldErrors[field]?.[0] ?? ''
    return !errors[field]
  }

  async function finishSignIn() {
    toast.success(t('pages.login.toasts.success'))
    await router.push(landingAfterSignIn(authStore, redirectTarget.value))
  }

  function applyFailure(error) {
    // Resolve rather than assuming bad credentials: a lock, a switched-off
    // account, a dropped connection and a 500 each have their own message.
    const resolved = resolveAuthError(error, t, {
      context: 'login',
      fallbackKey: 'apiErrors.AUTH_INVALID_CREDENTIALS',
    })
    errors.identifier = resolved.fields.identifier ?? ''
    errors.code = resolved.fields.code ?? resolved.fields.recovery_code ?? ''
    // Shown inline by the form; a toast would only repeat it.
    errors.form = resolved.form
  }

  function startCountdown(seconds) {
    stopCountdown()
    challenge.expiresAt = Date.now() + seconds * 1000
    const tick = () => {
      secondsLeft.value = Math.max(0, Math.round((challenge.expiresAt - Date.now()) / 1000))
      if (secondsLeft.value === 0) {
        stopCountdown()
        errors.form = t('apiErrors.AUTH_2FA_CHALLENGE_EXPIRED')
      }
    }
    tick()
    countdown = window.setInterval(tick, 1000)
  }

  function stopCountdown() {
    if (countdown) window.clearInterval(countdown)
    countdown = null
  }

  async function handleLogin() {
    errors.form = ''
    if (!validate()) return false

    loadingMode.value = 'login'
    try {
      const result = await authStore.login({
        identifier: form.identifier.trim(),
        password: form.password,
      })
      if (result.status === 'two_factor') {
        challenge.token = result.challengeToken
        twoFactor.code = ''
        twoFactor.useRecovery = false
        step.value = 'two_factor'
        startCountdown(result.expiresIn)
        return true
      }
      await finishSignIn()
      return true
    } catch (error) {
      applyFailure(error)
      return false
    } finally {
      loadingMode.value = ''
    }
  }

  async function handleVerify() {
    errors.form = ''
    errors.code = ''
    const schema = twoFactor.useRecovery ? createRecoveryCodeSchema(t) : createTwoFactorSchema(t)
    const parsed = schema.safeParse({ code: twoFactor.code })
    if (!parsed.success) {
      errors.code = parsed.error.flatten().fieldErrors.code?.[0] ?? ''
      return false
    }

    loadingMode.value = 'verify'
    try {
      await authStore.verifyTwoFactor({
        challengeToken: challenge.token,
        ...(twoFactor.useRecovery
          ? { recoveryCode: parsed.data.code }
          : { code: parsed.data.code }),
      })
      stopCountdown()
      await finishSignIn()
      return true
    } catch (error) {
      applyFailure(error)
      // An expired or exhausted challenge cannot be retried: start over.
      if (error?.code === 'AUTH_2FA_CHALLENGE_EXPIRED') backToCredentials(false)
      return false
    } finally {
      loadingMode.value = ''
    }
  }

  function toggleRecovery() {
    twoFactor.useRecovery = !twoFactor.useRecovery
    twoFactor.code = ''
    errors.code = ''
  }

  function backToCredentials(clearForm = true) {
    stopCountdown()
    step.value = 'credentials'
    challenge.token = ''
    twoFactor.code = ''
    if (clearForm) {
      form.password = ''
      errors.form = ''
    }
  }

  async function loginAsDemoRole(role) {
    clearErrors()
    loadingMode.value = role
    try {
      await authStore.loginAsDemoRole(role)
      await finishSignIn()
      return true
    } catch (error) {
      applyFailure(error)
      return false
    } finally {
      loadingMode.value = ''
    }
  }

  function setFocusedField(field) {
    focusedField.value = field
  }

  function clearFocusedField() {
    focusedField.value = ''
  }

  function handleFieldBlur(field) {
    clearFocusedField()
    validateField(field)
  }

  function togglePassword() {
    showPassword.value = !showPassword.value
  }

  function isRoleLoading(role) {
    return loadingMode.value === role
  }

  watch(
    () => form.identifier,
    () => {
      if (errors.identifier) validateField('identifier')
      if (errors.form) errors.form = ''
    },
  )

  watch(
    () => form.password,
    () => {
      if (errors.password) validateField('password')
      if (errors.form) errors.form = ''
    },
  )

  watch(
    () => twoFactor.code,
    () => {
      if (errors.code) errors.code = ''
    },
  )

  onBeforeUnmount(stopCountdown)

  return {
    form,
    errors,
    step,
    twoFactor,
    secondsLeft,
    reasonNotice,
    focusedField,
    showPassword,
    isLoading,
    isLoginLoading,
    isVerifying,
    handleLogin,
    handleVerify,
    toggleRecovery,
    backToCredentials,
    loginAsDemoRole,
    isRoleLoading,
    setFocusedField,
    handleFieldBlur,
    togglePassword,
  }
}
