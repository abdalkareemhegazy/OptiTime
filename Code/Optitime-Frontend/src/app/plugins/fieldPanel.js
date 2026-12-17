/**
 * What the select menus and the date pickers share: the panel a field opens,
 * which hangs under it on a computer and rises from the bottom of a phone.
 */

/** Room kept between a panel and the edges of the window, and between it and its field. */
export const EDGE = 8
export const GAP = 6

/** Where the panel rises from the bottom instead: a phone, upright or on its side. */
const SHEET_MEDIA = '(max-width: 640px), (pointer: coarse) and (max-height: 500px)'
/** How far a finger may slide before a tap on a field counts as a scroll. */
const TAP_SLOP = 10

export const risesFromBottom = () => matchMedia(SHEET_MEDIA).matches

export function element(tag, className, attributes = {}) {
  const node = document.createElement(tag)
  if (className) node.className = className
  for (const [name, value] of Object.entries(attributes)) node.setAttribute(name, value)
  return node
}

export const icon = (name) => element('i', `bi bi-${name}`, { 'aria-hidden': 'true' })

/** The field's name, for its panel's own label. */
export function fieldName(field) {
  const own = field.getAttribute('aria-label')
  if (own) return own
  const label = field.labels?.[0]
  if (!label) return field.title || ''
  const copy = label.cloneNode(true)
  copy.querySelectorAll('input, select, textarea').forEach((node) => node.remove())
  return copy.textContent.replace(/\s+/g, ' ').trim()
}

/**
 * A tap on a field opens its panel instead of the phone's own picker: the
 * finger lifting is cancelled, so the browser neither clicks nor focuses the
 * field (which is what opens it). A finger that slides is a scroll, and is
 * left alone.
 *
 * @param {(target: EventTarget | null) => HTMLElement | null} fieldFor the field a finger lands on, if it can open
 * @param {(field: HTMLElement) => void} tapped
 */
export function onFieldTap(fieldFor, tapped) {
  let touch = null
  const listen = (type, listener, passive = true) =>
    window.addEventListener(type, listener, { capture: true, passive })

  listen('touchstart', (event) => {
    const field = event.touches.length === 1 ? fieldFor(event.target) : null
    const point = event.touches[0]
    touch = field && { field, x: point.clientX, y: point.clientY }
  })
  listen('touchmove', (event) => {
    const point = event.touches[0]
    if (
      touch &&
      (!point || Math.hypot(point.clientX - touch.x, point.clientY - touch.y) > TAP_SLOP)
    )
      touch = null
  })
  listen('touchcancel', () => (touch = null))
  listen(
    'touchend',
    (event) => {
      const field = touch?.field
      touch = null
      if (!field || !event.cancelable || !field.isConnected || !fieldFor(field)) return
      event.preventDefault()
      tapped(field)
    },
    false,
  )
}

/** The field being typed in lets go, so its keyboard does not cover the panel of another. */
export function stopTyping(except) {
  const typing = document.activeElement
  if (typing instanceof HTMLElement && typing !== document.body && typing !== except) typing.blur()
}

/**
 * The top of the phone's panel: a handle, the field's name and a close
 * button. Pulling the top down lets the panel go, or puts it back when the
 * pull was short.
 */
export function sheetHead({ id, title, closeLabel, panel, shade, close }) {
  const head = element('div', 'ot-menu__head')
  const name = element('strong', 'ot-menu__title', { id: `${id}-title` })
  name.textContent = title
  const shut = element('button', 'ot-menu__close', { type: 'button', 'aria-label': closeLabel })
  shut.append(icon('x-lg'))
  shut.addEventListener('click', close)
  const bar = element('div', 'ot-menu__bar')
  bar.append(name, shut)
  head.append(element('span', 'ot-menu__grip', { 'aria-hidden': 'true' }), bar)

  head.addEventListener('pointerdown', (event) => {
    if (event.button !== 0 || event.target.closest('.ot-menu__close')) return
    const startY = event.clientY
    const startAt = event.timeStamp
    let pulled = 0
    try {
      head.setPointerCapture(event.pointerId)
    } catch {
      // The pointer is gone already.
    }
    panel.classList.add('is-dragging')
    const follow = (move) => {
      pulled = Math.max(0, move.clientY - startY)
      panel.style.transform = pulled ? `translateY(${pulled}px)` : ''
      shade.style.opacity = String(Math.max(0.2, 1 - pulled / Math.max(panel.offsetHeight, 1)))
    }
    const release = (up) => {
      head.removeEventListener('pointermove', follow)
      head.removeEventListener('pointerup', release)
      head.removeEventListener('pointercancel', release)
      panel.classList.remove('is-dragging')
      const speed = pulled / Math.max(1, up.timeStamp - startAt)
      const far = pulled > Math.min(120, panel.offsetHeight * 0.3)
      if (up.type === 'pointerup' && (far || (speed > 0.6 && pulled > 24))) {
        close()
        return
      }
      panel.style.transform = ''
      shade.style.opacity = ''
    }
    head.addEventListener('pointermove', follow)
    head.addEventListener('pointerup', release)
    head.addEventListener('pointercancel', release)
  })
  return head
}

/**
 * The phone's panel sits on the bottom of what shows of the screen: above the
 * keyboard while one is up, and never taller than the screen leaves room for.
 *
 * @param {number} least how low it may be
 * @param {number} share of the screen it may take
 */
export function placeSheet(panel, least, share) {
  const view = window.visualViewport
  const height = view ? view.height : innerHeight
  const lift = view ? Math.max(0, Math.round(innerHeight - view.height - view.offsetTop)) : 0
  panel.style.bottom = `${lift}px`
  panel.style.maxHeight = `${Math.max(least, Math.round(lift > 0 ? height - 12 : height * share))}px`
}

/** What a field is drawn in: itself when it has a border, else the framed box around it. */
export function anchorOf(field) {
  const framed = (node) => {
    const style = getComputedStyle(node)
    return parseFloat(style.borderTopWidth) > 0 && style.borderTopStyle !== 'none'
  }
  if (framed(field)) return field
  const height = field.getBoundingClientRect().height
  let node = field.parentElement
  for (let step = 0; node && step < 3; step += 1, node = node.parentElement) {
    if (framed(node) && node.getBoundingClientRect().height <= height + 28) return node
  }
  return field
}
