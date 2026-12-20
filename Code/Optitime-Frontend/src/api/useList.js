import { computed, ref, toValue, watch } from 'vue'
import { queryOf } from '@/api/queryOf'
import { useFresh } from '@/api/useFresh'
import { DEFAULT_PAGE_SIZE, keepPageSize, keptPageSize } from '@/lib/usePagination'
import { useSettled } from '@/lib/useSettled'

/**
 * A long list the server keeps, read a page at a time: it finds, narrows,
 * orders and counts, and the screen asks for the page it shows. While another
 * page is on its way the last one stays on screen (`turning`).
 *
 * @param {string} path
 * @param {Record<string, import('vue').MaybeRefOrGetter>} filters by the name the
 *   server reads each under; an empty one is left out, and `q`, what is typed,
 *   waits for a pause. Changing any of them starts from the first page.
 * @param {{ pageSize?: number, storageKey?: string }} [options] `storageKey`
 *   remembers the chosen page size in this browser
 */
export function useList(
  path,
  filters = {},
  { pageSize = DEFAULT_PAGE_SIZE, storageKey = '' } = {},
) {
  const size = ref(keptPageSize(storageKey, pageSize))
  const page = ref(1)

  const words = useSettled(() => toValue(filters.q))
  const wanted = computed(() => ({
    ...Object.fromEntries(Object.entries(filters).map(([name, value]) => [name, toValue(value)])),
    q: words.value,
  }))
  // At once, so the address never asks for the old page of a new list.
  watch(
    () => queryOf(wanted.value),
    () => (page.value = 1),
    { flush: 'sync' },
  )

  const address = computed(
    () => path + queryOf({ ...wanted.value, page: page.value, per_page: size.value }),
  )
  const { data, loading, failed, turning, error, reload } = useFresh(address, { hold: true })

  const rows = computed(() => data.value?.rows ?? [])
  const total = computed(() => data.value?.total ?? 0)
  const from = computed(() => (total.value ? (shown.value - 1) * size.value + 1 : 0))
  const to = computed(() => Math.min(total.value, shown.value * size.value))
  /** The page on screen: past the end, the server answers the last one. */
  const shown = computed(() => data.value?.page ?? page.value)

  function setPage(next) {
    page.value = Math.max(1, Math.round(next) || 1)
  }

  function setPageSize(next) {
    // The first row on screen stays on screen.
    const first = (shown.value - 1) * size.value
    size.value = next
    page.value = Math.floor(first / next) + 1
    keepPageSize(storageKey, next)
  }

  return {
    data,
    rows,
    total,
    from,
    to,
    page: shown,
    pageSize: size,
    setPage,
    setPageSize,
    loading,
    failed,
    turning,
    error,
    reload,
  }
}
