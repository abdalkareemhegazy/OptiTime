import { watch } from 'vue'

/**
 * The map closes in on a path from wherever it was pressed: its top is
 * brought back into sight.
 *
 * @param {import('vue').Ref<HTMLElement|null>} desk
 * @param {() => any} chosen
 * @param {() => boolean} onMap
 */
export function useDeskInSight(desk, chosen, onMap) {
  watch(chosen, (course) => {
    if (!course || !onMap() || !desk.value) return
    if (desk.value.getBoundingClientRect().top < 0) {
      desk.value.scrollIntoView({ block: 'start', behavior: 'smooth' })
    }
  })
}
