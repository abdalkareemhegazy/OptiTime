import { lessMotion } from '@/lib/motion/lessMotion'

/** How long the page takes to cover most of what is left of the way. */
const GLIDE_MS = 105
/** A line and a page of text, where the browser counts in those. */
const LINE_PX = 40
const NOTCH = 120

/**
 * A mouse wheel turns in notches, and the page would go in steps: here it
 * glides through them and settles, wherever it can scroll (the page, a panel,
 * a table, a list). What is smooth already is left to the browser: fingers, a
 * touchpad, the keyboard, the scroll bar, and Ctrl with the wheel, which zooms.
 */
export function installSmoothWheel() {
  let scroller = null
  let target = 0
  let at = 0
  let seen = 0
  let frame = 0
  let before = 0

  function stop() {
    cancelAnimationFrame(frame)
    frame = 0
    scroller = null
  }

  function step(now) {
    // Somebody else moved it meanwhile (a link, the scroll bar): theirs wins.
    if (Math.abs(scroller.scrollTop - seen) > 2) return stop()
    at += (target - at) * (1 - Math.exp(-Math.min(now - before, 50) / GLIDE_MS))
    before = now
    const there = Math.abs(target - at) < 0.5
    scroller.scrollTo({ top: there ? target : at, behavior: 'instant' })
    seen = scroller.scrollTop
    if (there) return stop()
    frame = requestAnimationFrame(step)
  }

  window.addEventListener(
    'wheel',
    (event) => {
      if (!ofAMouse(event) || event.defaultPrevented || lessMotion()) return
      const way = Math.sign(event.deltaY)
      const found = scroller?.contains(event.target) ? scroller : scrollerOf(event.target, way)
      if (!found) return
      event.preventDefault()
      if (found !== scroller) {
        stop()
        scroller = found
        at = target = seen = found.scrollTop
      }
      const most = found.scrollHeight - found.clientHeight
      target = Math.min(most, Math.max(0, target + pixelsOf(event, found)))
      if (frame) return
      before = performance.now()
      frame = requestAnimationFrame(step)
    },
    { passive: false },
  )
}

/** One notch or more of a wheel, up or down, and nothing held with it. */
function ofAMouse(event) {
  if (event.ctrlKey || event.metaKey || event.shiftKey || !event.deltaY || event.deltaX)
    return false
  return event.deltaMode > 0 || (event.wheelDeltaY && event.wheelDeltaY % NOTCH === 0)
}

function pixelsOf(event, scroller) {
  if (event.deltaMode === 1) return event.deltaY * LINE_PX
  return event.deltaMode === 2 ? event.deltaY * scroller.clientHeight : event.deltaY
}

/** The nearest part that can still go that way; one that keeps its scrolling to itself ends the search. */
function scrollerOf(element, way) {
  for (let part = element; part instanceof Element; part = part.parentElement) {
    if (part.scrollHeight <= part.clientHeight) continue
    const { overflowY, overscrollBehaviorY } = getComputedStyle(part)
    if (overflowY !== 'auto' && overflowY !== 'scroll') continue
    const left = way > 0 ? part.scrollHeight - part.clientHeight - part.scrollTop : part.scrollTop
    if (left > 1) return part
    if (overscrollBehaviorY !== 'auto') return null
  }
  const page = document.scrollingElement
  return page && page.scrollHeight > page.clientHeight ? page : null
}
