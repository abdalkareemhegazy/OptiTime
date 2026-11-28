/**
 * A notification clicked while the app is already open is routed inside that
 * tab (the service worker posts the route here) instead of opening a new one.
 */
export function setupPushNavigation({ router }) {
  if (typeof navigator === 'undefined' || !('serviceWorker' in navigator)) return
  navigator.serviceWorker.addEventListener('message', (event) => {
    if (event.data?.type !== 'optitime:navigate') return
    const route = typeof event.data.route === 'string' ? event.data.route : ''
    if (!route.startsWith('/') || route.startsWith('//')) return
    router.push(route).catch(() => {})
  })
}
