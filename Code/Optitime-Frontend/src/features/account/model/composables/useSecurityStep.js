import { useRoute, useRouter } from 'vue-router'
import { landingAfterSignIn } from '@/lib/authLanding'
import { useAuthStore } from '@/store/auth.store'

/**
 * A step the account owes before the system opens (a new password, two-factor
 * sign-in): on to where the person was going, or to the next such step, and
 * the way out for whoever will not do it now.
 */
export function useSecurityStep() {
  const route = useRoute()
  const router = useRouter()
  const authStore = useAuthStore()

  function goOn() {
    const to = route.query.redirect
    const target = typeof to === 'string' && to.startsWith('/') ? to : '/dashboard'
    return router.replace(landingAfterSignIn(authStore, target))
  }

  async function signOut() {
    await authStore.logout()
    await router.replace({ name: 'login' })
  }

  return { goOn, signOut }
}
