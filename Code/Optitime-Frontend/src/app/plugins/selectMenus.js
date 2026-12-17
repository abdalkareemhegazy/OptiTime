/**
 * The system's dropdown menu.
 *
 * Every <select> in the app stays the browser's own control: the page binds
 * to it and a form reads it. Its list opens in the system's design instead of
 * the browser's plain box or the phone's own picker, the same on every page:
 * headings for groups with their items under them, the chosen one marked, and
 * a search box once a list is long. On a computer the list hangs under its
 * field; on a phone it rises from the bottom of the screen as a panel with
 * the field's name, rows big enough for a thumb, and a handle to pull it
 * down. Nothing is set up per page; this listens once for the whole document.
 *
 * Choosing an item selects that <option> and sends the select's `input` and
 * `change` events, exactly as the browser would, so `v-model` and `@change`
 * see an ordinary choice. A select inside `[data-native-select]` keeps the
 * browser's list.
 */
import '@/assets/select-menu.css'
import {
  anchorOf,
  EDGE,
  element,
  fieldName,
  GAP,
  icon,
  onFieldTap,
  placeSheet,
  risesFromBottom,
  sheetHead,
  stopTyping,
} from '@/app/plugins/fieldPanel'
import { folded } from '@/lib/names'

/** A list longer than this gets a search box. */
const SEARCH_FROM = 10
/** The tallest the list may grow. */
const LIST_MAX = 360
let translate = (key) => key
let lastPointer = 'mouse'
let menu = null
let sequence = 0
/** The click that follows a press which opened or closed a menu is not a second press. */
let swallowClick = null
/** Installs the menu once for the whole app. */
export function setupSelectMenus({ i18n } = {}) {
  if (typeof window === 'undefined' || window.__otSelectMenus) return
  window.__otSelectMenus = true
  if (i18n?.global?.t) translate = (key, values) => i18n.global.t(key, values)

  window.addEventListener(
    'pointerdown',
    (event) => (lastPointer = event.pointerType || 'mouse'),
    true,
  )
  onFieldTap(
    (target) => {
      const select = menu?.layer.contains(target) ? null : selectFor(target)
      return usable(select) ? select : null
    },
    (select) => {
      if (menu?.select === select) {
        close()
        return
      }
      stopTyping(select)
      open(select, { touch: true })
    },
  )
  window.addEventListener('mousedown', onMouseDown, true)
  window.addEventListener('click', onClick, true)
  window.addEventListener('keydown', onKeyDown, true)
  window.addEventListener('resize', schedulePlace, { passive: true })
  window.addEventListener('blur', () => close())
  document.addEventListener('scroll', onScroll, { capture: true, passive: true })
}

/** Opens a select's menu from code (a second click on the tab that shows it, say). */
export function openSelectMenu(select) {
  if (!usable(select)) return false
  open(select, { touch: lastPointer === 'touch' })
  return true
}

/* ---- Which selects, and when -------------------------------------------------------------- */

function usable(select) {
  return (
    select instanceof HTMLSelectElement &&
    !select.multiple &&
    (select.size || 0) <= 1 &&
    !select.disabled &&
    !select.closest('[data-native-select]')
  )
}

/** The select a press lands on: the select itself, or a label wrapping one. */
function selectFor(target) {
  if (!(target instanceof Element)) return null
  const direct = target.closest('select')
  if (direct) return direct
  if (target.closest('input, textarea, button, a, [contenteditable="true"]')) return null
  const control = target.closest('label')?.control
  return control instanceof HTMLSelectElement ? control : null
}

function onMouseDown(event) {
  swallowClick = null
  if (event.button !== 0) return
  if (menu?.layer.contains(event.target)) return
  const select = selectFor(event.target)
  if (!select || !usable(select)) {
    if (menu) close()
    return
  }
  event.preventDefault()
  swallowClick = select
  // A tap the touch listeners let through arrives here as a press too.
  const touched = lastPointer === 'touch'
  if (!touched) quietFocus(select)
  if (menu?.select === select) {
    close({ focus: true })
    return
  }
  open(select, { touch: touched })
}

/**
 * After a press the select holds the focus as it would from the mouse,
 * without the outline the keyboard brings; the outline comes back as soon as
 * the keyboard is used on it, and the mark goes when the focus leaves for
 * anything but its menu.
 */
function quietFocus(select) {
  if ('otQuiet' in select.dataset) return
  select.dataset.otQuiet = ''
  const leave = (event) => {
    if (menu?.panel.contains(event.relatedTarget)) return
    delete select.dataset.otQuiet
    select.removeEventListener('blur', leave)
  }
  select.addEventListener('blur', leave)
}

function onClick(event) {
  if (!swallowClick) return
  const target = event.target instanceof Element ? event.target : null
  const select = swallowClick
  swallowClick = null
  if (target && (target === select || target.closest('label')?.control === select)) {
    // A label's click would move the focus back to its select.
    event.preventDefault()
  }
}

function onKeyDown(event) {
  if (event.isComposing) return
  if (menu) {
    if (menu.panel.contains(event.target) || event.target === menu.select) keyWhileOpen(event)
    return
  }
  const select = event.target
  if (select instanceof HTMLSelectElement) delete select.dataset.otQuiet
  if (!usable(select) || event.ctrlKey || event.metaKey) return
  if (!['ArrowDown', 'ArrowUp', 'Enter', ' ', 'F4'].includes(event.key)) return
  event.preventDefault()
  open(select)
}

function onScroll(event) {
  if (menu && !menu.panel.contains(event.target)) schedulePlace()
}

function schedulePlace() {
  if (!menu || menu.frame) return
  menu.frame = requestAnimationFrame(() => {
    if (!menu) return
    menu.frame = 0
    place()
  })
}

/* ---- Reading the select ------------------------------------------------------------------- */

/** The select's options as groups: a heading (or none) and what is under it. */
function readOptions(select) {
  const groups = []
  for (const child of select.children) {
    if (child instanceof HTMLOptGroupElement) {
      const options = [...child.children].filter(shown)
      if (options.length) groups.push({ heading: child.label, options })
    } else if (child instanceof HTMLOptionElement && shown(child)) {
      // Loose options next to each other share one group without a heading.
      const last = groups.at(-1)
      if (last && !last.heading) last.options.push(child)
      else groups.push({ heading: '', options: [child] })
    }
  }
  return groups
}

/** A prompt such as "Choose…" that cannot be chosen is not worth a row. */
function shown(option) {
  return !option.hidden && !(option.disabled && option.value === '')
}

/* ---- Opening and drawing ------------------------------------------------------------------ */

/**
 * Opens the menu of a select: under it on a computer, rising from the bottom
 * on a phone. `touch` says a finger opened it: the phone's keyboard is not
 * called up by itself, and the select is not focused afterwards (on a phone
 * that would open its own picker).
 */
function open(select, { touch: touched = false } = {}) {
  close({ quick: true })
  const groups = readOptions(select)
  const count = groups.reduce((sum, group) => sum + group.options.length, 0)
  if (!count) return

  const id = `ot-menu-${(sequence += 1)}`
  const sheet = risesFromBottom()
  const direction = getComputedStyle(select).direction
  const panel = element('div', sheet ? 'ot-menu is-sheet' : 'ot-menu')
  panel.dir = direction
  panel.tabIndex = -1
  let layer = panel
  if (sheet) {
    // The panel and the shade behind it go up together.
    layer = element('div', 'ot-sheet')
    layer.dir = direction
    const shade = element('div', 'ot-sheet__shade', { 'aria-hidden': 'true' })
    shade.addEventListener('mousedown', (event) => event.preventDefault())
    shade.addEventListener('click', () => close({ focus: true }))
    shade.addEventListener('wheel', (event) => event.preventDefault(), { passive: false })
    panel.setAttribute('role', 'dialog')
    panel.setAttribute('aria-modal', 'true')
    panel.setAttribute('aria-labelledby', `${id}-title`)
    panel.append(
      sheetHead({
        id,
        title: fieldName(select) || translate('common.select.choose'),
        closeLabel: translate('common.select.close'),
        panel,
        shade,
        close: () => close({ focus: true }),
      }),
    )
    layer.append(shade, panel)
  }
  const layered = 'popover' in layer
  if (layered) layer.popover = 'manual'
  else layer.classList.add('is-layer')

  let search = null
  if (count > SEARCH_FROM) {
    const box = element('div', 'ot-menu__search')
    const label = translate('common.select.search')
    search = element('input', 'ot-menu__input', {
      type: 'search',
      placeholder: label,
      'aria-label': label,
      role: 'combobox',
      'aria-expanded': 'true',
      'aria-controls': `${id}-list`,
      'aria-autocomplete': 'list',
      autocomplete: 'off',
      spellcheck: 'false',
    })
    search.addEventListener('input', () => filter(search.value))
    box.append(icon('search'), search)
    panel.append(box)
  }

  const list = element('div', 'ot-menu__list', {
    id: `${id}-list`,
    role: 'listbox',
    tabindex: '-1',
  })
  const name = fieldName(select)
  if (name) list.setAttribute('aria-label', name)
  const empty = element('p', 'ot-menu__empty')
  empty.hidden = true
  panel.append(list, empty)

  panel.addEventListener('mousedown', (event) => {
    // The focus stays where it is; only the search box takes a click itself.
    if (event.target !== search) event.preventDefault()
  })
  list.addEventListener('mousemove', (event) => {
    const row = event.target.closest?.('.ot-menu__option')
    if (!row || row.classList.contains('is-disabled')) return
    const position = menu.visible.indexOf(Number(row.dataset.index))
    if (position !== menu.active) activate(position, false)
  })
  list.addEventListener('click', (event) => {
    const row = event.target.closest?.('.ot-menu__option')
    if (row) choose(Number(row.dataset.index))
  })

  menu = {
    select,
    layer,
    panel,
    list,
    search,
    empty,
    groups,
    sheet,
    touched,
    items: [],
    visible: [],
    active: -1,
    id,
    frame: 0,
    typed: '',
    typedAt: 0,
    // The field the menu belongs to, marked as open while it is.
    anchor: anchorOf(select),
  }
  menu.anchor.classList.add('ot-menu-owner')
  draw()

  // Inside an open native dialog, so the dialog does not leave it inert.
  ;(select.closest('dialog[open]') || document.body).append(layer)
  if (layered) {
    try {
      layer.showPopover()
    } catch {
      layer.classList.add('is-layer')
    }
  }

  // A phone's keyboard shrinks the part of the screen that shows: the panel keeps above it.
  const view = sheet ? window.visualViewport : null
  if (view) {
    view.addEventListener('resize', schedulePlace)
    view.addEventListener('scroll', schedulePlace)
    menu.unwatch = () => {
      view.removeEventListener('resize', schedulePlace)
      view.removeEventListener('scroll', schedulePlace)
    }
  }

  place()
  const selected = menu.visible.findIndex((index) => menu.items[index].option.selected)
  activate(selected >= 0 ? selected : firstEnabled(1), true, 'center')

  select.setAttribute('aria-expanded', 'true')
  if (touched) panel.focus({ preventScroll: true })
  else if (search) search.focus({ preventScroll: true })
  else if (sheet) panel.focus({ preventScroll: true })
  else select.focus({ preventScroll: true })

  // The page may drop or disable the select, or change its options, while it is open.
  menu.observer = new MutationObserver(() => {
    if (menu && (!menu.select.isConnected || menu.select.disabled)) close()
  })
  menu.observer.observe(document.body, {
    childList: true,
    subtree: true,
    attributes: true,
    attributeFilter: ['disabled'],
  })
  menu.options = new MutationObserver(() => {
    if (!menu) return
    menu.groups = readOptions(menu.select)
    if (!menu.groups.length) return close()
    draw()
    filter(menu.search?.value ?? '')
  })
  menu.options.observe(select, {
    childList: true,
    subtree: true,
    characterData: true,
    attributes: true,
    attributeFilter: ['label', 'disabled', 'hidden'],
  })
}

function draw() {
  const { list, groups, id } = menu
  list.replaceChildren()
  menu.items = []
  groups.forEach((group, groupIndex) => {
    let parent = list
    group.box = null
    if (group.heading) {
      const box = element('div', 'ot-menu__group', {
        role: 'group',
        'aria-labelledby': `${id}-g${groupIndex}`,
      })
      const heading = element('div', 'ot-menu__heading', { id: `${id}-g${groupIndex}` })
      const title = element('span')
      title.textContent = group.heading
      const tally = element('small')
      tally.textContent = String(group.options.length)
      heading.append(title, tally)
      box.append(heading)
      list.append(box)
      parent = box
      group.box = box
      group.tally = tally
    }
    for (const option of group.options) {
      const index = menu.items.length
      const row = element('div', 'ot-menu__option', {
        id: `${id}-o${index}`,
        role: 'option',
        'aria-selected': option.selected ? 'true' : 'false',
        'data-index': String(index),
      })
      if (group.heading) row.classList.add('is-nested')
      if (option.selected) row.classList.add('is-selected')
      if (option.disabled) {
        row.classList.add('is-disabled')
        row.setAttribute('aria-disabled', 'true')
      }
      const label = element('span', 'ot-menu__label')
      label.textContent = option.text.trim()
      row.append(label)
      if (option.selected) {
        row.append(element('i', 'bi bi-check2 ot-menu__check', { 'aria-hidden': 'true' }))
      }
      parent.append(row)
      menu.items.push({ option, row, group, text: folded(`${option.text} ${group.heading}`) })
    }
  })
  menu.visible = menu.items.map((_, index) => index)
}

/** Keeps what matches every word typed; a heading's name counts for the items under it. */
function filter(query) {
  const words = folded(query).split(' ').filter(Boolean)
  menu.visible = []
  for (const group of menu.groups) group.matches = 0
  menu.items.forEach((item, index) => {
    const hit = words.every((word) => item.text.includes(word))
    item.row.hidden = !hit
    item.row.classList.remove('is-active')
    if (hit) {
      menu.visible.push(index)
      item.group.matches += 1
    }
  })
  for (const group of menu.groups) {
    if (!group.box) continue
    group.box.hidden = !group.matches
    group.tally.textContent = String(group.matches)
  }
  const none = !menu.visible.length
  menu.empty.hidden = !none
  menu.empty.textContent = none ? translate('common.select.empty', { query: query.trim() }) : ''
  menu.active = -1
  menu.list.scrollTop = 0
  activate(firstEnabled(1), false)
  place()
}

/** Where the menu goes: under its field, or above it when there is more room there. */
function place() {
  if (!menu) return
  if (menu.sheet) {
    placeSheet(menu.panel, 200, 0.86)
    return
  }
  const { panel, list } = menu
  const anchor = menu.anchor.getBoundingClientRect()
  if (anchor.bottom < 0 || anchor.top > innerHeight || (!anchor.width && !anchor.height)) {
    close()
    return
  }
  const width = Math.min(Math.max(anchor.width, 248), 460, innerWidth - EDGE * 2)
  const rtl = panel.dir === 'rtl'
  let left = rtl ? anchor.right - width : anchor.left
  left = Math.min(Math.max(left, EDGE), innerWidth - width - EDGE)

  const searchHeight = menu.search ? menu.search.parentElement.offsetHeight + 6 : 0
  const below = innerHeight - anchor.bottom - GAP - EDGE
  const above = anchor.top - GAP - EDGE
  const natural = Math.min(list.scrollHeight, LIST_MAX) + searchHeight + 12
  const up = below < Math.min(natural, 260) && above > below
  const room = up ? above : below
  list.style.maxHeight = `${Math.max(96, Math.min(LIST_MAX, room - searchHeight - 12))}px`

  panel.classList.toggle('is-up', up)
  panel.style.width = `${width}px`
  panel.style.left = `${left}px`
  panel.style.top = up ? '' : `${anchor.bottom + GAP}px`
  panel.style.bottom = up ? `${innerHeight - anchor.top + GAP}px` : ''
}

/* ---- Moving and choosing ------------------------------------------------------------------ */

/** The next item that can be chosen, from `from` towards `direction`; -1 when none. */
function firstEnabled(direction, from = direction > 0 ? -1 : menu.visible.length) {
  for (let i = from + direction; i >= 0 && i < menu.visible.length; i += direction) {
    if (!menu.items[menu.visible[i]].option.disabled) return i
  }
  return -1
}

function activate(position, scroll = true, block = 'nearest') {
  if (!menu) return
  menu.items[menu.visible[menu.active]]?.row.classList.remove('is-active')
  menu.active = position
  const item = menu.items[menu.visible[position]]
  const owner = menu.search || menu.select
  if (!item) {
    owner.removeAttribute('aria-activedescendant')
    return
  }
  item.row.classList.add('is-active')
  owner.setAttribute('aria-activedescendant', item.row.id)
  if (scroll) reveal(item.row, block)
}

/** Scrolls the list (never the page) so a row shows, clear of its group's sticky heading. */
function reveal(row, block) {
  const { list } = menu
  const top = row.offsetTop
  const bottom = top + row.offsetHeight
  if (block === 'center') {
    list.scrollTop = top - (list.clientHeight - row.offsetHeight) / 2
    return
  }
  const heading = row.parentElement?.querySelector(':scope > .ot-menu__heading')
  const covered = heading ? heading.offsetHeight : 0
  if (top - covered < list.scrollTop) list.scrollTop = top - covered
  else if (bottom > list.scrollTop + list.clientHeight) list.scrollTop = bottom - list.clientHeight
}

function move(steps) {
  if (!menu.visible.length) return
  const direction = Math.sign(steps) || 1
  let position = menu.active
  for (let left = Math.abs(steps); left > 0; left -= 1) {
    const next = firstEnabled(direction, position)
    if (next < 0) break
    position = next
  }
  if (position < 0) position = firstEnabled(direction)
  activate(position)
}

function choose(index) {
  const item = menu?.items[index]
  if (!item || item.option.disabled) return
  const { select } = menu
  const changed = !item.option.selected
  close({ focus: true })
  if (!changed) return
  item.option.selected = true
  select.dispatchEvent(new Event('input', { bubbles: true }))
  select.dispatchEvent(new Event('change', { bubbles: true }))
}

function keyWhileOpen(event) {
  // The phone panel's close button answers its own keys.
  if (event.target.closest?.('.ot-menu__close') && (event.key === 'Enter' || event.key === ' ')) {
    return
  }
  const inSearch = event.target === menu.search
  switch (event.key) {
    case 'ArrowDown':
    case 'ArrowUp':
      event.preventDefault()
      if (event.altKey) return close({ focus: true })
      return move(event.key === 'ArrowDown' ? 1 : -1)
    case 'PageDown':
    case 'PageUp':
      event.preventDefault()
      return move(event.key === 'PageDown' ? 8 : -8)
    case 'Home':
    case 'End':
      if (inSearch && menu.search.value) return
      event.preventDefault()
      return activate(event.key === 'Home' ? firstEnabled(1) : firstEnabled(-1))
    case 'Enter':
      event.preventDefault()
      return choose(menu.visible[menu.active])
    case 'Escape':
      // Only the menu closes, not a dialog it sits in.
      event.preventDefault()
      event.stopPropagation()
      return close({ focus: true })
    case 'Tab':
      // From the search box the focus goes back to the select; from the
      // select itself it moves on as usual.
      if (inSearch) event.preventDefault()
      return close({ focus: inSearch })
    case ' ':
      if (inSearch) return
      event.preventDefault()
      return choose(menu.visible[menu.active])
    default:
      if (
        !inSearch &&
        event.key.length === 1 &&
        !event.ctrlKey &&
        !event.metaKey &&
        !event.altKey
      ) {
        event.preventDefault()
        typeAhead(event.key)
      }
  }
}

/** Without a search box, letters typed jump to the next item that starts with them. */
function typeAhead(key) {
  const now = Date.now()
  menu.typed = now - menu.typedAt > 700 ? key : menu.typed + key
  menu.typedAt = now
  const wanted = folded(menu.typed)
  const count = menu.visible.length
  const start = menu.typed.length > 1 ? menu.active : menu.active + 1
  for (let step = 0; step < count; step += 1) {
    const position = (Math.max(start, 0) + step) % count
    const item = menu.items[menu.visible[position]]
    if (!item.option.disabled && folded(item.option.text).startsWith(wanted)) {
      activate(position)
      return
    }
  }
}

/**
 * Closes the menu. `focus` gives the focus back to the select, unless a
 * finger opened the menu; `quick` drops the phone's panel without letting it
 * slide down (another menu is opening).
 */
function close({ focus = false, quick = false } = {}) {
  if (!menu) return
  const { select, layer, panel, sheet, touched, observer, options, frame, anchor, unwatch } = menu
  menu = null
  if (frame) cancelAnimationFrame(frame)
  observer?.disconnect()
  options?.disconnect()
  unwatch?.()
  const remove = () => {
    try {
      layer.hidePopover?.()
    } catch {
      // Already hidden.
    }
    layer.remove()
  }
  if (sheet && !quick && layer.isConnected) {
    // The panel slides down and the shade fades; nothing under them is pressed meanwhile.
    layer.classList.add('is-closing')
    let done = false
    const finish = () => {
      if (done) return
      done = true
      remove()
    }
    panel.addEventListener('animationend', (event) => event.target === panel && finish())
    setTimeout(finish, 360)
  } else {
    remove()
  }
  anchor?.classList.remove('ot-menu-owner')
  select.removeAttribute('aria-expanded')
  select.removeAttribute('aria-activedescendant')
  if (focus && !touched && select.isConnected) select.focus({ preventScroll: true })
}
