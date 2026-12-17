import { computed, onBeforeUnmount, onMounted, shallowRef, toValue, watch } from 'vue'
import { keptFirst } from '@/api/fresh'

/** A page looked at again after this long asks once more whether anything changed. */
const ASK_AGAIN_MS = 60 * 1000

/**
 * A screen's data: shown at once from what is kept, then checked with the
 * server, and changed on screen only when the server's answer is another one.
 *
 * @param {(get: (path: string) => Promise<any>) => Promise<any>} reading asks
 *   for all it needs with `get`, and returns what the screen reads
 * @param {{ of?: () => any, hold?: boolean }} [options] `of` is what the reading
 *   is of (a term, an address): another one is read in its place, and null
 *   reads nothing; `hold` leaves the last one up while another is on its way
 */
export function useReading(reading, { of = () => true, hold = false } = {}) {
  const data = shallowRef(null)
  const error = shallowRef(null)
  const asking = shallowRef(false)
  /** What the data on screen is of. */
  const shown = shallowRef(null)
  let turn = 0
  let askedAt = 0

  async function reload() {
    const subject = of()
    const mine = ++turn
    error.value = null
    asking.value = subject !== null
    if (!asking.value) return
    askedAt = Date.now()
    try {
      await keptFirst(reading, (made) => {
        if (mine !== turn) return
        shown.value = subject
        data.value = made
      })
    } catch (problem) {
      if (mine === turn) error.value = problem
    } finally {
      if (mine === turn) asking.value = false
    }
  }

  function lookedAtAgain() {
    if (!document.hidden && Date.now() - askedAt > ASK_AGAIN_MS) reload()
  }

  watch(
    of,
    () => {
      if (!hold) data.value = null
      reload()
    },
    { immediate: true },
  )

  /** Calls back as soon as there is something on screen, once: to open what the page's address names. */
  function onceShown(callback) {
    const stop = watch(data, (made) => {
      if (made === null) return
      stop()
      callback(made)
    })
    if (data.value !== null) {
      stop()
      callback(data.value)
    }
  }

  onMounted(() => document.addEventListener('visibilitychange', lookedAtAgain))
  onBeforeUnmount(() => {
    turn += 1
    document.removeEventListener('visibilitychange', lookedAtAgain)
  })

  return {
    data,
    /** Nothing to show yet, and it is on its way. */
    loading: computed(() => asking.value && data.value === null),
    /** What was asked for could not be had. (A failed check leaves what is on screen.) */
    failed: computed(() => Boolean(error.value) && (data.value === null || shown.value !== of())),
    /** The last one is still on screen (`hold`); the one asked for is on its way. */
    turning: computed(() => asking.value && data.value !== null && shown.value !== of()),
    error,
    reload,
    onceShown,
  }
}

/**
 * The same, for a screen that reads one address.
 *
 * @param {import('vue').MaybeRefOrGetter<string>} path empty asks nothing
 * @param {{ map?: (answer: any) => any, hold?: boolean }} [options] `map` turns
 *   the answer into what the screen reads
 */
export function useFresh(path, { map = (answer) => answer, hold = false } = {}) {
  return useReading(async (get) => map(await get(toValue(path))), {
    of: () => toValue(path) || null,
    hold,
  })
}
