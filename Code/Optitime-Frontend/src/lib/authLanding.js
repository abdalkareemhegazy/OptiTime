/**
 * Where a signed-in person goes next. An account that must change its password
 * or set up two-factor sign-in is held at that step first; the server refuses
 * everything else until it is done, so there is no point opening anything else.
 *
 * @param {ReturnType<import('@/store/auth.store').useAuthStore>} authStore
 * @param {string} target where they were heading
 */
export function landingAfterSignIn(authStore, target = '/dashboard') {
  if (authStore.mustChangePassword && !authStore.isImpersonating) {
    return { name: 'change-password', query: target !== '/dashboard' ? { redirect: target } : {} }
  }
  if (authStore.twoFactorSetupRequired && !authStore.isImpersonating) {
    return { name: 'two-factor-setup', query: target !== '/dashboard' ? { redirect: target } : {} }
  }
  return target
}
