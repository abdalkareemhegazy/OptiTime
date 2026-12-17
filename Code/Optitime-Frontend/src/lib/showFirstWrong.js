import { nextTick } from 'vue'
import { lessMotion } from '@/lib/motion/lessMotion'

const WRONG = '[aria-invalid="true"], .ot-field__error, [role="alert"]'

/**
 * A form pressed with something wrong in it: the first wrong thing is brought
 * into sight, and when it is a field it takes the focus to be put right. A
 * form that was saved and closed, or has nothing wrong, is left as it is.
 *
 *   async function save() {
 *     await props.kinds.save()
 *     showFirstWrong(nest.value)
 *   }
 *
 * @param {HTMLElement | null} root the form
 */
export async function showFirstWrong(root) {
  await nextTick()
  const wrong = root?.querySelector(WRONG)
  if (!wrong) return
  wrong.scrollIntoView({ block: 'center', behavior: lessMotion() ? 'auto' : 'smooth' })
  if (wrong.matches('input, select, textarea')) wrong.focus({ preventScroll: true })
}
