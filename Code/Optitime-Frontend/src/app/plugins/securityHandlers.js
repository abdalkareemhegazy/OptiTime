import { registerSecurityHandlers } from '@/api/client'
import { useStepUpStore } from '@/features/account/model/stores/stepUp.store'
import { useSystemStatusStore } from '@/features/system/model/stores/systemStatus.store'
import { useAuthStore } from '@/store/auth.store'

/**
 * Wires the server's session refusals to the router and the stores.
 *
 * - A token that ended (idle, or signed out from another device) sends the
 *   person to sign in again, saying why.
 * - A switched-off account is signed out on the spot.
 * - A pending password change or two-factor setup holds the person on that
 *   step: the server refuses everything else until it is done.
 * - A sensitive action opens the "confirm it is you" dialog and is repeated
 *   once confirmed.
 * - A system closed for maintenance shows the maintenance screen, which
 *   comes back by itself when it reopens.
 */
export function setupSecurityHandlers({ router, pinia }) {
  let leaving = false

  function toLogin(reason) {
    const authStore = useAuthStore(pinia)
    if (leaving || !authStore.user) return
    leaving = true
    const current = router.currentRoute.value
    authStore.dropSession()
    router
      .replace({
        name: 'login',
        query: {
          reason,
          ...(current.meta?.requiresAuth ? { redirect: current.fullPath } : {}),
        },
      })
      .finally(() => {
        leaving = false
      })
  }

  function hold(stepName, patch) {
    const authStore = useAuthStore(pinia)
    if (!authStore.user) return
    authStore.setUser({
      ...authStore.user,
      security: { ...authStore.user.security, ...patch },
    })
    if (router.currentRoute.value.name !== stepName) {
      router.replace({ name: stepName, query: { redirect: router.currentRoute.value.fullPath } })
    }
  }

  registerSecurityHandlers({
    expired: () => toLogin('expired'),
    inactive: () => toLogin('inactive'),
    passwordChange: () => hold('change-password', { mustChangePassword: true }),
    twoFactorSetup: () =>
      hold('two-factor-setup', { twoFactorSetupRequired: true, twoFactorRequired: true }),
    stepUp: (method) => useStepUpStore(pinia).request(method),
    maintenance: (details) => {
      useSystemStatusStore(pinia).markClosed(details)
      const current = router.currentRoute.value
      if (current.name === 'maintenance') return
      router.replace({
        name: 'maintenance',
        query: current.meta?.requiresAuth ? { redirect: current.fullPath } : {},
      })
    },
  })
}
