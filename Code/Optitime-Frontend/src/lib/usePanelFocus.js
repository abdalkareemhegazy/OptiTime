import { nextTick, watch } from 'vue'

const FOCUSABLE =
  'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'

// What to give the focus back to when each open panel closes.
const cameFrom = new WeakMap()

const panelAround = (element) =>
  element instanceof HTMLElement ? element.closest('[role="dialog"], [role="alertdialog"]') : null

/**
 * The keyboard's focus and a panel or dialog over the page: it moves in when
 * the panel opens, stays inside while it is open, and goes back where it came
 * from when it closes, even when one panel was opened from another that has
 * closed since.
 *
 *   const { focusFirst, restoreFocus, trapTab } = usePanelFocus(panelEl, () => props.open)
 *
 *   <transition @after-enter="focusFirst" @after-leave="restoreFocus">
 *     <div v-if="open" @keydown.tab="trapTab"> … <aside ref="panelEl" role="dialog" tabindex="-1">
 *
 * @param {import('vue').Ref<HTMLElement | null>} panel
 * @param {() => unknown} open whether it is open
 * @param {{ first?: string | ((panel: HTMLElement) => string | HTMLElement | null | undefined) }} [options]
 *   what takes the focus: a selector, or a function giving one or an element it has scrolled to itself; the panel when
 *   nothing is said
 */
export function usePanelFocus(panel, open, { first = '' } = {}) {
  let before = []

  watch(
    () => Boolean(open()),
    (isOpen) => {
      if (!isOpen) return
      const now = document.activeElement
      // What it was opened from may be gone by then, as a thing deleted is: what it stood in is there.
      before = [
        now,
        now?.parentElement?.closest('[tabindex="-1"]'),
        ...(cameFrom.get(panelAround(now)) ?? []),
      ]
    },
    { immediate: true, flush: 'sync' },
  )

  async function focusFirst() {
    await nextTick()
    if (!panel.value) return
    cameFrom.set(panelAround(panel.value) ?? panel.value, before)
    // A field in it taken while it came in keeps the focus.
    if (panel.value.contains(document.activeElement)) return
    const wanted = typeof first === 'function' ? first(panel.value) : first
    if (wanted instanceof HTMLElement) wanted.focus({ preventScroll: true })
    else ((wanted && panel.value.querySelector(wanted)) || panel.value).focus()
  }

  function restoreFocus() {
    // A panel opened from this one as it closed keeps the focus it took.
    if (!panelAround(document.activeElement)) {
      before.some((element, index) => {
        if (!element?.isConnected) return false
        element.focus({ preventScroll: index > 0 })
        return document.activeElement === element
      })
    }
    before = []
  }

  function trapTab(event) {
    const inside = [...(panel.value?.querySelectorAll(FOCUSABLE) ?? [])].filter(
      (element) => element.getClientRects().length,
    )
    if (!inside.length) return
    const [from, to] = event.shiftKey ? [inside[0], inside.at(-1)] : [inside.at(-1), inside[0]]
    const now = document.activeElement
    if (now !== from && !(event.shiftKey && now === panel.value)) return
    event.preventDefault()
    to.focus()
  }

  return { focusFirst, restoreFocus, trapTab }
}
