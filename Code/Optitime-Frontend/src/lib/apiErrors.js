import i18n from '@/i18n'
import { localText } from '@/lib/names'

/**
 * Turns any failed API call into a sentence in the interface language.
 *
 * Every error the server sends carries a code (`AUTH_ACCOUNT_LOCKED`,
 * `USR_LAST_ADMIN`, `GEN_VALIDATION_FAILED`, …) and a message written in the
 * language the request asked for. The code is translated here first; the
 * server's own message is used only when it is in the language on screen; the
 * HTTP status is the last resort. Nothing in another language ever leaks in.
 */

function t(key, params) {
  return i18n.global.t(key, params)
}

function te(key) {
  return i18n.global.te(key)
}

function locale() {
  const value = i18n.global.locale
  return typeof value === 'string' ? value : value?.value
}

export function apiErrorCode(error) {
  return (typeof error?.code === 'string' && error.code) || error?.data?.code || ''
}

export function apiErrorDetails(error) {
  const details = error?.data?.details
  return details && typeof details === 'object' ? details : {}
}

/** Whether the server wrote this error in the language on screen. */
function speaksOurLanguage(error) {
  return Boolean(error?.locale) && error.locale === locale()
}

function statusKey(status) {
  if (!status) return 'apiErrors.NETWORK'
  if (status === 401) return 'apiErrors.AUTH_UNAUTHENTICATED'
  if (status === 403) return 'apiErrors.GEN_FORBIDDEN'
  if (status === 404) return 'apiErrors.GEN_NOT_FOUND'
  if (status === 409) return 'apiErrors.GEN_CONFLICT'
  if (status === 422) return 'apiErrors.GEN_VALIDATION_FAILED'
  if (status === 423) return 'apiErrors.GEN_LOCKED'
  if (status === 429) return 'apiErrors.GEN_TOO_MANY_REQUESTS'
  if (status === 503) return 'apiErrors.GEN_MAINTENANCE'
  if (status >= 500) return 'apiErrors.GEN_SERVER_ERROR'
  return 'apiErrors.GEN_HTTP_ERROR'
}

/** Values the translated sentences can use: minutes left, attempts left, the work a shut window holds, … */
function paramsFor(error) {
  const details = apiErrorDetails(error)
  const seconds = Number(details.retry_after ?? error?.retryAfter) || 0
  return {
    ...details,
    minutes: seconds ? Math.max(1, Math.ceil(seconds / 60)) : '',
    seconds: seconds || '',
    work: localText(details, 'window_name', locale()) || t('apiErrors.thisWork'),
  }
}

/**
 * @param {unknown} error rejected value from `apiJson`
 * @param {{ fallbackKey?: string }} options
 */
export function describeApiError(error, { fallbackKey } = {}) {
  if (!error?.status) return t('apiErrors.NETWORK')

  const code = apiErrorCode(error)
  if (code && te(`apiErrors.${code}`)) return t(`apiErrors.${code}`, paramsFor(error))

  const message = error?.data?.message
  if (speaksOurLanguage(error) && typeof message === 'string' && message.trim()) {
    return message.trim()
  }

  return t(fallbackKey && te(fallbackKey) ? fallbackKey : statusKey(error.status))
}

/**
 * Field errors for a form, keyed by field name. The server writes them in the
 * request's language; when it did not (an older answer) each field gets the
 * generic "not valid" line instead of foreign text.
 *
 * @returns {Record<string, string>}
 */
export function apiFieldErrors(error) {
  const bag = error?.data?.errors
  if (!bag || typeof bag !== 'object') return {}

  const out = {}
  for (const [field, messages] of Object.entries(bag)) {
    const first = Array.isArray(messages) ? messages[0] : messages
    if (typeof first !== 'string' || !first) continue
    out[field] = speaksOurLanguage(error) ? first : t('apiErrors.FIELD_INVALID')
  }
  return out
}
