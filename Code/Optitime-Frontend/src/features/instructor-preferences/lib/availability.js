/**
 * When a teacher can be scheduled, and what stops a grid from being saved.
 *
 * A slot is in one of three states, and the absence of a cell is itself an
 * answer: nothing said means the generator may place a lecture there. Only the
 * two spoken states are stored, which is why an empty grid and a grid full of
 * "free" look the same to the server.
 *
 * The old page validated a draft by returning null from any of roughly a dozen
 * branches, and showed one sentence for all of them — a teacher could not tell
 * whether they had exceeded their hours, closed too much of a day, or strayed
 * outside the teaching window. Every rule here answers with its own reason.
 */

const KEY = 'pages.instructorSelfAvailability'

/** Nothing said, wanted, or ruled out. */
export const STATES = Object.freeze(['free', 'preferred', 'unavailable'])

export const DAYS = Object.freeze(['sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat'])

/** Clicking a slot walks it round the three states. */
export function nextState(state) {
  if (state === 'free') return 'preferred'
  if (state === 'preferred') return 'unavailable'
  return 'free'
}

export function toMinutes(value) {
  const match = /^(\d{1,2}):(\d{2})$/.exec(String(value ?? '').trim())
  if (!match) return NaN
  const hours = Number(match[1])
  const minutes = Number(match[2])
  if (hours > 23 || minutes > 59) return NaN
  return hours * 60 + minutes
}

export function toTime(minutes) {
  const safe = Math.max(0, Math.round(minutes))
  return `${String(Math.floor(safe / 60)).padStart(2, '0')}:${String(safe % 60).padStart(2, '0')}`
}

function overlaps(startA, endA, startB, endB) {
  return startA < endB && endA > startB
}

/**
 * The week the scheduling rules make: the days that are taught, and the times
 * of one day a lecture may start at, with the breaks marked.
 *
 * A cell is one step of the grid, not one lecture: lectures have no standard
 * length any more, so a teacher marks the parts of the day they are free
 * rather than the lectures they would take.
 */
export function buildGrid(context) {
  const from = toMinutes(context?.day_start ?? '08:00')
  const to = toMinutes(context?.day_end ?? '16:00')
  const slot = Number(context?.step_minutes) || 30
  const gap = Math.max(0, Number(context?.gap_minutes) || 0)

  const days = (Array.isArray(context?.study_days) ? context.study_days : [])
    .filter((item) => item?.enabled && DAYS.includes(item.value))
    .map((item) => item.value)

  const breaks = (Array.isArray(context?.break_times) ? context.break_times : [])
    .filter((item) => item?.enabled)
    .map((item) => [toMinutes(item.start), toMinutes(item.end)])
    .filter(([start, end]) => Number.isFinite(start) && Number.isFinite(end) && end > start)

  const slots = []
  if (Number.isFinite(from) && Number.isFinite(to) && slot > 0) {
    for (let start = from; start + slot <= to; start += slot + gap) {
      const end = start + slot
      slots.push({
        start: toTime(start),
        end: toTime(end),
        blocked: breaks.some(([breakStart, breakEnd]) =>
          overlaps(start, end, breakStart, breakEnd),
        ),
      })
    }
  }

  return {
    days: DAYS.filter((day) => days.includes(day)),
    slots,
    openSlots: slots.filter((item) => !item.blocked),
    stepMinutes: slot,
    maxDailyLectures: Number(context?.max_daily_lectures) || 0,
    dayStart: context?.day_start ?? '08:00',
    dayEnd: context?.day_end ?? '16:00',
  }
}

/** The saved cells, keyed so the grid can look one up in a step. */
export function toCellMap(cells) {
  const map = new Map()
  for (const cell of Array.isArray(cells) ? cells : []) {
    const day = String(cell?.day ?? cell?.day_value ?? '').trim()
    const start = String(cell?.start ?? cell?.start_time ?? '').slice(0, 5)
    const end = String(cell?.end ?? cell?.end_time ?? '').slice(0, 5)
    if (!day || !start || !end) continue
    const status =
      String(cell?.status ?? 'preferred') === 'unavailable' ? 'unavailable' : 'preferred'
    map.set(`${day}|${start}`, { day, start, end, status, id: cell?.id ? String(cell.id) : '' })
  }
  return map
}

export function stateAt(cellMap, day, start) {
  return cellMap.get(`${day}|${start}`)?.status ?? 'free'
}

/** The draft as a flat list of the two spoken states, ready to be saved. */
export function toCellList(cellMap) {
  return [...cellMap.values()].map(({ day, start, end, status, id }) => ({
    ...(id ? { id } : {}),
    day,
    start,
    end,
    status,
  }))
}

/**
 * What the week adds up to: how much is open to be scheduled, and how many
 * hours that is against the teacher's own agreed range.
 */
export function summarize(cellMap, grid, range = null) {
  const cells = [...cellMap.values()]
  const openPerWeek = grid.openSlots.length * grid.days.length
  const unavailable = cells.filter((cell) => cell.status === 'unavailable').length
  const preferred = cells.filter((cell) => cell.status === 'preferred').length
  const free = Math.max(0, openPerWeek - unavailable)
  const hours = Math.round(((free * grid.stepMinutes) / 60) * 10) / 10

  return {
    openPerWeek,
    unavailable,
    preferred,
    free,
    hours,
    range,
    under: Boolean(range) && hours < range.min,
    over: Boolean(range) && hours > range.max,
  }
}

/**
 * Everything wrong with the grid as it stands, each with its own reason.
 *
 * @returns {Array<{ code: string, values?: Record<string, unknown> }>}
 */
export function issues(cellMap, grid, range = null) {
  const found = []
  const cells = [...cellMap.values()]

  const dayValues = new Set(grid.days)
  const openStarts = new Set(grid.openSlots.map((slot) => slot.start))
  const blockedStarts = new Set(grid.slots.filter((slot) => slot.blocked).map((slot) => slot.start))

  if (cells.some((cell) => !dayValues.has(cell.day))) {
    found.push({ code: 'notAStudyDay' })
  }
  if (cells.some((cell) => blockedStarts.has(cell.start))) {
    found.push({ code: 'onBreak' })
  }
  if (cells.some((cell) => !openStarts.has(cell.start) && !blockedStarts.has(cell.start))) {
    found.push({ code: 'outsideDay', values: { from: grid.dayStart, to: grid.dayEnd } })
  }

  // The daily cap is about lectures, so it only constrains the slots a teacher
  // has actively asked for.
  if (grid.maxDailyLectures > 0) {
    const perDay = new Map()
    for (const cell of cells) {
      if (cell.status !== 'preferred') continue
      perDay.set(cell.day, (perDay.get(cell.day) ?? 0) + 1)
    }
    const worst = [...perDay.values()].reduce((most, count) => Math.max(most, count), 0)
    if (worst > grid.maxDailyLectures) {
      found.push({ code: 'tooManyPreferred', values: { max: grid.maxDailyLectures } })
    }
  }

  const totals = summarize(cellMap, grid, range)
  if (totals.under)
    found.push({ code: 'underMinHours', values: { min: range.min, hours: totals.hours } })
  if (totals.over)
    found.push({ code: 'overMaxHours', values: { max: range.max, hours: totals.hours } })

  return found
}

/** A saved grid is one with nothing wrong with it. */
export function canSave(cellMap, grid, range = null) {
  return issues(cellMap, grid, range).length === 0
}

/**
 * Why the server refused a slot, as a key the page can say in its own words.
 *
 * These are the codes the availability endpoints answer with; before they
 * existed a refusal arrived as a bare 422, or — for a slot repeating one
 * already saved — as a server error.
 */
export function saveErrorKey(error) {
  const code = error?.data?.code
  const known = [
    'day_unknown',
    'time_backwards',
    'outside_day',
    'not_study_day',
    'status_unknown',
    'duplicate',
    'overlaps',
  ]
  if (known.includes(code)) return `${KEY}.errors.server.${code}`

  const status = Number(error?.status)
  if (status === 403) return `${KEY}.errors.forbidden`
  if (status === 422) return `${KEY}.errors.invalid`
  if (!Number.isFinite(status) || status === 0) return `${KEY}.errors.offline`

  return `${KEY}.errors.saveFailed`
}

/** The sentence for one thing wrong with the grid. */
export function issueKey(issue) {
  return `${KEY}.issues.${issue.code}`
}
