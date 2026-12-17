import { onMounted, watch } from 'vue'

/** Pixels kept beside it, for the next one to be seen to be there. */
const BESIDE = 32

/**
 * In a row that scrolls, as tabs do on a phone, the chosen one is brought into
 * sight. The page itself stays where it is.
 *
 * @param {import('vue').Ref<HTMLElement | null>} row
 * @param {string} chosen a selector, inside the row
 * @param {() => unknown} source what changes when another is chosen
 */
export function useChosenInSight(row, chosen, source) {
  const show = (behavior) => {
    const at = row.value?.querySelector(chosen)?.getBoundingClientRect()
    if (!at) return
    const { left, right } = row.value.getBoundingClientRect()
    const off = Math.min(0, at.left - left - BESIDE) || Math.max(0, at.right - right + BESIDE)
    if (off) row.value.scrollBy({ left: off, behavior })
  }
  onMounted(() => show('instant'))
  watch([row, source], ([now], [before]) => show(now === before ? 'smooth' : 'instant'), {
    flush: 'post',
  })
}
