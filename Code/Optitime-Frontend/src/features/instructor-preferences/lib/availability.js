/**
 * A teacher's week for a term (Phase 6, step 2), as the page reasons about it.
 *
 * A step of the week is open, preferred or closed. Only the two spoken states
 * are stored: a step with no cell is open, and the generator may place a
 * lecture there. A preferred step is one the generator leans to; a closed one
 * it never uses, and it can say why — a reason from the list, and a few
 * words. The week is saved whole, as a draft, and handed in when it is done.
 *
 * Every rule here answers with its own reason, so the page can say what is
 * wrong rather than "invalid".
 */

import { createDefaultConstraintsSettings } from '@/features/constraints/model/constants/defaultConstraints'
import { hoursOf, toMinutes, toTime } from '@/lib/clock'

export const KEY = 'pages.instructorSelfAvailability'

export const DAYS = Object.freeze(['sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat'])

/** Why a time is closed (the server sends the same list). */
export const REASONS = Object.freeze([
  'teaching_elsewhere',
  'administrative',
  'research',
  'professional',
  'study',
  'personal',
  'health',
  'travel',
  'other',
])

export const LIMITS = Object.freeze({ reason: 150, notes: 500 })

/* ---- The grid the week is drawn on ------------------------------------------------- */

function normalizeTime(value) {
  const text = String(value ?? '').trim()
  return /^\d{2}:\d{2}/.test(text) ? text.slice(0, 5) : text
}

function defaultGridContext() {
  const d = createDefaultConstraintsSettings()
  return {
    day_start: d.day_start,
    day_end: d.day_end,
    step_minutes: d.step_minutes,
    gap_minutes: d.gap_minutes,
    max_daily_lectures: d.max_daily_lectures,
    study_days: d.study_days.map((x) => ({ ...x })),
    break_times: d.break_times.map((x) => ({ ...x })),
  }
}

/** The scheduling rules' week, as the API sends it. */
export function mapGridContext(raw) {
  if (!raw || typeof raw !== 'object' || Array.isArray(raw)) return defaultGridContext()
  return {
    day_start: normalizeTime(raw.day_start) || '08:00',
    day_end: normalizeTime(raw.day_end) || '16:00',
    step_minutes: Number(raw.step_minutes) || 30,
    gap_minutes: Math.max(0, Number(raw.gap_minutes) || 0),
    max_daily_lectures: Number(raw.max_daily_lectures) || 4,
    study_days: (Array.isArray(raw.study_days) ? raw.study_days : []).map((r) => ({
      value: String(r?.value ?? '').trim(),
      enabled: Boolean(r?.enabled),
    })),
    break_times: (Array.isArray(raw.break_times) ? raw.break_times : []).map((r) => ({
      key: String(r?.key ?? '').trim() || 'break',
      start: normalizeTime(r?.start),
      end: normalizeTime(r?.end),
      enabled: Boolean(r?.enabled),
    })),
  }
}

function overlaps(startA, endA, startB, endB) {
  return startA < endB && endA > startB
}

/**
 * The week the scheduling rules make: the days that are taught, and the steps
 * of one day, the breaks marked. A cell is one step of the grid, not one
 * lecture: lectures have no standard length, so a teacher marks the parts of
 * the day they are free rather than the lectures they would take.
 */
export function buildGrid(context) {
  const from = toMinutes(context?.day_start ?? '08:00')
  const to = toMinutes(context?.day_end ?? '16:00')
  const step = Number(context?.step_minutes) || 30
  const gap = Math.max(0, Number(context?.gap_minutes) || 0)

  const days = (Array.isArray(context?.study_days) ? context.study_days : [])
    .filter((item) => item?.enabled && DAYS.includes(item.value))
    .map((item) => item.value)

  const breaks = (Array.isArray(context?.break_times) ? context.break_times : [])
    .filter((item) => item?.enabled)
    .map((item) => [toMinutes(item.start), toMinutes(item.end)])
    .filter(([start, end]) => Number.isFinite(start) && Number.isFinite(end) && end > start)

  const slots = []
  if (Number.isFinite(from) && Number.isFinite(to) && step > 0) {
    for (let start = from; start + step <= to; start += step + gap) {
      const end = start + step
      slots.push({
        index: slots.length,
        start: toTime(start),
        end: toTime(end),
        minutes: step,
        blocked: breaks.some(([breakStart, breakEnd]) =>
          overlaps(start, end, breakStart, breakEnd),
        ),
      })
    }
  }

  const openSlots = slots.filter((item) => !item.blocked)
  const orderedDays = DAYS.filter((day) => days.includes(day))
  return {
    days: orderedDays,
    slots,
    openSlots,
    stepMinutes: step,
    weekMinutes: openSlots.length * step * orderedDays.length,
    dayStart: context?.day_start ?? '08:00',
    dayEnd: context?.day_end ?? '16:00',
  }
}

/* ---- The cells ------------------------------------------------------------------------ */

export function cellKey(day, start) {
  return `${day}|${start}`
}

/** The saved cells, keyed so the grid can look one up in a step. */
export function toCellMap(cells) {
  const map = new Map()
  for (const cell of Array.isArray(cells) ? cells : []) {
    const day = String(cell?.day ?? cell?.day_value ?? '').trim()
    const start = normalizeTime(cell?.start ?? cell?.start_time)
    const end = normalizeTime(cell?.end ?? cell?.end_time)
    if (!day || !start || !end) continue
    const status = cell?.status === 'unavailable' ? 'unavailable' : 'preferred'
    map.set(cellKey(day, start), {
      day,
      start,
      end,
      status,
      reason_code: status === 'unavailable' ? (cell?.reason_code ?? null) : null,
      reason: status === 'unavailable' ? (cell?.reason ?? null) : null,
    })
  }
  return map
}

/**
 * A saved week laid on the grid as it is drawn now. A week saved under other
 * scheduling rules (an hour-long step, before the grid went to half hours)
 * would otherwise show only the first half of each closed hour as closed.
 * Each step takes what the saved week says of the time it covers: closed if
 * any closed time touches it, else preferred if a preferred time does. What
 * no longer falls on a taught day, inside the day or outside a break is
 * counted, and left out.
 *
 * @returns {{ map: Map, dropped: number }}
 */
export function fitToGrid(map, grid) {
  const fitted = new Map()
  const byDay = new Map()
  for (const cell of map.values()) {
    if (!byDay.has(cell.day)) byDay.set(cell.day, [])
    byDay.get(cell.day).push({ ...cell, from: toMinutes(cell.start), to: toMinutes(cell.end) })
  }
  const used = new Set()
  for (const day of grid.days) {
    const cells = byDay.get(day) ?? []
    for (const slot of grid.openSlots) {
      const from = toMinutes(slot.start)
      const to = toMinutes(slot.end)
      const touching = cells.filter((cell) => cell.from < to && cell.to > from)
      if (!touching.length) continue
      touching.forEach((cell) => used.add(cellKey(cell.day, cell.start)))
      const closed = touching.find((cell) => cell.status === 'unavailable')
      const chosen = closed ?? touching[0]
      fitted.set(cellKey(day, slot.start), {
        day,
        start: slot.start,
        end: slot.end,
        status: chosen.status,
        reason_code: closed ? (closed.reason_code ?? null) : null,
        reason: closed ? (closed.reason ?? null) : null,
      })
    }
  }
  return { map: fitted, dropped: [...map.keys()].filter((key) => !used.has(key)).length }
}

export function stateAt(map, day, start) {
  return map.get(cellKey(day, start))?.status ?? 'open'
}

/**
 * One step set to a state: open removes it; closed carries the reason given.
 * Changes the map it is handed (the caller works on a copy).
 */
export function paint(map, day, slot, state, reason = null) {
  const key = cellKey(day, slot.start)
  if (state === 'open') {
    map.delete(key)
    return
  }
  const closed = state === 'unavailable'
  const before = map.get(key)
  map.set(key, {
    day,
    start: slot.start,
    end: slot.end,
    status: state,
    // A closed step keeps the reason it had unless a new one is given.
    reason_code: closed
      ? (reason?.code ?? (before?.status === 'unavailable' ? before.reason_code : null))
      : null,
    reason: closed
      ? (reason?.text ?? (before?.status === 'unavailable' ? before.reason : null))
      : null,
  })
}

/** The week as the API takes it, in week order. */
export function toCellList(map) {
  return [...map.values()]
    .sort(
      (a, b) =>
        DAYS.indexOf(a.day) - DAYS.indexOf(b.day) || toMinutes(a.start) - toMinutes(b.start),
    )
    .map(({ day, start, end, status, reason_code, reason }) => ({
      day,
      start,
      end,
      status,
      reason_code: status === 'unavailable' ? reason_code || null : null,
      reason: status === 'unavailable' ? String(reason ?? '').trim() || null : null,
    }))
}

/** The week and the note as text, to tell whether anything changed. */
export function snapshot(map, notes) {
  return JSON.stringify({ cells: toCellList(map), notes: String(notes ?? '').trim() })
}

/* ---- Closed times, and why -------------------------------------------------------------- */

/**
 * The closed steps run together: one block for each stretch of a day closed
 * for the same reason, so a reason is given once for the stretch.
 */
export function closedBlocks(map, grid) {
  const blocks = []
  for (const day of grid.days) {
    let current = null
    for (const slot of grid.slots) {
      const cell = map.get(cellKey(day, slot.start))
      const closed = cell?.status === 'unavailable'
      const same =
        current &&
        closed &&
        slot.index === current.lastIndex + 1 &&
        (cell.reason_code ?? null) === current.reason_code &&
        (cell.reason ?? null) === current.reason
      if (same) {
        current.end = slot.end
        current.lastIndex = slot.index
        current.keys.push(cellKey(day, slot.start))
        current.minutes += slot.minutes
        continue
      }
      if (current) blocks.push(current)
      current = closed
        ? {
            id: cellKey(day, slot.start),
            day,
            start: slot.start,
            end: slot.end,
            lastIndex: slot.index,
            keys: [cellKey(day, slot.start)],
            minutes: slot.minutes,
            reason_code: cell.reason_code ?? null,
            reason: cell.reason ?? null,
          }
        : null
    }
    if (current) blocks.push(current)
  }
  return blocks
}

/** A reason given to every step of a block (changes the map it is handed). */
export function giveReason(map, block, code, text) {
  for (const key of block.keys) {
    const cell = map.get(key)
    if (cell?.status !== 'unavailable') continue
    map.set(key, {
      ...cell,
      reason_code: code || null,
      reason: String(text ?? '').slice(0, LIMITS.reason) || null,
    })
  }
}

/* ---- What the week adds up to ---------------------------------------------------------- */

/**
 * The hours a lecture can be placed in, those preferred and those closed,
 * set against what the teacher teaches this term and their agreed minimum.
 */
export function summarize(map, grid, load = null) {
  const days = new Set(grid.days)
  const open = new Set(grid.openSlots.map((slot) => slot.start))
  let preferred = 0
  let closed = 0
  let unexplained = 0
  for (const cell of map.values()) {
    if (!days.has(cell.day) || !open.has(cell.start)) continue
    const minutes = toMinutes(cell.end) - toMinutes(cell.start)
    if (cell.status === 'unavailable') {
      closed += minutes
      if (!cell.reason_code && !String(cell.reason ?? '').trim()) unexplained += minutes
    } else {
      preferred += minutes
    }
  }
  const openMinutes = Math.max(0, grid.weekMinutes - closed)
  const loadHours = Number(load?.hours) || 0
  const minHours = Number(load?.min_hours) || 0
  return {
    weekHours: hoursOf(grid.weekMinutes),
    openHours: hoursOf(openMinutes),
    preferredHours: hoursOf(preferred),
    closedHours: hoursOf(closed),
    unexplainedHours: hoursOf(unexplained),
    loadHours,
    minHours,
    maxHours: Number(load?.max_hours) || 0,
    sections: Number(load?.sections) || 0,
    // Fewer open hours than the hours taught this term: no timetable can hold them.
    short: loadHours > 0 && openMinutes / 60 < loadHours,
    tight: loadHours > 0 && openMinutes / 60 >= loadHours && openMinutes / 60 < loadHours * 1.5,
    underMin: minHours > 0 && openMinutes / 60 < minHours,
  }
}

/**
 * What stops the week being saved: cells the grid cannot hold (a week saved
 * under older rules — a day no longer taught, a break moved). Each with its
 * own reason.
 */
export function issues(map, grid) {
  const found = []
  const dayValues = new Set(grid.days)
  const openStarts = new Set(grid.openSlots.map((slot) => slot.start))
  const blockedStarts = new Set(grid.slots.filter((slot) => slot.blocked).map((slot) => slot.start))
  const cells = [...map.values()]
  if (cells.some((cell) => !dayValues.has(cell.day))) found.push({ code: 'notAStudyDay' })
  if (cells.some((cell) => blockedStarts.has(cell.start))) found.push({ code: 'onBreak' })
  if (cells.some((cell) => !openStarts.has(cell.start) && !blockedStarts.has(cell.start))) {
    found.push({ code: 'outsideDay', values: { from: grid.dayStart, to: grid.dayEnd } })
  }
  return found
}

/** What is worth a word but does not stop the week being saved. */
export function warnings(summary) {
  const found = []
  if (summary.short) {
    found.push({ code: 'short', values: { open: summary.openHours, load: summary.loadHours } })
  } else if (summary.tight) {
    found.push({ code: 'tight', values: { open: summary.openHours, load: summary.loadHours } })
  }
  if (summary.underMin) {
    found.push({ code: 'underMin', values: { open: summary.openHours, min: summary.minHours } })
  }
  if (summary.unexplainedHours > 0) {
    found.push({ code: 'unexplained', values: { hours: summary.unexplainedHours } })
  }
  return found
}

/* ---- Refusals --------------------------------------------------------------------------------- */

const CELL_CODES = [
  'day_unknown',
  'time_backwards',
  'outside_day',
  'not_study_day',
  'status_unknown',
  'overlaps',
  'on_break',
  'reason_unknown',
]

/** Why the server refused the week, as a key the page says in its own words. */
export function saveErrorKey(error) {
  const code = error?.code || error?.data?.code || ''
  if (code === 'GEN_WINDOW_CLOSED') return `${KEY}.errors.windowClosed`
  if (code === 'AVL_TERM_CLOSED') return `${KEY}.errors.termClosed`
  if (code === 'AVL_TERM_NOT_COLLECTING') return `${KEY}.errors.notCollecting`

  const status = Number(error?.status)
  if (!Number.isFinite(status) || status === 0) return `${KEY}.errors.offline`
  if (status === 403) return `${KEY}.errors.forbidden`
  if (status === 422) {
    const first = Object.values(error?.data?.errors ?? {})
      .flat()
      .find((value) => CELL_CODES.includes(value))
    return first ? `${KEY}.errors.server.${first}` : `${KEY}.errors.invalid`
  }
  return `${KEY}.errors.saveFailed`
}

/** The cells a 422 named, by their key on the grid, from what was sent. */
export function refusedCells(error, sent) {
  const keys = new Set()
  for (const field of Object.keys(error?.status === 422 ? (error.data?.errors ?? {}) : {})) {
    const match = /^cells\.(\d+)\./.exec(field)
    const cell = match ? sent[Number(match[1])] : null
    if (cell) keys.add(cellKey(cell.day, cell.start))
  }
  return keys
}

export function issueKey(issue) {
  return `${KEY}.issues.${issue.code}`
}
