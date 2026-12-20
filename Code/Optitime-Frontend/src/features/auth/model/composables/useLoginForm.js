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
import { westernDigits } from '@/lib/digits'
import { useAuthStore } from '@/store/auth.store'

/** Why the person was sent back here, when it was not their choice. */
const REASONS = {
  expired: 'pages.login.reasons.expired',
  inactive: 'pages.login.reasons.inactive',
  signed_out_everywhere: 'pages.login.reasons.signedOutEverywhere',
}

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

  const form = reactive({ identifier: '', password: '' })
  const errors = reactive({ identifier: '', password: '', code: '', form: '' })

  /** 'credentials' | 'two_factor' */
  const step = ref('credentials')
  const challenge = reactive({ token: '', expiresAt: 0 })
  const twoFactor = reactive({ code: '', useRecovery: false })
  const secondsLeft = ref(0)
  let countdown = null

  const isLoading = ref(false)

  const redirectTarget = computed(() => {
    const redirect = route.query.redirect
    return typeof redirect === 'string' && redirect.startsWith('/') && redirect !== '/login'
      ? redirect
      : '/dashboard'
  })
  const reasonNotice = computed(() =>
    REASONS[route.query.reason] ? t(REASONS[route.query.reason]) : '',
  )

  /** What is written, as the server keeps it: no spaces round it, digits as 0 to 9. */
  const written = () => ({
    identifier: westernDigits(form.identifier).trim(),
    password: form.password,
  })

  function wrongNow() {
    const result = createLoginSchema(t).safeParse(written())
    return result.success ? {} : result.error.flatten().fieldErrors
  }

  function validate() {
    const wrong = wrongNow()
    for (const field of ['identifier', 'password']) errors[field] = wrong[field]?.[0] ?? ''
    return !Object.keys(wrong).length
  }

  /** On leaving a field: what was written in it, not that it is still empty. */
  function checkWritten(field) {
    if (form[field]) errors[field] = wrongNow()[field]?.[0] ?? ''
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
    // Said once: beside its field, or above the form when it belongs to none.
    errors.form = errors.identifier || errors.code ? '' : resolved.form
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
    if (isLoading.value) return
    errors.form = ''
    if (!validate()) return

    isLoading.value = true
    try {
      const result = await authStore.login(written())
      if (result.status === 'two_factor') {
        challenge.token = result.challengeToken
        twoFactor.code = ''
        twoFactor.useRecovery = false
        step.value = 'two_factor'
        startCountdown(result.expiresIn)
        return
      }
      await finishSignIn()
    } catch (error) {
      applyFailure(error)
    } finally {
      isLoading.value = false
    }
  }

  /** The sixth digit sends the code, and so does the button: once between them. */
  async function handleVerify() {
    if (isLoading.value) return
    errors.form = ''
    errors.code = ''
    const schema = twoFactor.useRecovery ? createRecoveryCodeSchema(t) : createTwoFactorSchema(t)
    const parsed = schema.safeParse({ code: westernDigits(twoFactor.code) })
    if (!parsed.success) {
      errors.code = parsed.error.flatten().fieldErrors.code?.[0] ?? ''
      return
    }

    isLoading.value = true
    try {
      await authStore.verifyTwoFactor({
        challengeToken: challenge.token,
        [twoFactor.useRecovery ? 'recoveryCode' : 'code']: parsed.data.code,
      })
      stopCountdown()
      await finishSignIn()
    } catch (error) {
      applyFailure(error)
      // An expired or exhausted challenge cannot be retried: start over.
      if (error?.code === 'AUTH_2FA_CHALLENGE_EXPIRED') backToCredentials(false)
    } finally {
      isLoading.value = false
    }
  }

  function toggleRecovery() {
    twoFactor.useRecovery = !twoFactor.useRecovery
    twoFactor.code = ''
    errors.code = ''
    errors.form = ''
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

  // A field being put right stops being wrong.
  for (const field of ['identifier', 'password']) {
    watch(
      () => form[field],
      (value) => {
        if (errors[field]) errors[field] = ''
        if (errors.form && value) errors.form = ''
      },
    )
  }
  watch(
    () => twoFactor.code,
    (value) => {
      if (value) errors.code = ''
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
    isLoading,
    checkWritten,
    handleLogin,
    handleVerify,
    toggleRecovery,
    backToCredentials,
  }
}
