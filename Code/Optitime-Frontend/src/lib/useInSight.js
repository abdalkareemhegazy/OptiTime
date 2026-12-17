import { onBeforeUnmount, watch } from 'vue'

/**
 * Calls back each time an element comes into sight: the end of a list, for
 * more of it.
 *
 * @param {import('vue').Ref<HTMLElement | null>} el it may come and go
 * @param {() => void} callback
 */
export function useInSight(el, callback) {
  const observer = new IntersectionObserver(([entry]) => entry.isIntersecting && callback())
  watch(el, (now, before) => {
    if (before) observer.unobserve(before)
    if (now) observer.observe(now)
  })
  onBeforeUnmount(() => observer.disconnect())
}
