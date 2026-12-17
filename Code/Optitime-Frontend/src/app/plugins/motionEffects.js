import { watch } from 'vue'
import { installSmoothWheel } from '@/lib/motion/smoothWheel'
import { installUnderTheHand } from '@/lib/motion/underTheHand'

/**
 * Mirrors the user's motion preference onto <html data-motion>, which
 * tokens.css uses to collapse every animation duration in the app, and sets
 * going what moves on every page: the glide of the wheel, the ink of a press
 * and the light under the pointer.
 */
export function setupMotionEffects({ uiStore }) {
  function apply(motion) {
    document.documentElement.dataset.motion = motion === 'reduced' ? 'reduced' : 'full'
  }

  apply(uiStore.motion)
  watch(() => uiStore.motion, apply)
  installSmoothWheel()
  installUnderTheHand()
}
