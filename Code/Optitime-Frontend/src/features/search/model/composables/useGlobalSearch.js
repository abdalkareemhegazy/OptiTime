import { computed, ref, watch } from 'vue'
import { searchService } from '@/features/search/api/search.service'
import { flatten } from '@/features/search/lib/searchTargets'

/** Long enough that a pause reads as "done typing", short enough to feel live. */
const SETTLE_MS = 220

/**
 * The search box's own state: what was typed, what came back, and which row
 * the keyboard is on.
 *
 * Two things matter and neither is obvious. A search that has been overtaken
 * must never be the one that lands, so each request is aborted when the next
 * begins and an answer is only kept if it is still the newest. And a failure
 * is reported as one plain line: whatever the server said about it is for the
 * console, not for somebody looking for a room.
 */
export function useGlobalSearch() {
  const term = ref('')
  const groups = ref([])
  const total = ref(0)
  const minLength = ref(2)
  const busy = ref(false)
  const failed = ref(false)
  /** True once a search has answered for the words now in the box. */
  const answered = ref(false)
  const cursor = ref(-1)

  const rows = computed(() => flatten(groups.value))
  const tooShort = computed(() => term.value.trim().length < minLength.value)
  const empty = computed(() => answered.value && !tooShort.value && rows.value.length === 0)

  let inFlight = null
  let timer = 0

  function clear() {
    window.clearTimeout(timer)
    inFlight?.abort()
    inFlight = null
    groups.value = []
    total.value = 0
    busy.value = false
    failed.value = false
    answered.value = false
    cursor.value = -1
  }

  async function run(text) {
    inFlight?.abort()
    const controller = new AbortController()
    inFlight = controller
    busy.value = true
    failed.value = false

    try {
      const answer = await searchService.searchEverything(text, { signal: controller.signal })
      // An answer to words that are no longer in the box is thrown away.
      if (controller !== inFlight) return
      groups.value = answer.groups
      total.value = answer.total
      minLength.value = answer.minLength
      answered.value = true
      cursor.value = answer.groups.length ? 0 : -1
    } catch (error) {
      if (controller !== inFlight || error?.name === 'AbortError') return
      groups.value = []
      total.value = 0
      failed.value = true
      answered.value = true
      // The reason belongs in the console; the box says one plain line.
      console.warn('[search] request failed', error)
    } finally {
      if (controller === inFlight) busy.value = false
    }
  }

  watch(term, (value) => {
    window.clearTimeout(timer)
    const text = value.trim()
    if (text.length < minLength.value) {
      inFlight?.abort()
      inFlight = null
      groups.value = []
      total.value = 0
      busy.value = false
      failed.value = false
      answered.value = false
      cursor.value = -1
      return
    }
    answered.value = false
    timer = window.setTimeout(() => run(text), SETTLE_MS)
  })

  /** Walks the flat list, wrapping at both ends. */
  function move(step) {
    const count = rows.value.length
    if (!count) return
    cursor.value = (cursor.value + step + count) % count
  }

  const highlighted = computed(() => rows.value[cursor.value] ?? null)

  return {
    term,
    groups,
    rows,
    total,
    minLength,
    busy,
    failed,
    tooShort,
    empty,
    cursor,
    highlighted,
    move,
    clear,
  }
}
