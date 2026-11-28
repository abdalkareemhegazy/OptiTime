import { isStaleBundle, recordError } from '@/features/errors/lib/errorReports'

const RELOADED_KEY = 'optitime.reloadedFor'

/**
 * What the app does when it breaks rather than when the server refuses:
 *
 * - A screen that fails to draw (an error while setting up or rendering a
 *   page) shows the "something went wrong" page with a reference, instead of
 *   a blank area. Errors inside a button's handler are left to the screen,
 *   which reports them itself.
 * - A piece of the app that cannot be loaded — usually because a newer
 *   version was deployed while the tab was open — reloads the page once; if
 *   that does not help, the page says a new version is waiting.
 */
export function setupErrorPages({ app, router }) {
  app.config.errorHandler = (error, instance, info) => {
    const where = String(info || '')
    const fatal = /render|setup function|beforeMount|mounted hook/i.test(where)
    const current = router.currentRoute.value
    const reference = recordError(error, { path: current.fullPath, where })
    if (!fatal || current.meta?.errorPage) return
    router.replace({ name: 'server-error', query: { ref: reference, from: current.fullPath } })
  }

  router.onError((error, to) => {
    // Nothing loads without a network; reloading would only show the
    // browser's own error page, so say it plainly instead.
    if (isStaleBundle(error) && typeof navigator !== 'undefined' && !navigator.onLine) {
      if (to?.name !== 'connection-error') {
        router.replace({ name: 'connection-error', query: { redirect: to?.fullPath || '' } })
      }
      return
    }
    if (!isStaleBundle(error)) {
      const reference = recordError(error, { path: to?.fullPath || '', where: 'navigation' })
      router.replace({ name: 'server-error', query: { ref: reference, from: to?.fullPath || '' } })
      return
    }
    let reloadedFor = ''
    try {
      reloadedFor = window.sessionStorage.getItem(RELOADED_KEY) || ''
    } catch {
      // Without storage a second reload is still better than a dead link.
    }
    if (to?.fullPath && reloadedFor !== to.fullPath) {
      try {
        window.sessionStorage.setItem(RELOADED_KEY, to.fullPath)
      } catch {
        // See above.
      }
      window.location.assign(to.fullPath)
      return
    }
    router.replace({ name: 'server-error', query: { reason: 'update', from: to?.fullPath || '' } })
  })
}
