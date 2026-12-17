import { onBeforeUnmount, ref, watch } from 'vue'

/** Typing is asked about once it pauses this long. */
const PAUSE_MS = 280

/**
 * What was typed, once the typing pauses; a cleared box at once, since that is
 * a decision and not typing.
 *
 * @param {() => string} typed
 * @returns {import('vue').Ref<string>}
 */
export function useSettled(typed) {
  const now = () => `${typed() ?? ''}`.trim()
  const settled = ref(now())
  let pause = 0
  watch(now, (words) => {
    window.clearTimeout(pause)
    if (!words) settled.value = ''
    else pause = window.setTimeout(() => (settled.value = words), PAUSE_MS)
  })
  onBeforeUnmount(() => window.clearTimeout(pause))
  return settled
}
