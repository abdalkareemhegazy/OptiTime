import { lessMotion } from '@/lib/motion/lessMotion'

/**
 * Runs `update`, which changes what is on the page, as a view transition: what
 * has a `view-transition-name` before and after flies from the one place to
 * the other, and the rest fades. The styles tell which change it is by
 * html[data-transition]. Resolves once the change is made; without the API,
 * or with less motion asked for, it is simply made.
 *
 * @param {string} kind
 * @param {() => Promise<unknown>} update
 * @returns {Promise<{ rest: Promise<void> }>} `rest` resolves once nothing moves any more
 */
export async function asTransition(kind, update) {
  if (typeof document.startViewTransition !== 'function' || lessMotion()) {
    await update()
    return { rest: Promise.resolve() }
  }
  const { dataset } = document.documentElement
  dataset.transition = kind
  const transition = document.startViewTransition(update)
  // One the browser drops (a hidden tab) is no fault: the change is made all the same.
  transition.ready.catch(() => {})
  const rest = transition.finished
    .catch(() => {})
    .then(() => {
      if (dataset.transition === kind) delete dataset.transition
    })
  await transition.updateCallbackDone
  return { rest }
}
