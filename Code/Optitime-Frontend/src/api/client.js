import { getApiBaseUrl } from '@/api/config'
import i18n from '@/i18n'
import { deviceLabel } from '@/lib/deviceLabel'
import { getStoredToken } from '@/lib/authSession'
import { ref } from 'vue'

/** How many requests a person is waiting for (`skipLoading` ones are not among them). */
export const requestsRunning = ref(0)

/**
 * What the app does when the server says the session cannot go on as it is.
 * Registered once at start-up (`app/plugins/securityHandlers.js`) so this
 * module does not import the router or the stores.
 *
 * - `expired(code)`        401: the token ended (idle, signed out elsewhere)
 * - `inactive()`           AUTH_ACCOUNT_INACTIVE: the account was switched off
 * - `passwordChange()`     AUTH_PASSWORD_CHANGE_REQUIRED
 * - `twoFactorSetup()`     AUTH_2FA_SETUP_REQUIRED
 * - `stepUp(method)`       AUTH_STEP_UP_REQUIRED: resolves true once confirmed
 * - `maintenance(details)` GEN_MAINTENANCE: the system is closed for maintenance
 */
const securityHandlers = {
  expired: null,
  inactive: null,
  passwordChange: null,
  twoFactorSetup: null,
  stepUp: null,
  maintenance: null,
}

export function registerSecurityHandlers(handlers) {
  Object.assign(securityHandlers, handlers)
}

const savedListeners = []

/** Calls back with the address after anything the server has accepted a change to. */
export function onSaved(listener) {
  savedListeners.push(listener)
}

function currentLocale() {
  const locale = i18n.global.locale
  const value = typeof locale === 'string' ? locale : locale?.value
  return value === 'en' ? 'en' : 'ar'
}

/**
 * @param {string} path - e.g. `/auth/login` or `auth/login`
 * @param {RequestInit & { json?: unknown }} options
 * @returns {Promise<Response>}
 */
export async function apiFetch(path, options = {}) {
  const base = getApiBaseUrl().replace(/\/+$/, '')
  let normalizedPath = path.startsWith('/') ? path : `/${path}`
  // Base already ends with /api; strip a duplicate /api prefix from the path (avoids /api/api/... → 404).
  if (/^\/api(\/|$)/.test(normalizedPath) && base.toLowerCase().endsWith('/api')) {
    normalizedPath = normalizedPath.replace(/^\/api(?=\/|$)/, '') || '/'
  }
  const url = `${base}${normalizedPath}`

  const headers = new Headers(options.headers ?? {})

  if (!headers.has('Accept')) {
    headers.set('Accept', 'application/json')
  }
  // The server answers in the language on screen: validation messages and
  // error text arrive in Arabic inside the Arabic interface.
  if (!headers.has('Accept-Language')) {
    headers.set('Accept-Language', currentLocale())
  }
  // Names this browser in the account's list of signed-in devices.
  if (!headers.has('X-Device-Name')) {
    headers.set('X-Device-Name', deviceLabel())
  }

  const { json: jsonBody, skipLoading = false, ...rest } = options
  // Client-only options; fetch must not receive them.
  delete rest.skipAuthRedirect
  delete rest.skipStepUp
  delete rest.skipMaintenance
  let body = rest.body
  if (jsonBody !== undefined) {
    body = JSON.stringify(jsonBody)
    if (!headers.has('Content-Type')) {
      headers.set('Content-Type', 'application/json')
    }
  }

  const token = options.token ?? getStoredToken()
  if (token) {
    headers.set('Authorization', `Bearer ${token}`)
  }

  if (!skipLoading) requestsRunning.value += 1
  try {
    // What is worth keeping is kept by `api/fresh.js`, in this tab: never on the disk.
    return await fetch(url, { cache: 'no-store', ...rest, headers, body })
  } finally {
    if (!skipLoading) requestsRunning.value -= 1
  }
}

/**
 * Hands a refusal to whoever deals with it. Returns true when the request
 * should be sent again (a step-up was just confirmed).
 */
async function handleSecurityRefusal(status, data, options, hadToken) {
  const code = typeof data?.code === 'string' ? data.code : ''

  if (status === 401 && hadToken && !options.skipAuthRedirect) {
    securityHandlers.expired?.(code)
    return false
  }
  if (code === 'AUTH_ACCOUNT_INACTIVE') {
    securityHandlers.inactive?.()
    return false
  }
  if (code === 'AUTH_PASSWORD_CHANGE_REQUIRED') {
    securityHandlers.passwordChange?.()
    return false
  }
  if (code === 'AUTH_2FA_SETUP_REQUIRED') {
    securityHandlers.twoFactorSetup?.()
    return false
  }
  if (code === 'GEN_MAINTENANCE' && !options.skipMaintenance) {
    securityHandlers.maintenance?.(data?.details ?? {})
    return false
  }
  if (code === 'AUTH_STEP_UP_REQUIRED' && !options.skipStepUp && securityHandlers.stepUp) {
    try {
      return Boolean(await securityHandlers.stepUp(data?.details?.method ?? 'password'))
    } catch {
      return false
    }
  }
  return false
}

/** The changes on their way, by what each asks for. */
const changing = new Map()

/**
 * Asks, and reads the answer as JSON. A change still on its way is not sent a
 * second time (a double click): whoever asks again shares its answer.
 *
 * @param {string} path
 * @param {RequestInit & { json?: unknown, skipLoading?: boolean, skipAuthRedirect?: boolean, skipStepUp?: boolean }} options
 * @returns {Promise<{ data: unknown, response: Response, size?: number }>}
 */
export function apiJson(path, options = {}) {
  if (!options.method || options.method === 'GET' || options.body) return askJson(path, options)

  const what = `${options.method} ${path} ${JSON.stringify(options.json)}`
  if (!changing.has(what)) {
    changing.set(
      what,
      askJson(path, options).finally(() => changing.delete(what)),
    )
  }
  return changing.get(what)
}

async function askJson(path, options) {
  const hadToken = Boolean(options.token ?? getStoredToken())
  const response = await apiFetch(path, options)
  // Asked with the mark of what it already has (`If-None-Match`): nothing changed.
  if (response.status === 304) return { data: null, response }

  const text = await response.text()
  let data = null
  if (text) {
    try {
      data = JSON.parse(text)
    } catch {
      data = { message: text }
    }
  }

  if (!response.ok) {
    const retry = await handleSecurityRefusal(response.status, data, options, hadToken)
    if (retry) {
      // Once only: a second refusal is reported rather than asked again.
      return askJson(path, { ...options, skipStepUp: true })
    }
    throw requestError(response, data)
  }

  if (options.method && options.method !== 'GET') {
    for (const listener of savedListeners) listener(path)
  }
  return { data, response, size: text.length }
}

function requestError(response, data) {
  const err = new Error(
    (data && typeof data === 'object' && data.message) || response.statusText || 'Request failed',
  )
  err.status = response.status
  err.data = data
  err.code = (data && typeof data === 'object' && data.code) || ''
  // The language the server wrote its message in, so a screen only shows it
  // when it matches the interface.
  err.locale = response.headers.get('Content-Language') || ''
  err.retryAfter = Number(response.headers.get('Retry-After')) || null
  return err
}

/** The file name a download was sent with, UTF-8 form first (Arabic names). */
function fileNameFrom(response, fallback) {
  const header = response.headers.get('Content-Disposition') || ''
  const star = header.match(/filename\*=UTF-8''([^;]+)/i)
  if (star) {
    try {
      return decodeURIComponent(star[1])
    } catch {
      // Fall through to the plain name.
    }
  }
  const plain = header.match(/filename="?([^";]+)"?/i)
  return plain ? plain[1] : fallback
}

/**
 * A file from the API, with the same refusals handled as `apiJson` (a
 * download that asks for step-up is retried once confirmed).
 *
 * @returns {Promise<{ blob: Blob, fileName: string }>}
 */
export async function apiBlob(path, options = {}) {
  const hadToken = Boolean(options.token ?? getStoredToken())
  const response = await apiFetch(path, {
    ...options,
    headers: { Accept: '*/*', ...(options.headers ?? {}) },
  })

  if (!response.ok) {
    const data = parseBody(await response.text())
    const retry = await handleSecurityRefusal(response.status, data, options, hadToken)
    if (retry) {
      return apiBlob(path, { ...options, skipStepUp: true })
    }
    throw requestError(response, data)
  }

  return {
    blob: await response.blob(),
    fileName: fileNameFrom(response, options.fileName || 'download'),
  }
}

function parseBody(text) {
  if (!text) return null
  try {
    return JSON.parse(text)
  } catch {
    return { message: text }
  }
}

/** Hands a blob to the browser as a download. */
export function saveBlob(blob, fileName) {
  const url = window.URL.createObjectURL(blob)
  const link = document.createElement('a')
  link.href = url
  link.download = fileName
  document.body.appendChild(link)
  link.click()
  link.remove()
  window.setTimeout(() => window.URL.revokeObjectURL(url), 1000)
}
