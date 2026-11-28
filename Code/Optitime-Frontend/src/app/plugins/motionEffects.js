import { watch } from 'vue'

/**
 * Mirrors the user's motion preference onto <html data-motion>, which
 * tokens.css uses to collapse every animation duration in the app.
 */
export function setupMotionEffects({ uiStore }) {
  function apply(motion) {
    if (typeof document === 'undefined') return
    document.documentElement.dataset.motion = motion === 'reduced' ? 'reduced' : 'full'
  }

  apply(uiStore.motion)
  watch(() => uiStore.motion, apply)
}
