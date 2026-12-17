/**
 * `v-no-autofill`: a box the browser does not fill by itself with the account
 * that just signed in. It is read-only until a person reaches for it, and a
 * browser leaves such a box alone.
 */
export const noAutofill = {
  mounted(input) {
    const open = () => (input.readOnly = false)
    const close = () => (input.readOnly = true)
    close()
    input.addEventListener('pointerdown', open)
    input.addEventListener('focus', open)
    input.addEventListener('blur', close)
  },
}
