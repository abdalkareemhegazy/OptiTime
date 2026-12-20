import { ref } from 'vue'
import { keptFirst, onForget } from '@/api/fresh'

/**
 * What is held of the server's, and where its reading stands: by a store, for
 * every page that reads it, or by a screen that edits what it read.
 *
 * Every page that reads a store calls `ensureInitialized` as it opens: what
 * the store holds shows at once, and the server is asked whether it still
 * stands; only another answer changes it.
 *
 * @param {(get: (path: string) => Promise<any>) => Promise<any>} reading asks
 *   for all it needs with `get`
 * @param {(made: any) => void} show puts what was read where it is held
 * @param {any} [nothing] what `show` is given when the account changes
 */
export function useShelf(reading, show, nothing = []) {
  const initialized = ref(false)
  const loading = ref(false)
  const loadError = ref(false)
  let turn = 0
  let opening = null

  /** @returns {Promise<boolean>} whether the server answered; a failure leaves what there was */
  async function refresh() {
    const mine = ++turn
    loading.value = true
    loadError.value = false
    try {
      await keptFirst(reading, (made) => {
        if (mine !== turn) return
        show(made)
        initialized.value = true
      })
      return true
    } catch {
      if (mine === turn) loadError.value = true
      return false
    } finally {
      if (mine === turn) loading.value = false
    }
  }

  /** @returns {Promise<boolean>} once there is something to show, or it could not be had */
  function ensureInitialized() {
    opening ??= refresh().finally(() => (opening = null))
    return initialized.value ? Promise.resolve(true) : opening
  }

  onForget(() => {
    turn += 1
    initialized.value = false
    loading.value = false
    loadError.value = false
    show(nothing)
  })

  return { initialized, loading, loadError, refresh, ensureInitialized }
}
