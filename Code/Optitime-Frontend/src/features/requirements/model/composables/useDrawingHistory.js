import { computed, ref, shallowRef } from 'vue'

/**
 * The drawings one after another, each thing done giving another: what was
 * done can be taken back, and done again until something else is.
 */
export function useDrawingHistory() {
  const drawings = shallowRef([])
  const at = ref(0)
  /** What the last thing done was, when the next may be more of the same: a word being written. */
  let more = ''

  return {
    first: computed(() => drawings.value[0]),
    drawing: computed(() => drawings.value[at.value]),
    canUndo: computed(() => at.value > 0),
    canRedo: computed(() => at.value < drawings.value.length - 1),

    begin(list) {
      drawings.value = list
      at.value = list.length - 1
      more = ''
    },

    /** @param {string} [same] more of it takes the place of the last, not a step of its own */
    act(next, same = '') {
      const stays = same && same === more ? at.value : at.value + 1
      drawings.value = [...drawings.value.slice(0, stays), next]
      at.value = stays
      more = same
    },

    /** One back, or one on. */
    step(by) {
      if (!drawings.value[at.value + by]) return
      at.value += by
      more = ''
    },
  }
}
