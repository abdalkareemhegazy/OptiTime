const asked = window.matchMedia('(prefers-reduced-motion: reduce)')

/** Less motion: asked of the device, or in the person's own settings here. */
export const lessMotion = () =>
  asked.matches || document.documentElement.dataset.motion === 'reduced'
