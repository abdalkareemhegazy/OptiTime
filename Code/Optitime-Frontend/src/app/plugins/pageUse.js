import { countVisit } from '@/features/navigation/lib/pageUse'
import { useAuthStore } from '@/store/auth.store'

/** Counts the pages a person opens, for the shortcuts on their home screen. */
export function setupPageUse({ router }) {
  router.afterEach((to, from) => {
    if (to.meta.requiresAuth && to.name !== from.name) countVisit(useAuthStore().user?.id, to.name)
  })
}
