import { lessMotion } from '@/lib/motion/lessMotion'

/**
 * What has just opened under a press, brought into sight where it is not yet:
 * near the foot of a panel or of a card that scrolls, it opens below the edge.
 *
 * @param {Element | null | undefined} one
 */
export const intoSight = (one) =>
  one?.scrollIntoView?.({ block: 'nearest', behavior: lessMotion() ? 'auto' : 'smooth' })
