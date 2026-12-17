import { onScopeDispose } from 'vue'

/** Pixels the hand may tremble by before a press is a drag. */
const STILL = 5
/** Near an edge of what scrolls, it goes on under the hand: from how far, and how fast at most. */
const EDGE = { near: 56, fast: 14 }

/** Letting go at the end of a drag is no press on what both its ends lie on. */
export function swallowClick() {
  const swallow = (event) => event.stopPropagation()
  window.addEventListener('click', swallow, { capture: true, once: true })
  setTimeout(() => window.removeEventListener('click', swallow, { capture: true }))
}

/** How far to scroll for a hand at `here`, between an edge and the other. */
function push(low, here, high) {
  const into = Math.max(0, EDGE.near - (here - low)) - Math.max(0, EDGE.near - (high - here))
  return (-into / EDGE.near) * EDGE.fast
}

/**
 * A press held down until it is let go: once it has moved past a tremble it is
 * a drag, followed wherever it goes, what scrolls going on under it at an edge.
 *
 * @param {() => HTMLElement} scroller what scrolls under the hand
 * @returns {{ hold: Function, letGo: () => boolean }} `letGo` drops what is held, and tells whether anything was
 */
export function useHold(scroller) {
  let drop = null

  function letGo() {
    const held = Boolean(drop)
    drop?.()
    drop = null
    return held
  }

  /**
   * @param {PointerEvent} event the press
   * @param {{
   *   start?: (press: PointerEvent) => void,
   *   follow: (now: PointerEvent) => void,
   *   end: (how: { dragged: boolean, kept: boolean }) => void,
   * }} on `kept` is false when the system took the hand away
   */
  function hold(event, { start, follow, end }) {
    letGo()
    let last = event
    let dragged = false
    let frame = 0

    /** At an edge the page goes on under the hand. */
    function scroll() {
      const at = scroller().getBoundingClientRect()
      scroller().scrollBy(
        push(at.left, last.clientX, at.right),
        push(at.top, last.clientY, at.bottom),
      )
      follow(last)
      frame = requestAnimationFrame(scroll)
    }
    function move(now) {
      if (now.pointerId !== event.pointerId) return
      const far = Math.hypot(now.clientX - event.clientX, now.clientY - event.clientY)
      if (!dragged && far < STILL) return
      last = now
      if (!dragged) {
        dragged = true
        start?.(event)
        frame = requestAnimationFrame(scroll)
      }
      follow(now)
    }
    function up(now) {
      if (now.pointerId !== event.pointerId) return
      letGo()
      if (dragged) swallowClick()
      end({ dragged, kept: now.type === 'pointerup' })
    }

    const heard = { pointermove: move, pointerup: up, pointercancel: up }
    for (const [name, hear] of Object.entries(heard)) window.addEventListener(name, hear)
    drop = () => {
      cancelAnimationFrame(frame)
      for (const [name, hear] of Object.entries(heard)) window.removeEventListener(name, hear)
    }
  }

  onScopeDispose(letGo)
  return { hold, letGo }
}
