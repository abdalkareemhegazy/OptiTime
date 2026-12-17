import { lessMotion } from '@/lib/motion/lessMotion'
import { hasMouse } from '@/lib/useMedia'

/**
 * What answers the hand on every page, from one listener each:
 *
 * - a press on a button spreads from where it was pressed, like ink on paper;
 * - a surface with `ot-lit` has a soft light that follows the pointer over it
 *   (assets/ui/motion.css draws it, from --lx and --ly).
 */
export function installUnderTheHand() {
  window.addEventListener('pointerdown', ink, { passive: true })
  if (hasMouse()) window.addEventListener('pointermove', light, { passive: true })
}

function ink(event) {
  const button = event.target.closest?.('.ot-btn, .ot-inky')
  if (!button || button.matches(':disabled, [aria-disabled="true"]') || lessMotion()) return
  const box = button.getBoundingClientRect()
  const from = `${event.clientX - box.left}px ${event.clientY - box.top}px`
  button.animate(
    {
      clipPath: [
        `circle(0 at ${from})`,
        `circle(${Math.hypot(box.width, box.height)}px at ${from})`,
      ],
      opacity: [0.24, 0],
    },
    { duration: 620, easing: 'cubic-bezier(0.22, 1, 0.36, 1)', pseudoElement: '::after' },
  )
}

let frame = 0
let at = null

function light(event) {
  at = event
  frame ||= requestAnimationFrame(() => {
    frame = 0
    const lit = at.target.closest?.('.ot-lit')
    if (!lit) return
    const box = lit.getBoundingClientRect()
    lit.style.setProperty('--lx', `${at.clientX - box.left}px`)
    lit.style.setProperty('--ly', `${at.clientY - box.top}px`)
  })
}
