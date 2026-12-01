import { apiErrorCode, apiFieldErrors, describeApiError } from '@/lib/apiErrors'

/**
 * Translates a failed sign-in, recovery or password step into localised copy.
 *
 * The API names what went wrong with a code (`AUTH_INVALID_CREDENTIALS`,
 * `AUTH_ACCOUNT_LOCKED`, `AUTH_OTP_EXPIRED`, …) and writes its field messages in
 * the language the request asked for, so this no longer guesses from English
 * sentences. A dropped connection and a demo-mode refusal have no status and
 * are named separately.
 */

/** Demo mode throws plain `{ code }` objects without an HTTP status. */
const DEMO_CODES = {
  INVALID_CREDENTIALS: 'apiErrors.AUTH_INVALID_CREDENTIALS',
  RESET_NOT_ALLOWED: 'apiErrors.AUTH_OTP_INVALID',
  WEAK_PASSWORD: 'apiErrors.GEN_VALIDATION_FAILED',
  MISSING_EMAIL: 'pages.forgotPassword.errors.emailField',
}

/**
 * @param {unknown} error   rejected value from the API client
 * @param {(key: string) => string} t   vue-i18n translate function
 * @param {{ context?: 'login'|'recovery', fallbackKey?: string }} options
 * @returns {{ form: string, fields: Record<string, string> }}
 */
export function resolveAuthError(error, t, options = {}) {
  const { fallbackKey = 'apiErrors.GEN_HTTP_ERROR' } = options

  if (!error?.status) {
    const demoKey = DEMO_CODES[error?.code]
    return { form: t(demoKey ?? 'apiErrors.NETWORK'), fields: {} }
  }

  const fields = apiFieldErrors(error)
  // The sign-in form has a single identifier box, whichever name the server used.
  if (fields.email && !fields.identifier) fields.identifier = fields.email

  const code = apiErrorCode(error)
  if (code && code !== 'GEN_VALIDATION_FAILED') {
    return { form: describeApiError(error, { fallbackKey }), fields }
  }

  // A lone field error says more than a generic form message.
  const values = Object.values(fields)
  const form = values.length === 1 ? values[0] : describeApiError(error, { fallbackKey })

  return { form, fields }
}
