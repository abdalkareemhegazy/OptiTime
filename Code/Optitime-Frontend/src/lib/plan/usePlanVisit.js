import { nextTick, ref } from 'vue'
import { asTransition } from '@/lib/motion/asTransition'
import { pageScroller } from '@/lib/pageScroller'

/**
 * Going into a building on the drawing and out again: its front opens into
 * its floors, each flying to its own place, and closes back to where it
 * stood, the page where it was left.
 *
 * @param {{ root: any, shown: any, leaving: () => void }} on
 *   `root` is the drawing, `shown.at` the building it is in, `leaving` what is let go of on the way
 */
export function usePlanVisit({ root, shown, leaving }) {
  /** The building that flies from its front to its floors, or back, while it does. */
  const flying = ref('')
  let seenAt = 0

  async function go(id) {
    const from = shown.at
    if (id === from) return
    const page = pageScroller(root.value)
    if (id) seenAt = page.scrollTop
    leaving()
    const house = id || from
    flying.value = house
    await nextTick()
    const { rest } = await asTransition('plan', async () => {
      shown.at = id
      await nextTick()
      if (id) root.value.scrollIntoView({ block: 'start' })
      else page.scrollTop = seenAt
      // The keyboard goes on from where the eye is.
      const to = id ? '[data-back]' : `[data-front="${from}"]`
      root.value.querySelector(to)?.focus({ preventScroll: true })
    })
    await rest
    if (flying.value === house) flying.value = ''
  }

  /** The name a part of a building flies under, on its front and inside: its walls, or one of its floors. */
  function flight(place, level = null) {
    if (flying.value !== place.id) return {}
    return level === null
      ? { viewTransitionName: 'plan-house' }
      : { viewTransitionName: `plan-floor-${level}`, viewTransitionClass: 'plan-floor' }
  }

  return { go, flight }
}
