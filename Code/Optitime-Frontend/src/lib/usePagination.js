import { computed, ref, watch } from 'vue'

export const DEFAULT_PAGE_SIZE = 25
export const PAGE_SIZE_OPTIONS = Object.freeze([10, 25, 50, 100])

function clampPage(page, pages) {
  return Math.min(Math.max(1, Math.round(page) || 1), Math.max(1, pages))
}

/**
 * Client-side pagination over a list that is already loaded.
 *
 * The page follows the list: it returns to the first page when the list is
 * filtered to a different length, and steps back when rows are removed from the
 * last page, so an empty page is never shown.
 *
 * @param {import('vue').Ref<Array>|() => Array} source  the rows to page through
 * @param {{ pageSize?: number, storageKey?: string, pageSizeOptions?: number[] }} options
 *   storageKey remembers the chosen page size in this browser; pageSizeOptions
 *   are the sizes offered (a grid of cards wants multiples of its columns).
 */
export function usePagination(
  source,
  { pageSize = DEFAULT_PAGE_SIZE, storageKey = '', pageSizeOptions = PAGE_SIZE_OPTIONS } = {},
) {
  const items = computed(() => {
    const value = typeof source === 'function' ? source() : source.value
    return Array.isArray(value) ? value : []
  })

  const size = ref(keptPageSize(storageKey, pageSize, pageSizeOptions))
  const page = ref(1)

  const total = computed(() => items.value.length)
  const pages = computed(() => Math.max(1, Math.ceil(total.value / size.value)))
  const pageItems = computed(() => {
    const start = (page.value - 1) * size.value
    return items.value.slice(start, start + size.value)
  })

  // 1-based, inclusive, and 0 when there is nothing to show.
  const from = computed(() => (total.value ? (page.value - 1) * size.value + 1 : 0))
  const to = computed(() => Math.min(total.value, page.value * size.value))
  const enabled = computed(() => total.value > size.value)

  function setPage(value) {
    page.value = clampPage(value, pages.value)
  }

  function setPageSize(value) {
    const next = Number(value) || DEFAULT_PAGE_SIZE
    // Keep the first visible row in view instead of jumping to an unrelated page.
    const anchor = (page.value - 1) * size.value
    size.value = next
    page.value = clampPage(
      Math.floor(anchor / next) + 1,
      Math.max(1, Math.ceil(total.value / next)),
    )
    keepPageSize(storageKey, next)
  }

  watch(total, (count, previous) => {
    if (count !== previous && page.value !== 1 && count <= (page.value - 1) * size.value) {
      // The rows this page held are gone (filtered out or deleted).
      page.value = clampPage(page.value, Math.max(1, Math.ceil(count / size.value)))
    }
  })

  /** Call when the list is filtered or searched, to start again from the top. */
  function reset() {
    page.value = 1
  }

  return {
    page,
    pageSize: size,
    pages,
    total,
    from,
    to,
    pageItems,
    pageSizeOptions: [...pageSizeOptions],
    enabled,
    setPage,
    setPageSize,
    reset,
  }
}

/** The page size chosen for a list in this browser, else the list's own. */
export function keptPageSize(storageKey, fallback, options = PAGE_SIZE_OPTIONS) {
  if (!storageKey) return fallback
  try {
    const stored = Number(window.localStorage.getItem(`optitime.pageSize.${storageKey}`))
    return options.includes(stored) ? stored : fallback
  } catch {
    return fallback
  }
}

export function keepPageSize(storageKey, value) {
  if (!storageKey) return
  try {
    window.localStorage.setItem(`optitime.pageSize.${storageKey}`, String(value))
  } catch {
    // Storage can be unavailable; the choice then lasts for this visit only.
  }
}

/**
 * The page numbers to offer: the first and last page, the current one with its
 * neighbours, and a gap marker where numbers were left out.
 *
 * @returns {Array<number|'gap'>}
 */
export function pageWindow(current, pages, span = 1) {
  if (pages <= 1) return [1]
  const wanted = new Set([1, pages])
  for (let page = current - span; page <= current + span; page += 1) {
    if (page >= 1 && page <= pages) wanted.add(page)
  }

  const sorted = [...wanted].sort((a, b) => a - b)
  const result = []
  let previous = 0
  for (const page of sorted) {
    if (previous && page - previous > 1) result.push('gap')
    result.push(page)
    previous = page
  }
  return result
}
