/**
 * The last thing that broke in this tab, kept so the error page can show a
 * reference and the address to try again. Only what a person could read back
 * to support: a short reference, when, where, and the error's kind — never
 * the stack or the data on screen.
 */
const KEY = 'optitime.lastError'

/** A short reference such as "E-7K3Q-92XD", easy to read over the phone. */
export function newReference() {
  const alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'
  const pick = (n) =>
    Array.from({ length: n }, () => alphabet[Math.floor(Math.random() * alphabet.length)]).join('')
  return `E-${pick(4)}-${pick(4)}`
}

/** Whether an error is the browser failing to load a piece of the app (usually after an update). */
export function isStaleBundle(error) {
  const text = String(error?.message ?? error ?? '')
  return /dynamically imported module|Importing a module script failed|Loading chunk|ChunkLoadError|error loading dynamically/i.test(
    text,
  )
}

/**
 * @param {unknown} error
 * @param {{ path?: string, where?: string, reference?: string }} context
 * @returns {string} the reference
 */
export function recordError(error, { path = '', where = '', reference = '' } = {}) {
  const entry = {
    reference: reference || newReference(),
    at: new Date().toISOString(),
    path,
    where,
    kind: error?.name || 'Error',
  }
  // Kept for whoever opens the console with the reference in hand.
  console.error(`[${entry.reference}]`, error)
  try {
    window.sessionStorage.setItem(KEY, JSON.stringify(entry))
  } catch {
    // Private windows may refuse; the page still shows the reference in its address.
  }
  return entry.reference
}

export function lastError() {
  try {
    return JSON.parse(window.sessionStorage.getItem(KEY) || 'null')
  } catch {
    return null
  }
}
