import { onMounted, onScopeDispose, watch } from 'vue'

/**
 * A sheet that glides to the chosen one of a row: a tab, a segment. Its place
 * and its width are kept on the row as `--x` and `--w`, read from the child
 * that answers `chosen`. Its place is counted from where the row starts, as
 * its children's is, so it stays on the chosen one while the row itself grows
 * or shrinks. It takes its first place without a move: the row says
 * `data-placed` a frame later, and only then has the sheet a transition.
 *
 * @param {import('vue').Ref<HTMLElement | null>} row
 * @param {string} chosen a selector, inside the row
 * @param {() => unknown} source what changes when another is chosen
 */
export function useGlide(row, chosen, source) {
  const sizes = new ResizeObserver(place)

  function place() {
    const at = row.value?.querySelector(chosen)
    if (!at) return
    const rtl = getComputedStyle(row.value).direction === 'rtl'
    const start = rtl ? row.value.clientWidth - at.offsetWidth : 0
    row.value.style.setProperty('--x', `${at.offsetLeft - start}px`)
    row.value.style.setProperty('--w', `${at.offsetWidth}px`)
    for (const child of row.value.children) sizes.observe(child)
    requestAnimationFrame(() => row.value?.setAttribute('data-placed', ''))
  }

  onMounted(place)
  // The row may come later than its page, once what it shows has loaded.
  watch([row, source], place, { flush: 'post' })
  onScopeDispose(() => sizes.disconnect())

  return place
}
