import { onScopeDispose, reactive, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'

/**
 * What a page is showing, kept in its address: coming back to the page, or
 * sending its link to somebody, shows the same thing. One object of texts;
 * what stands as it did at the start is left out of the address.
 *
 *   const shown = useAddress({ q: '', state: '', by: 'place' })
 *
 * @template {Record<string, string>} T
 * @param {T} start
 * @returns {T}
 */
export function useAddress(start) {
  const route = useRoute()
  const router = useRouter()
  const page = route.path
  const shown = reactive({ ...start })
  let turn = 0

  const asked = () =>
    Object.fromEntries(
      Object.entries(start).map(([key, text]) => {
        const said = route.query[key]
        return [key, typeof said === 'string' ? said : text]
      }),
    )

  function write() {
    if (route.path !== page) return
    const query = { ...route.query }
    for (const [key, text] of Object.entries(start)) {
      if (shown[key] === text) delete query[key]
      else query[key] = shown[key]
    }
    router.replace({ query, hash: route.hash })
  }

  Object.assign(shown, asked())
  // A link to this page from this page: a result of the top bar's search.
  watch(
    () => route.query,
    () => {
      if (route.path === page && !turn) Object.assign(shown, asked())
    },
  )
  // Written when the hand rests: a word typed is one change, not seven.
  watch(shown, () => {
    window.clearTimeout(turn)
    turn = window.setTimeout(() => {
      turn = 0
      write()
    }, 250)
  })
  onScopeDispose(() => window.clearTimeout(turn))

  return shown
}
