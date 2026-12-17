import { shallowRef, watch } from 'vue'

/**
 * What a side panel was opened on, kept while it slides away: the source goes
 * back to nothing at once, and the panel would lose its words before it left.
 *
 * @template T
 * @param {() => T | null} source
 * @param {() => void} [onOpen] as it opens anew, before it shows
 */
export function useKept(source, onOpen) {
  const kept = shallowRef(source())
  watch(source, (now, before) => {
    if (now && !before) onOpen?.()
    if (now) kept.value = now
  })
  return kept
}
