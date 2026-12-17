import { computed } from 'vue'
import { useAddress } from '@/lib/useAddress'

/**
 * What a register is asked, kept in the page's address (useAddress): the
 * words searched for, the college, the state. `layout` names what says how it
 * is shown rather than which rows it shows: the order, the row that is open.
 *
 * @template {Record<string, string>} T
 * @param {T} start how it opens
 * @param {string[]} [layout]
 * @param {T} [shown] where it is kept, when that is not the page's address
 */
export function useNarrowing(start, layout = ['sort', 'open'], shown = useAddress(start)) {
  const asking = Object.keys(start).filter((key) => !layout.includes(key))

  /** Another one when the rows are, not when one of them opens. */
  const asked = computed(() => JSON.stringify({ ...shown, open: '' }))
  const narrowed = computed(() => asking.some((key) => shown[key] !== start[key]))

  function clear() {
    for (const key of asking) shown[key] = start[key]
  }

  /** Chosen again, a choice is taken back. */
  function pick(key, value) {
    shown[key] = shown[key] === value ? '' : value
  }

  /** A row's details, opened beside the register; pressed again, shut. */
  function toggle(id) {
    pick('open', id)
  }

  return { shown, asking, asked, narrowed, clear, pick, toggle }
}
