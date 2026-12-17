import { onBeforeUnmount, onMounted, ref } from 'vue'

/** How wide an element is, and from then on as it changes. */
export function useWidth(element) {
  const width = ref(0)
  const watching = new ResizeObserver(([entry]) => {
    width.value = entry.contentRect.width
  })
  onMounted(() => {
    if (!element.value) return
    width.value = element.value.clientWidth
    watching.observe(element.value)
  })
  onBeforeUnmount(() => watching.disconnect())
  return width
}
