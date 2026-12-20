/**
 * The API's address, `/api` included (see the backend's RouteServiceProvider).
 *
 * While developing it is the page's own: Vite passes `/api` on to the server
 * (`vite.config.js`), so nothing is asked twice and a phone on the same
 * network needs no address of its own. A built site uses `VITE_API_BASE_URL`,
 * given `/api` when it names only the host, or its own address without it.
 */
export function getApiBaseUrl() {
  const own = `${window.location.origin}/api`
  if (import.meta.env.DEV) return own

  const base = String(import.meta.env.VITE_API_BASE_URL ?? '')
    .trim()
    .replace(/\/+$/, '')
  try {
    const url = new URL(base)
    return url.pathname === '/' ? `${url.origin}/api` : base
  } catch {
    return own
  }
}
