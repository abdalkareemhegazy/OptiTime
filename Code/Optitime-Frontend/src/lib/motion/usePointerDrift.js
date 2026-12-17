import { onBeforeUnmount, onMounted } from 'vue'
import { lessMotion } from '@/lib/motion/lessMotion'

/** The share of the way left that is gone each frame: the parts arrive slowly, like paper. */
const EASE = 0.06
const CLOSE_ENOUGH = 0.002

/**
 * Parts that lean a little after the pointer, each as far as it says
 * (`data-drift="14"`, in pixels; a minus leans the other way), so what is near
 * and what is far come apart. Only where there is a pointer.
 *
 * @param {import('vue').Ref<HTMLElement|null>} root the element whose parts they are
 */
export function usePointerDrift(root) {
  const asked = { x: 0, y: 0 }
  const at = { x: 0, y: 0 }
  let frame = 0

  function step() {
    at.x += (asked.x - at.x) * EASE
    at.y += (asked.y - at.y) * EASE
    const there = Math.abs(asked.x - at.x) + Math.abs(asked.y - at.y) < CLOSE_ENOUGH
    if (there) Object.assign(at, asked)
    for (const part of root.value?.querySelectorAll('[data-drift]') ?? []) {
      const far = Number(part.dataset.drift)
      part.style.translate = `${(at.x * far).toFixed(2)}px ${(at.y * far).toFixed(2)}px`
    }
    frame = there ? 0 : requestAnimationFrame(step)
  }

  function follow(event) {
    if (event.pointerType === 'touch' || lessMotion()) return
    asked.x = (event.clientX / window.innerWidth) * 2 - 1
    asked.y = (event.clientY / window.innerHeight) * 2 - 1
    frame ||= requestAnimationFrame(step)
  }

  onMounted(() => window.addEventListener('pointermove', follow, { passive: true }))
  onBeforeUnmount(() => {
    window.removeEventListener('pointermove', follow)
    cancelAnimationFrame(frame)
  })
}
