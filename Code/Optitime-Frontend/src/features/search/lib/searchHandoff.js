import { onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'

/**
 * Picks up a search handed over from the top bar.
 *
 * A result in the global search is a row on a screen that already exists, so
 * choosing one goes to that screen with `?q=` on the address. The screen fills
 * its own search box with those words and then takes the parameter off the
 * address again — otherwise a reload, or a step back, would silently re-apply
 * a filter the person had since cleared.
 *
 * @param {import('vue').Ref<string>} searchRef the screen's own search box
 */
export function useSearchHandoff(searchRef) {
  const route = useRoute()
  const router = useRouter()

  onMounted(() => {
    const handed = `${route.query.q ?? ''}`.trim()
    if (!handed) return
    searchRef.value = handed

    const rest = { ...route.query }
    delete rest.q
    router.replace({ path: route.path, query: rest })
  })
}
