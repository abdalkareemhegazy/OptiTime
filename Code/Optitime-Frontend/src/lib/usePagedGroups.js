import { computed, nextTick, toValue, watch } from 'vue'
import { usePagination } from '@/lib/usePagination'

/**
 * A register's rows a page at a time under their headings: the groups in
 * their order, their rows one after another, paged, and each page's rows put
 * back under the headings they belong to. A heading says what it says of all
 * its rows (`headingOf`, with `size` for how many it has), whichever page
 * shows them. Only rows are counted: a heading with none of its own (a
 * programme with no plan yet) is shown with the row before it, or on the first
 * page, and what a group lists after its rows (`tail`) where its last row is.
 *
 * @param {() => Array<{ rows: any[] }>} groups
 * @param {{
 *   storageKey: string,
 *   asked: import('vue').MaybeRefOrGetter<unknown>,
 *   openId?: () => string,
 *   keyOf?: (group: any) => string,
 *   headingOf?: (group: any) => object,
 *   tail?: string,
 * }} options `asked` changing goes back to the first page; the row `openId`
 *   names is on the page shown
 */
export function usePagedGroups(
  groups,
  {
    storageKey,
    asked,
    openId = () => '',
    keyOf = (group) => group.key,
    headingOf = (group) => group,
    tail = '',
  },
) {
  const ordered = computed(() => {
    const items = []
    const leading = []
    for (const group of groups()) {
      if (!group.rows.length) (items.at(-1)?.after ?? leading).push(group)
      group.rows.forEach((row, at) =>
        items.push({ row, group, last: at === group.rows.length - 1, after: [] }),
      )
    }
    return { items, leading }
  })
  const paging = usePagination(() => ordered.value.items, { storageKey })
  watch(() => toValue(asked), paging.reset)

  const pageGroups = computed(() => {
    const found = new Map()
    const add = (group, row, last) => {
      const key = keyOf(group)
      if (!found.has(key)) {
        const shown = { ...headingOf(group), size: group.rows.length, rows: [] }
        if (tail) shown[tail] = []
        found.set(key, shown)
      }
      if (row) found.get(key).rows.push(row)
      if (last && tail) found.get(key)[tail] = group[tail] ?? []
    }
    if (paging.page.value === 1) ordered.value.leading.forEach((group) => add(group, null, true))
    for (const { row, group, last, after } of paging.pageItems.value) {
      add(group, row, last)
      after.forEach((one) => add(one, null, true))
    }
    return [...found.values()]
  })

  /** Another page, from its top under the table's head. */
  function turn(next) {
    paging.setPage(next)
    nextTick(() =>
      document
        .querySelector('.ot-register')
        ?.scrollIntoView({ block: 'start', behavior: 'smooth' }),
    )
  }

  watch(
    () => [openId(), ordered.value],
    ([id]) => {
      const at = id ? ordered.value.items.findIndex(({ row }) => row.id === id) : -1
      if (at >= 0) paging.setPage(Math.floor(at / paging.pageSize.value) + 1)
    },
  )

  return { ...paging, pageGroups, turn }
}
