/**
 * Bringing a lecture's card into sight on a board that scrolls on its own,
 * moving nothing that need not move. The board scrolls only when the card is
 * out of its sight, and then brings it to the middle of what shows; the page
 * scrolls only as far as it must for the card to be on the screen.
 *
 * A browser's own scrollIntoView centres every scrolling box around the card,
 * the page with it: a jump nobody asked for when the card was already in
 * sight, after a lecture was moved or picked where it is.
 */

/**
 * @param {HTMLElement|null|undefined} scroller the board's own scrolling box
 * @param {HTMLElement|null|undefined} target the card
 * @param {{ top?: number, start?: number }} [sticky] how much of the board's
 *   top, and of the side its lines start from, its fixed heads cover
 */
export function revealInBoard(scroller, target, sticky = {}) {
  if (!scroller || !target) return
  const box = scroller.getBoundingClientRect()
  const card = target.getBoundingClientRect()
  const rtl = getComputedStyle(scroller).direction === 'rtl'
  const top = box.top + (sticky.top ?? 0)
  const left = rtl ? box.left : box.left + (sticky.start ?? 0)
  const right = rtl ? box.right - (sticky.start ?? 0) : box.right

  // Inside the board: to the middle of what shows, and only when out of it.
  let dy = 0
  let dx = 0
  if (card.top < top || card.bottom > box.bottom) {
    dy = (card.top + card.bottom) / 2 - (top + box.bottom) / 2
  }
  if (card.left < left || card.right > right) {
    dx = (card.left + card.right) / 2 - (left + right) / 2
  }
  // How far the board can really go, at its ends.
  const lowest = Math.max(0, scroller.scrollHeight - scroller.clientHeight)
  const movedY = Math.min(lowest, Math.max(0, scroller.scrollTop + dy)) - scroller.scrollTop
  if (dx || dy) scroller.scrollBy({ left: dx, top: dy, behavior: 'smooth' })

  // The page: only as far as it must, once the board has moved.
  const page = scrollingParent(scroller)
  const shown =
    page === document.scrollingElement
      ? { top: 0, bottom: window.innerHeight }
      : page.getBoundingClientRect()
  const viewTop = Math.max(0, shown.top) + MARGIN
  const viewBottom = Math.min(window.innerHeight, shown.bottom) - MARGIN
  const cardTop = card.top - movedY
  const cardBottom = card.bottom - movedY
  let pageDy = 0
  if (cardTop < viewTop) pageDy = cardTop - viewTop
  else if (cardBottom > viewBottom) pageDy = Math.min(cardBottom - viewBottom, cardTop - viewTop)
  if (pageDy) page.scrollBy({ top: pageDy, behavior: 'smooth' })
}

/** The room a card keeps from the page's edges once it is brought into sight. */
const MARGIN = 16

/** The box the page scrolls in: the nearest one above the board that scrolls. */
function scrollingParent(element) {
  for (let node = element.parentElement; node; node = node.parentElement) {
    const { overflowY } = getComputedStyle(node)
    if ((overflowY === 'auto' || overflowY === 'scroll') && node.scrollHeight > node.clientHeight) {
      return node
    }
  }
  return document.scrollingElement || document.documentElement
}
