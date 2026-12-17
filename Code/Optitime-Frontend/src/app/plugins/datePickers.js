/**
 * The system's date and time pickers.
 *
 * Every <input type="date">, "time" and "datetime-local" in the app stays the
 * browser's own field: the page binds to it, a form reads it, and its value
 * can still be typed. What opens from it is the system's picker instead of the
 * browser's plain calendar or the phone's wheels, the same on every page:
 * - a date: a month of days (Saturday first, as the app's teaching weeks),
 *   today ringed, the chosen day filled, Fridays quieter, days outside the
 *   field's `min`/`max` not offered; the title opens the months of a year and
 *   then a page of years; Today and Clear below.
 * - a time: the chosen time large, then the hours and minutes in two columns
 *   (24 hours; minutes by the field's `step`, every five without one); Now,
 *   Clear and Done below.
 * - a date and a time: both side by side (one above the other when narrow).
 * On a computer it hangs under its field; on a phone it rises from the bottom
 * of the screen with the field's name and a handle to pull it down.
 *
 * Choosing writes the value and sends the field's `input` and `change` events,
 * exactly as typing would, so `v-model` and `@change` see an ordinary edit.
 * Typing in the field moves the picker with it. Alt+Down (or F4) opens it from
 * the keyboard with the focus on the days: the arrows move, Page Up/Down change
 * the month (with Shift, the year), Enter chooses, Escape closes. A field
 * inside `[data-native-picker]` keeps the browser's own.
 */
import '@/assets/date-picker.css'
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
import { dateFormat, numberFormat } from '@/lib/formats'

const TYPES = new Set(['date', 'time', 'datetime-local'])
/** The app's weeks start on Saturday (0 is Sunday). */
const WEEK_START = 6
const FRIDAY = 5
const WIDTH = { date: 316, time: 268, datetime: 572 }
/** A time chosen with no time yet given to a date and time field. */
const DEFAULT_TIME = { h: 8, m: 0 }

let translate = (key) => key
let localeOf = () => 'ar'
let lastPointer = 'mouse'
let picker = null
let sequence = 0
/** Installs the pickers once for the whole app. */
export function setupDatePickers({ i18n } = {}) {
  if (typeof window === 'undefined' || window.__otDatePickers) return
  window.__otDatePickers = true
  if (i18n?.global?.t) {
    translate = (key, values) => i18n.global.t(key, values)
    localeOf = () => {
      const value = i18n.global.locale
      return `${typeof value === 'string' ? value : value?.value || 'ar'}`
    }
  }

  window.addEventListener(
    'pointerdown',
    (event) => (lastPointer = event.pointerType || 'mouse'),
    true,
  )
  onFieldTap(
    (target) => (picker?.layer.contains(target) ? null : fieldFor(target)),
    (input) => {
      if (picker?.input === input) return
      stopTyping(input)
      open(input, { touch: true })
    },
  )
  window.addEventListener('mousedown', onMouseDown, true)
  window.addEventListener('click', onClick, true)
  window.addEventListener('keydown', onKeyDown, true)
  window.addEventListener('input', onInput, true)
  window.addEventListener('focusout', onFocusOut, true)
  window.addEventListener('resize', schedulePlace, { passive: true })
  window.addEventListener('blur', () => close())
  document.addEventListener('scroll', onScroll, { capture: true, passive: true })
}

/** Opens a field's picker from code (a calendar button beside the field, say). */
export function openDatePicker(input, { keyboard = false } = {}) {
  if (!usable(input)) return false
  open(input, { touch: lastPointer === 'touch', keyboard })
  return true
}

/* ---- Which fields, and when ---------------------------------------------------------------- */

function usable(input) {
  return (
    input instanceof HTMLInputElement &&
    TYPES.has(input.type) &&
    !input.disabled &&
    !input.readOnly &&
    !input.closest('[data-native-picker]')
  )
}

/** The field a finger lands on: the field itself, or a label wrapping one. */
function fieldFor(target) {
  if (!(target instanceof Element)) return null
  if (target instanceof HTMLInputElement) return usable(target) ? target : null
  if (target.closest('input, select, textarea, button, a, [contenteditable="true"]')) return null
  const control = target.closest('label')?.control
  return usable(control) ? control : null
}

function onMouseDown(event) {
  if (!picker || event.button !== 0) return
  const target = event.target
  if (picker.layer.contains(target)) return
  if (target === picker.input) return
  if (target instanceof Element && target.closest('label')?.control === picker.input) return
  close()
}

/** A click on a field keeps the browser's picker shut and opens the system's; the field still takes typing. */
function onClick(event) {
  const input = event.target
  if (!(input instanceof HTMLInputElement) || !usable(input)) return
  event.preventDefault()
  if (picker?.input === input) return
  open(input, { touch: lastPointer === 'touch' })
}

function opensFromKeyboard(event) {
  return (
    (event.altKey && (event.key === 'ArrowDown' || event.key === 'ArrowUp')) || event.key === 'F4'
  )
}

function onKeyDown(event) {
  if (event.isComposing) return
  if (picker) {
    if (picker.panel.contains(event.target)) return keyInPanel(event)
    if (event.target !== picker.input) return
    if (event.key === 'Escape') {
      // Only the picker answers, not a dialog it sits in: back to the days first, then shut.
      event.preventDefault()
      event.stopPropagation()
      if (picker.kind !== 'time' && picker.view !== 'days') {
        return setView(picker.view === 'years' ? 'months' : 'days')
      }
      return close({ focus: true })
    }
    if (opensFromKeyboard(event)) {
      event.preventDefault()
      return focusPanel()
    }
    if (event.key === 'Tab') close()
    // Anything else is typed into the field; the picker follows it.
    return
  }
  const input = event.target
  if (!usable(input) || !opensFromKeyboard(event)) return
  event.preventDefault()
  open(input, { keyboard: true })
}

/** What is typed in the field shows in the picker at once. */
function onInput(event) {
  if (!picker || event.target !== picker.input || picker.writing) return
  readValue()
  draw()
}

/** The focus leaving both the field and its picker (a Tab away) closes it. */
function onFocusOut(event) {
  if (!picker) return
  const from = event.target
  if (from !== picker.input && !picker.panel.contains(from)) return
  const to = event.relatedTarget
  if (!(to instanceof Node)) return
  if (to === picker.input || picker.layer.contains(to)) return
  close()
}

function onScroll(event) {
  if (picker && !picker.panel.contains(event.target)) schedulePlace()
}

function schedulePlace() {
  if (!picker || picker.frame) return
  picker.frame = requestAnimationFrame(() => {
    if (!picker) return
    picker.frame = 0
    place()
  })
}

/* ---- Dates and times as text --------------------------------------------------------------- */

const pad = (n) => String(n).padStart(2, '0')
const ymd = (y, m, d) => `${String(y).padStart(4, '0')}-${pad(m)}-${pad(d)}`

function parseDate(text) {
  const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(`${text || ''}`)
  if (!match) return null
  const [y, m, d] = [Number(match[1]), Number(match[2]), Number(match[3])]
  return m >= 1 && m <= 12 && d >= 1 && d <= daysIn(y, m) ? { y, m, d } : null
}

function parseTime(text) {
  const match = /^(\d{2}):(\d{2})/.exec(`${text || ''}`)
  if (!match) return null
  const [h, m] = [Number(match[1]), Number(match[2])]
  return h < 24 && m < 60 ? { h, m } : null
}

function daysIn(y, m) {
  return new Date(Date.UTC(y, m, 0)).getUTCDate()
}

function stamp(text) {
  const p = parseDate(text)
  return Date.UTC(p.y, p.m - 1, p.d)
}

function fromStamp(at) {
  const date = new Date(at)
  return ymd(date.getUTCFullYear(), date.getUTCMonth() + 1, date.getUTCDate())
}

function addDays(text, days) {
  return fromStamp(stamp(text) + days * 86400000)
}

function addMonths(text, months) {
  const p = parseDate(text)
  const index = p.y * 12 + (p.m - 1) + months
  const y = Math.floor(index / 12)
  const m = (index % 12) + 1
  return ymd(y, m, Math.min(p.d, daysIn(y, m)))
}

function weekday(text) {
  return new Date(stamp(text)).getUTCDay()
}

function today() {
  const now = new Date()
  return ymd(now.getFullYear(), now.getMonth() + 1, now.getDate())
}

function minutesOf(time) {
  return time ? time.h * 60 + time.m : null
}

/* ---- Words and numbers in the reader's language -------------------------------------------- */

function format(text, options) {
  return dateFormat(localeOf(), { timeZone: 'UTC', ...options }).format(stamp(text))
}

function number(value) {
  return numberFormat(localeOf()).format(value)
}

/* ---- Reading the field ----------------------------------------------------------------------- */

/** The field's value and bounds, as the picker shows them. */
function readValue() {
  const { input, kind } = picker
  const value = input.value
  picker.selected = ''
  picker.time = null
  if (kind === 'date') picker.selected = parseDate(value) ? value.slice(0, 10) : ''
  if (kind === 'time') picker.time = parseTime(value)
  if (kind === 'datetime') {
    picker.selected = parseDate(value) ? value.slice(0, 10) : ''
    picker.time = picker.selected ? parseTime(value.slice(11)) : null
  }

  const min = input.min || ''
  const max = input.max || ''
  if (kind === 'time') {
    picker.minTime = minutesOf(parseTime(min))
    picker.maxTime = minutesOf(parseTime(max))
    picker.minDate = ''
    picker.maxDate = ''
  } else {
    picker.minDate = parseDate(min) ? min.slice(0, 10) : ''
    picker.maxDate = parseDate(max) ? max.slice(0, 10) : ''
    picker.minTime = kind === 'datetime' ? minutesOf(parseTime(min.slice(11))) : null
    picker.maxTime = kind === 'datetime' ? minutesOf(parseTime(max.slice(11))) : null
  }

  // The minutes offered: the field's step when it counts whole minutes, else every five.
  const step = Number(input.step)
  picker.step = Number.isFinite(step) && step >= 60 && step % 60 === 0 ? Math.min(step / 60, 60) : 5

  if (kind !== 'time') {
    const keep = picker.cursor && !picker.selected ? picker.cursor : ''
    // A value outside the bounds opens on the nearest month that can be chosen from.
    picker.cursor = clampDay(picker.selected || keep || today())
  }
}

function clampDay(day) {
  if (picker.minDate && day < picker.minDate) return picker.minDate
  if (picker.maxDate && day > picker.maxDate) return picker.maxDate
  return day
}

function dayAllowed(day) {
  return !(picker.minDate && day < picker.minDate) && !(picker.maxDate && day > picker.maxDate)
}

/** The bounds a time keeps: a time field's own, or a date and time field's on its first and last day. */
function timeBounds(day = picker.selected) {
  if (picker.kind === 'time') return { min: picker.minTime, max: picker.maxTime }
  return {
    min: day && day === picker.minDate ? picker.minTime : null,
    max: day && day === picker.maxDate ? picker.maxTime : null,
  }
}

function timeAllowed(total, bounds = timeBounds()) {
  return (
    !(bounds.min !== null && total < bounds.min) && !(bounds.max !== null && total > bounds.max)
  )
}

/* ---- Opening and drawing --------------------------------------------------------------------- */

/**
 * Opens a field's picker: under it on a computer, rising from the bottom on a
 * phone. `touch` says a finger opened it (nothing takes the focus that would
 * call up the phone's keyboard); `keyboard` puts the focus on the days.
 */
function open(input, { touch: touched = false, keyboard = false } = {}) {
  close({ quick: true })
  const kind = input.type === 'time' ? 'time' : input.type === 'date' ? 'date' : 'datetime'
  const id = `ot-pick-${(sequence += 1)}`
  const sheet = risesFromBottom()
  // The page's direction, not the field's: browsers draw a date field left to right even in
  // Arabic, but its calendar reads like the page around it.
  const direction = getComputedStyle(input.parentElement || document.documentElement).direction
  const panel = element('div', `ot-pick is-${kind}${sheet ? ' is-sheet' : ''}`, {
    role: 'dialog',
    'aria-label': fieldName(input) || translate(`common.picker.${kind}`),
  })
  panel.dir = direction
  panel.tabIndex = -1
  let layer = panel
  let shade = null
  if (sheet) {
    // The panel and the shade behind it go up together.
    layer = element('div', 'ot-sheet')
    layer.dir = direction
    shade = element('div', 'ot-sheet__shade', { 'aria-hidden': 'true' })
    shade.addEventListener('mousedown', (event) => event.preventDefault())
    shade.addEventListener('click', () => close({ focus: true }))
    shade.addEventListener('wheel', (event) => event.preventDefault(), { passive: false })
    panel.setAttribute('aria-modal', 'true')
    layer.append(shade, panel)
  }
  const layered = 'popover' in layer
  if (layered) layer.popover = 'manual'
  else layer.classList.add('is-layer')

  picker = {
    input,
    kind,
    id,
    layer,
    panel,
    sheet,
    touched,
    view: 'days',
    cursor: '',
    frame: 0,
    writing: false,
    anchor: anchorOf(input),
  }
  readValue()
  if (sheet) {
    panel.append(
      sheetHead({
        id,
        title: fieldName(input) || translate(`common.picker.${kind}`),
        closeLabel: translate('common.picker.close'),
        panel,
        shade,
        close: () => close({ focus: true }),
      }),
    )
    panel.setAttribute('aria-labelledby', `${id}-title`)
    panel.removeAttribute('aria-label')
  }
  build()
  draw()

  // The focus stays where it is; the panel's buttons answer clicks without taking it.
  panel.addEventListener('mousedown', (event) => event.preventDefault())

  picker.anchor.classList.add('ot-menu-owner')
  ;(input.closest('dialog[open]') || document.body).append(layer)
  if (layered) {
    try {
      layer.showPopover()
    } catch {
      layer.classList.add('is-layer')
    }
  }

  const view = sheet ? window.visualViewport : null
  if (view) {
    view.addEventListener('resize', schedulePlace)
    view.addEventListener('scroll', schedulePlace)
    picker.unwatch = () => {
      view.removeEventListener('resize', schedulePlace)
      view.removeEventListener('scroll', schedulePlace)
    }
  }
  place()
  centerTimes()
  input.setAttribute('aria-expanded', 'true')
  if (keyboard) focusPanel()
  else if (touched || sheet) panel.focus({ preventScroll: true })

  // The page may drop or disable the field while the picker is open.
  picker.observer = new MutationObserver(() => {
    if (picker && (!picker.input.isConnected || picker.input.disabled || picker.input.readOnly)) {
      close()
    }
  })
  picker.observer.observe(document.body, {
    childList: true,
    subtree: true,
    attributes: true,
    attributeFilter: ['disabled', 'readonly'],
  })
}

/** The picker's parts, made once; draw() fills them. */
function build() {
  const { panel, kind, id } = picker
  const body = element('div', 'ot-pick__body')

  if (kind !== 'time') {
    const cal = element('div', 'ot-pick__cal')
    const nav = element('div', 'ot-pick__nav')
    const back = element('button', 'ot-pick__arrow', { type: 'button' })
    const ahead = element('button', 'ot-pick__arrow', { type: 'button' })
    const rtl = panel.dir === 'rtl'
    back.append(icon(rtl ? 'chevron-right' : 'chevron-left'))
    ahead.append(icon(rtl ? 'chevron-left' : 'chevron-right'))
    const title = element('button', 'ot-pick__title', { type: 'button', id: `${id}-month` })
    const titleText = element('span')
    title.append(titleText, icon('chevron-down'))
    nav.append(back, title, ahead)
    back.addEventListener('click', () => stepView(-1))
    ahead.addEventListener('click', () => stepView(1))
    title.addEventListener('click', () => zoomOut())

    const stage = element('div', 'ot-pick__stage')
    const weekdays = element('div', 'ot-pick__weekdays', { 'aria-hidden': 'true' })
    for (let i = 0; i < 7; i += 1) {
      const name = element('span')
      if ((WEEK_START + i) % 7 === FRIDAY) name.classList.add('is-weekend')
      weekdays.append(name)
    }
    const grid = element('div', 'ot-pick__grid', { role: 'grid', 'aria-labelledby': `${id}-month` })
    for (let row = 0; row < 6; row += 1) {
      const line = element('div', 'ot-pick__week', { role: 'row' })
      for (let col = 0; col < 7; col += 1) {
        const cell = element('button', 'ot-pick__day', {
          type: 'button',
          role: 'gridcell',
          tabindex: '-1',
        })
        if ((WEEK_START + col) % 7 === FRIDAY) cell.classList.add('is-weekend')
        line.append(cell)
      }
      grid.append(line)
    }
    grid.addEventListener('click', (event) => {
      const cell = event.target.closest?.('.ot-pick__day')
      if (cell && !cell.classList.contains('is-disabled')) chooseDay(cell.dataset.date)
    })
    const tiles = element('div', 'ot-pick__tiles', { role: 'grid' })
    tiles.addEventListener('click', (event) => {
      const tile = event.target.closest?.('.ot-pick__tile')
      if (tile && !tile.classList.contains('is-disabled')) chooseTile(Number(tile.dataset.value))
    })
    stage.append(weekdays, grid, tiles)
    cal.append(nav, stage)
    body.append(cal)
    Object.assign(picker, { back, ahead, title, titleText, stage, weekdays, grid, tiles })
  }

  if (kind !== 'date') {
    const clock = element('div', 'ot-pick__clock')
    const readout = element('div', 'ot-pick__readout', { 'aria-live': 'polite' })
    // Hours then minutes, left to right, as a time is written (and as the readout above shows it).
    const cols = element('div', 'ot-pick__cols', { dir: 'ltr' })
    const hours = column('hour', 24, 1)
    const minutes = column('minute', 60, picker.step)
    cols.append(hours.box, minutes.box)
    clock.append(readout, cols)
    body.append(clock)
    Object.assign(picker, { readout, hours, minutes })
  }

  const foot = element('div', 'ot-pick__foot')
  const chosen = element('span', 'ot-pick__chosen')
  const actions = element('div', 'ot-pick__actions')
  const now = element('button', 'ot-pick__btn is-now', { type: 'button' })
  now.append(icon(kind === 'date' ? 'calendar-check' : 'clock-history'))
  now.append(
    document.createTextNode(translate(`common.picker.${kind === 'date' ? 'today' : 'now'}`)),
  )
  now.addEventListener('click', () => pickNow())
  actions.append(now)
  if (!picker.input.required) {
    const clear = element('button', 'ot-pick__btn is-clear', { type: 'button' })
    clear.append(icon('eraser'), document.createTextNode(translate('common.picker.clear')))
    clear.addEventListener('click', () => {
      write('')
      close({ focus: true })
    })
    actions.append(clear)
  }
  if (kind !== 'date') {
    const done = element('button', 'ot-pick__btn is-done', { type: 'button' })
    done.append(icon('check2'), document.createTextNode(translate('common.picker.done')))
    done.addEventListener('click', () => close({ focus: true }))
    actions.append(done)
  }
  foot.append(chosen, actions)
  panel.append(body, foot)
  Object.assign(picker, { body, chosen })
}

/** A column of hours or minutes. */
function column(which, count, step) {
  const box = element('div', 'ot-pick__col')
  const label = element('span', 'ot-pick__col-label')
  label.textContent = translate(`common.picker.${which}`)
  const list = element('div', 'ot-pick__list', {
    role: 'listbox',
    'aria-label': translate(`common.picker.${which}`),
    tabindex: '-1',
  })
  const cells = []
  for (let value = 0; value < count; value += 1) {
    const cell = element('button', 'ot-pick__cell', {
      type: 'button',
      role: 'option',
      'data-value': String(value),
      tabindex: '-1',
    })
    cell.textContent = pad(value)
    cell.hidden = value % step !== 0
    list.append(cell)
    cells.push(cell)
  }
  list.addEventListener('click', (event) => {
    const cell = event.target.closest?.('.ot-pick__cell')
    if (cell && !cell.classList.contains('is-disabled')) pickTime(which, Number(cell.dataset.value))
  })
  box.append(label, list)
  return { box, list, cells, which }
}

/** Fills the picker from its state: the month (or months, or years), the time, the footer. */
function draw() {
  if (!picker) return
  if (picker.kind !== 'time') drawCalendar()
  if (picker.kind !== 'date') drawClock()
  drawFoot()
}

function drawCalendar() {
  const { view, cursor, weekdays, grid, tiles, titleText, back, ahead, title } = picker
  const p = parseDate(cursor)
  picker.stage.dataset.view = view
  if (view === 'days') {
    titleText.textContent = format(ymd(p.y, p.m, 1), { month: 'long', year: 'numeric' })
    title.setAttribute('aria-label', translate('common.picker.chooseMonth'))
    back.setAttribute('aria-label', translate('common.picker.previousMonth'))
    ahead.setAttribute('aria-label', translate('common.picker.nextMonth'))
    // A week's names, Saturday first: 7 November 2026 is a Saturday.
    ;[...weekdays.children].forEach((node, i) => {
      node.textContent = format(addDays('2026-11-07', i), {
        weekday: localeOf() === 'en' ? 'short' : 'narrow',
      })
    })
    const first = ymd(p.y, p.m, 1)
    const offset = (weekday(first) - WEEK_START + 7) % 7
    let day = addDays(first, -offset)
    const now = today()
    for (const line of grid.children) {
      for (const cell of line.children) {
        const d = parseDate(day)
        cell.textContent = number(d.d)
        cell.dataset.date = day
        const allowed = dayAllowed(day)
        cell.classList.toggle('is-out', d.m !== p.m)
        cell.classList.toggle('is-today', day === now)
        cell.classList.toggle('is-selected', day === picker.selected)
        cell.classList.toggle('is-disabled', !allowed)
        cell.classList.toggle('is-cursor', day === cursor)
        cell.setAttribute('aria-selected', day === picker.selected ? 'true' : 'false')
        cell.setAttribute(
          'aria-label',
          format(day, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }),
        )
        if (day === now) cell.setAttribute('aria-current', 'date')
        else cell.removeAttribute('aria-current')
        if (allowed) cell.removeAttribute('aria-disabled')
        else cell.setAttribute('aria-disabled', 'true')
        cell.tabIndex = day === cursor ? 0 : -1
        day = addDays(day, 1)
      }
    }
    return
  }

  // Months of a year, or a page of twelve years.
  tiles.replaceChildren()
  const selected = parseDate(picker.selected)
  const current = parseDate(today())
  if (view === 'months') {
    titleText.textContent = plainYear(p.y)
    title.setAttribute('aria-label', translate('common.picker.chooseYear'))
    back.setAttribute('aria-label', translate('common.picker.previousYear'))
    ahead.setAttribute('aria-label', translate('common.picker.nextYear'))
    for (let m = 1; m <= 12; m += 1) {
      const allowed =
        (!picker.minDate || ymd(p.y, m, daysIn(p.y, m)) >= picker.minDate) &&
        (!picker.maxDate || ymd(p.y, m, 1) <= picker.maxDate)
      tiles.append(
        tile(m, format(ymd(p.y, m, 1), { month: 'long' }), {
          selected: selected?.y === p.y && selected?.m === m,
          current: current.y === p.y && current.m === m,
          cursor: m === p.m,
          allowed,
        }),
      )
    }
    return
  }
  const from = p.y - (((p.y % 12) + 12) % 12)
  titleText.textContent = `${plainYear(from)} – ${plainYear(from + 11)}`
  title.setAttribute('aria-label', translate('common.picker.chooseYear'))
  back.setAttribute('aria-label', translate('common.picker.previousYears'))
  ahead.setAttribute('aria-label', translate('common.picker.nextYears'))
  for (let y = from; y < from + 12; y += 1) {
    const allowed =
      (!picker.minDate || `${y}-12-31` >= picker.minDate) &&
      (!picker.maxDate || `${y}-01-01` <= picker.maxDate)
    tiles.append(
      tile(y, plainYear(y), {
        selected: selected?.y === y,
        current: current.y === y,
        cursor: y === p.y,
        allowed,
      }),
    )
  }
}

/** A year as it is written, without a thousands mark. */
function plainYear(y) {
  return number(y).replace(/[,٬\s]/g, '')
}

function tile(value, text, { selected, current, cursor, allowed }) {
  const node = element('button', 'ot-pick__tile', {
    type: 'button',
    role: 'gridcell',
    'data-value': String(value),
    'aria-selected': selected ? 'true' : 'false',
    tabindex: cursor ? '0' : '-1',
  })
  node.textContent = text
  node.classList.toggle('is-selected', selected)
  node.classList.toggle('is-today', current)
  node.classList.toggle('is-cursor', cursor)
  node.classList.toggle('is-disabled', !allowed)
  if (!allowed) node.setAttribute('aria-disabled', 'true')
  return node
}

function drawClock() {
  const { readout, hours, minutes } = picker
  const time = picker.time
  const bounds = timeBounds()
  readout.replaceChildren()
  if (time) {
    const h = element('b')
    h.textContent = pad(time.h)
    const sep = element('span')
    sep.textContent = ':'
    const m = element('b')
    m.textContent = pad(time.m)
    readout.append(h, sep, m)
    readout.dir = 'ltr'
    readout.classList.remove('is-empty')
  } else {
    readout.textContent = '--:--'
    readout.dir = 'ltr'
    readout.classList.add('is-empty')
  }
  for (const cell of hours.cells) {
    const h = Number(cell.dataset.value)
    const allowed = [...Array(60).keys()].some((m) => timeAllowed(h * 60 + m, bounds))
    cell.classList.toggle('is-selected', time?.h === h)
    cell.classList.toggle('is-disabled', !allowed)
    cell.setAttribute('aria-selected', time?.h === h ? 'true' : 'false')
  }
  for (const cell of minutes.cells) {
    const m = Number(cell.dataset.value)
    // A minute off the step shows only when it is the field's own.
    cell.hidden = m % picker.step !== 0 && time?.m !== m
    const allowed = timeAllowed((time?.h ?? 0) * 60 + m, bounds)
    cell.classList.toggle('is-selected', time?.m === m)
    cell.classList.toggle('is-disabled', !allowed)
    cell.setAttribute('aria-selected', time?.m === m ? 'true' : 'false')
  }
  // Each column is one stop for the keyboard: its chosen value, else its first.
  for (const col of [hours, minutes]) {
    const stop =
      col.cells.find((node) => node.classList.contains('is-selected') && !node.hidden) ||
      col.cells.find((node) => !node.hidden)
    for (const cell of col.cells) cell.tabIndex = cell === stop ? 0 : -1
  }
}

function drawFoot() {
  const { chosen, kind } = picker
  if (kind === 'time') {
    chosen.textContent = ''
    return
  }
  chosen.textContent = picker.selected
    ? format(picker.selected, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })
    : translate('common.picker.none')
  chosen.classList.toggle('is-empty', !picker.selected)
}

/** Scrolls each time column (never the page) so its chosen value sits in the middle. */
function centerTimes() {
  if (!picker || picker.kind === 'date') return
  for (const col of [picker.hours, picker.minutes]) {
    const cell = col.cells.find((node) => node.classList.contains('is-selected') && !node.hidden)
    const target =
      cell ||
      col.cells.find(
        (node) => !node.hidden && Number(node.dataset.value) >= (col.which === 'hour' ? 8 : 0),
      )
    if (!target) continue
    col.list.scrollTop = target.offsetTop - (col.list.clientHeight - target.offsetHeight) / 2
  }
}

/* ---- Moving and choosing --------------------------------------------------------------------- */

/** The arrows: a month (or a year, or twelve years) back or ahead. */
function stepView(direction) {
  const { view } = picker
  if (view === 'days') moveCursor(addMonths(picker.cursor, direction), direction)
  else if (view === 'months') moveCursor(addMonths(picker.cursor, direction * 12), direction)
  else moveCursor(addMonths(picker.cursor, direction * 144), direction)
}

/** Moves the cursor; a new month slides in from the side it lies on. */
function moveCursor(next, direction = 0) {
  const before = parseDate(picker.cursor)
  picker.cursor = next
  const after = parseDate(next)
  draw()
  if (direction && (before.y !== after.y || before.m !== after.m || picker.view !== 'days')) {
    const target = picker.view === 'days' ? picker.grid : picker.tiles
    target.classList.remove('is-next', 'is-prev')
    void target.offsetWidth
    target.classList.add(direction > 0 ? 'is-next' : 'is-prev')
  }
}

/** The title: from the days to the months of their year, then to a page of years. */
function zoomOut() {
  if (picker.view === 'days') setView('months')
  else if (picker.view === 'months') setView('years')
}

function setView(view) {
  picker.view = view
  draw()
  picker.stage.classList.remove('is-zoom')
  void picker.stage.offsetWidth
  picker.stage.classList.add('is-zoom')
  if (picker.panel.contains(document.activeElement)) focusCursor()
}

/** A month or a year from the tiles: down to the month's days, or to the year's months. */
function chooseTile(value) {
  const p = parseDate(picker.cursor)
  if (picker.view === 'months') {
    picker.cursor = ymd(p.y, value, Math.min(p.d, daysIn(p.y, value)))
    setView('days')
  } else if (picker.view === 'years') {
    picker.cursor = ymd(value, p.m, Math.min(p.d, daysIn(value, p.m)))
    setView('months')
  }
}

function chooseDay(day) {
  if (!dayAllowed(day)) return
  picker.cursor = day
  if (picker.kind === 'date') {
    write(day)
    close({ focus: true })
    return
  }
  // A date and time: the day is kept with the time chosen (or a first one), and the picker stays.
  picker.selected = day
  const time = clampTime(picker.time ?? DEFAULT_TIME, timeBounds(day))
  picker.time = time
  write(`${day}T${pad(time.h)}:${pad(time.m)}`)
  draw()
}

function clampTime(time, bounds) {
  let total = time.h * 60 + time.m
  if (bounds.min !== null && total < bounds.min) total = bounds.min
  if (bounds.max !== null && total > bounds.max) total = bounds.max
  return { h: Math.floor(total / 60), m: total % 60 }
}

/** An hour or a minute from the columns; a date and time without a day takes today (or its first day). */
function pickTime(which, value) {
  const base = picker.time ?? { h: which === 'hour' ? value : DEFAULT_TIME.h, m: 0 }
  const next = which === 'hour' ? { h: value, m: base.m } : { h: base.h, m: value }
  if (picker.kind === 'datetime' && !picker.selected) picker.selected = clampDay(today())
  picker.time = clampTime(next, timeBounds())
  if (picker.kind === 'time') write(`${pad(picker.time.h)}:${pad(picker.time.m)}`)
  else write(`${picker.selected}T${pad(picker.time.h)}:${pad(picker.time.m)}`)
  draw()
}

/** Today, or now: the date closes; a time stays open to be adjusted. */
function pickNow() {
  const day = clampDay(today())
  if (picker.kind === 'date') {
    if (dayAllowed(day)) chooseDay(day)
    else moveCursor(day)
    return
  }
  const clock = new Date()
  const total = Math.ceil((clock.getHours() * 60 + clock.getMinutes()) / picker.step) * picker.step
  const rounded = { h: Math.min(23, Math.floor(total / 60)), m: total >= 24 * 60 ? 59 : total % 60 }
  if (picker.kind === 'datetime') {
    picker.selected = day
    picker.cursor = day
  }
  picker.time = clampTime(rounded, timeBounds(picker.kind === 'datetime' ? day : undefined))
  if (picker.kind === 'time') write(`${pad(picker.time.h)}:${pad(picker.time.m)}`)
  else write(`${day}T${pad(picker.time.h)}:${pad(picker.time.m)}`)
  draw()
  centerTimes()
}

/** Writes a value into the field as typing would, and tells the page. */
function write(value) {
  const { input } = picker
  if (input.value === value) return
  picker.writing = true
  input.value = value
  input.dispatchEvent(new Event('input', { bubbles: true }))
  input.dispatchEvent(new Event('change', { bubbles: true }))
  if (picker) picker.writing = false
}

/* ---- The keyboard inside the picker ------------------------------------------------------------ */

function focusPanel() {
  if (!picker) return
  if (picker.kind === 'time') {
    const cell =
      picker.hours.cells.find((node) => node.classList.contains('is-selected')) ||
      picker.hours.cells.find((node) => !node.hidden)
    cell?.focus({ preventScroll: true })
    return
  }
  focusCursor()
}

function focusCursor() {
  const target = picker.view === 'days' ? picker.grid : picker.tiles
  target.querySelector('[tabindex="0"]')?.focus({ preventScroll: true })
}

function keyInPanel(event) {
  const target = event.target
  if (event.key === 'Escape') {
    event.preventDefault()
    event.stopPropagation()
    if (picker.kind !== 'time' && picker.view !== 'days')
      return setView(picker.view === 'years' ? 'months' : 'days')
    return close({ focus: true })
  }
  if (event.key === 'Tab') {
    // The focus goes round the picker's own buttons.
    const stops = [...picker.panel.querySelectorAll('button')].filter(
      (node) =>
        !node.hidden &&
        node.offsetParent !== null &&
        (node.tabIndex >= 0 || node.classList.contains('is-cursor')),
    )
    if (!stops.length) return
    const at = stops.indexOf(target)
    const next = stops[(at + (event.shiftKey ? -1 : 1) + stops.length) % stops.length]
    event.preventDefault()
    next.focus({ preventScroll: true })
    return
  }
  if (target.classList?.contains('ot-pick__day')) return keyOnDay(event)
  if (target.classList?.contains('ot-pick__tile')) return keyOnTile(event)
  if (target.classList?.contains('ot-pick__cell')) return keyOnCell(event)
}

function keyOnDay(event) {
  const rtl = picker.panel.dir === 'rtl'
  const moves = {
    ArrowRight: rtl ? -1 : 1,
    ArrowLeft: rtl ? 1 : -1,
    ArrowDown: 7,
    ArrowUp: -7,
  }
  let next = null
  if (event.key in moves) next = addDays(picker.cursor, moves[event.key])
  else if (event.key === 'PageDown') next = addMonths(picker.cursor, event.shiftKey ? 12 : 1)
  else if (event.key === 'PageUp') next = addMonths(picker.cursor, event.shiftKey ? -12 : -1)
  else if (event.key === 'Home')
    next = addDays(picker.cursor, -((weekday(picker.cursor) - WEEK_START + 7) % 7))
  else if (event.key === 'End')
    next = addDays(picker.cursor, 6 - ((weekday(picker.cursor) - WEEK_START + 7) % 7))
  else if (event.key === 'Enter' || event.key === ' ') {
    event.preventDefault()
    return chooseDay(picker.cursor)
  }
  if (!next) return
  event.preventDefault()
  moveCursor(next, Math.sign(stamp(next) - stamp(picker.cursor)))
  focusCursor()
}

function keyOnTile(event) {
  const rtl = picker.panel.dir === 'rtl'
  const value = Number(event.target.dataset.value)
  const moves = { ArrowRight: rtl ? -1 : 1, ArrowLeft: rtl ? 1 : -1, ArrowDown: 3, ArrowUp: -3 }
  if (event.key === 'Enter' || event.key === ' ') {
    event.preventDefault()
    return chooseTile(value)
  }
  if (!(event.key in moves)) return
  event.preventDefault()
  const p = parseDate(picker.cursor)
  if (picker.view === 'months') {
    const index = p.y * 12 + (p.m - 1) + moves[event.key]
    const y = Math.floor(index / 12)
    const m = (index % 12) + 1
    moveCursor(ymd(y, m, Math.min(p.d, daysIn(y, m))), y === p.y ? 0 : Math.sign(y - p.y))
  } else {
    const y = p.y + moves[event.key]
    moveCursor(
      ymd(y, p.m, Math.min(p.d, daysIn(y, p.m))),
      Math.floor(y / 12) === Math.floor(p.y / 12) ? 0 : Math.sign(y - p.y),
    )
  }
  focusCursor()
}

function keyOnCell(event) {
  const cells = [...event.target.parentElement.children].filter((node) => !node.hidden)
  const at = cells.indexOf(event.target)
  let next = null
  if (event.key === 'ArrowDown') next = cells[Math.min(cells.length - 1, at + 1)]
  else if (event.key === 'ArrowUp') next = cells[Math.max(0, at - 1)]
  else if (event.key === 'Home') next = cells[0]
  else if (event.key === 'End') next = cells.at(-1)
  else if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
    // Across to the other column.
    const other =
      event.target.closest('.ot-pick__col') === picker.hours.box ? picker.minutes : picker.hours
    next =
      other.cells.find((node) => node.classList.contains('is-selected') && !node.hidden) ||
      other.cells.find((node) => !node.hidden)
  } else if (event.key === 'Enter' || event.key === ' ') {
    event.preventDefault()
    if (event.target.classList.contains('is-disabled')) return
    const which = event.target.closest('.ot-pick__col') === picker.hours.box ? 'hour' : 'minute'
    pickTime(which, Number(event.target.dataset.value))
    return
  }
  if (!next) return
  event.preventDefault()
  next.focus({ preventScroll: true })
  next.scrollIntoView({ block: 'nearest' })
}

/* ---- Where it goes ----------------------------------------------------------------------------- */

/** Under its field, or above it when there is more room there; on a phone, at the bottom. */
function place() {
  if (!picker) return
  if (picker.sheet) {
    placeSheet(picker.panel, 240, 0.9)
    return
  }
  const { panel } = picker
  const anchor = picker.anchor.getBoundingClientRect()
  if (anchor.bottom < 0 || anchor.top > innerHeight || (!anchor.width && !anchor.height)) {
    close()
    return
  }
  const width = Math.min(WIDTH[picker.kind], innerWidth - EDGE * 2)
  panel.classList.toggle('is-narrow', width < 520)
  panel.style.width = `${width}px`
  const rtl = panel.dir === 'rtl'
  let left = rtl ? anchor.right - width : anchor.left
  left = Math.min(Math.max(left, EDGE), innerWidth - width - EDGE)
  const height = panel.offsetHeight
  const below = innerHeight - anchor.bottom - GAP - EDGE
  const above = anchor.top - GAP - EDGE
  const up = below < height && above > below
  panel.classList.toggle('is-up', up)
  panel.style.left = `${left}px`
  panel.style.top = up
    ? ''
    : `${Math.min(anchor.bottom + GAP, Math.max(EDGE, innerHeight - height - EDGE))}px`
  panel.style.bottom = up ? `${innerHeight - anchor.top + GAP}px` : ''
}

/**
 * Closes the picker. `focus` gives the focus back to the field, unless a
 * finger opened the picker; `quick` drops the phone's panel without letting it
 * slide down (another picker is opening).
 */
function close({ focus = false, quick = false } = {}) {
  if (!picker) return
  const { input, layer, panel, sheet, touched, observer, frame, anchor, unwatch } = picker
  picker = null
  if (frame) cancelAnimationFrame(frame)
  observer?.disconnect()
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
  input.removeAttribute('aria-expanded')
  if (focus && !touched && input.isConnected) input.focus({ preventScroll: true })
}
