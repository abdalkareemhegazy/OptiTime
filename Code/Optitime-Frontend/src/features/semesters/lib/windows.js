/**
 * A semester's time windows, as the screens show them: how each kind looks,
 * where a new one of it usually sits, and the local time a window starts and
 * ends at. The kinds themselves, their names and whom they concern, come from
 * the server (`window_kinds`), the ones academic affairs added with the
 * system's own.
 *
 * Times travel as ISO strings in UTC. A `datetime-local` input speaks the
 * reader's own time without a zone, so it is converted both ways here, and
 * nowhere else.
 */
import { dateFormat, together } from '@/lib/formats'
import { addDays, daysFromTo, toLocalInput, toYmd } from '@/lib/clock'

/** The system's own kinds by their look; one academic affairs added wears the plain one. */
export const WINDOW_LOOK = {
  availability: { icon: 'bi bi-calendar2-heart', tone: '#7c3aed' },
  timetabling: { icon: 'bi bi-grid-3x3-gap', tone: '#0d9488' },
  advising: { icon: 'bi bi-chat-square-heart', tone: '#0891b2' },
  registration: { icon: 'bi bi-person-plus', tone: '#0284c7' },
  add_drop: { icon: 'bi bi-arrow-left-right', tone: '#2563eb' },
  withdrawal: { icon: 'bi bi-box-arrow-left', tone: '#64748b' },
  evaluation: { icon: 'bi bi-star-half', tone: '#ca8a04' },
  grade_entry: { icon: 'bi bi-journal-check', tone: '#059669' },
  grade_appeal: { icon: 'bi bi-flag', tone: '#dc2626' },
  graduation_application: { icon: 'bi bi-mortarboard', tone: '#9333ea' },
}

export function windowLook(type) {
  return WINDOW_LOOK[type] ?? { icon: 'bi bi-clock', tone: '#64748b' }
}

/** A moment as the reader says it: «الأحد، 28 أيلول في 09:00 ص». */
export function sayMoment(iso, locale, { withTime = true } = {}) {
  const date = iso ? new Date(iso) : null
  if (!date || Number.isNaN(date.getTime())) return ''
  return together(
    dateFormat(locale, {
      weekday: 'long',
      day: 'numeric',
      month: 'long',
      ...(withTime ? { hour: '2-digit', minute: '2-digit' } : {}),
    }),
    date,
  )
}

/** Where a window stands at `now`: suspended, upcoming, open or closed. */
export function windowState(window, now = new Date()) {
  if (!window?.is_active) return 'suspended'
  const start = new Date(window.starts_at)
  const end = new Date(window.ends_at)
  if (now < start) return 'upcoming'
  if (now < end) return 'open'
  return 'closed'
}

/** The day a moment falls on, from its midnight here. */
const dayOf = (date) => new Date(date.getFullYear(), date.getMonth(), date.getDate())

/**
 * Days of the calendar from today to the day of `iso`, for "closes in 3 days":
 * 0 on the day itself, whatever its hour, and 1 the day before.
 */
export function daysUntil(iso, now = new Date()) {
  const date = iso ? new Date(iso) : null
  if (!date || Number.isNaN(date.getTime())) return null
  return Math.max(0, Math.round((dayOf(date) - dayOf(now)) / 86400000))
}

/* ---- A suggested window for each kind, placed against the term ------------------- */

/**
 * Where each kind of window usually sits in a term, as [from, to] days
 * counted from an anchor of the term: availability and advising before it
 * starts, the timetable built between availability and registration,
 * registration just before, add and drop in the first week of
 * classes, withdrawal until three weeks before they end, evaluation in their
 * last fortnight, mark entry across an exam period and a week after, appeals
 * the week after the finals, graduation applications in the first month; a
 * kind academic affairs added, the fortnight before the term.
 */
const PLACES = {
  availability: ['start', -35, 'start', -21],
  timetabling: ['start', -28, 'start', -15],
  advising: ['start', -21, 'start', -8],
  registration: ['start', -14, 'start', -1],
  add_drop: ['classes_start', 0, 'classes_start', 6],
  withdrawal: ['classes_start', 7, 'classes_end', -21],
  evaluation: ['classes_end', -14, 'classes_end', 0],
  grade_entry: ['exams_start', 0, 'exams_end', 7],
  grade_appeal: ['exams_end', 8, 'exams_end', 15],
  graduation_application: ['classes_start', 0, 'classes_start', 30],
}

/**
 * A window of `type` for this semester, as datetime-local values: from 08:00
 * on its first day to 23:59 on its last.
 *
 * Marks are entered after every exam period, not only the finals, so a new
 * mark-entry window is put around the first period that has none yet. Where
 * its work already has a window on those days, it moves to the days after.
 *
 * @param {{ start_date, end_date, classes_start_date, classes_end_date, exams_start_date, exams_end_date, exam_periods? }} semester
 * @param {Array<{ type, starts_at, ends_at }>} [windows] the term's windows so far
 */
export function suggestWindow(type, semester, windows = []) {
  const period = type === 'grade_entry' ? periodWithoutMarks(semester, windows) : null
  const anchors = {
    start: semester?.start_date,
    classes_start: semester?.classes_start_date || semester?.start_date,
    classes_end: semester?.classes_end_date || semester?.end_date,
    exams_start:
      period?.starts_on ||
      semester?.exams_start_date ||
      semester?.classes_end_date ||
      semester?.end_date,
    exams_end: period?.ends_on || semester?.exams_end_date || semester?.end_date,
  }
  const [fromAnchor, fromDays, toAnchor, toDays] = PLACES[type] ?? ['start', -14, 'start', -1]
  let from = addDays(anchors[fromAnchor], fromDays)
  let to = addDays(anchors[toAnchor], toDays)
  if (!from || !to) return { starts: '', ends: '' }
  if (to < from) to = from
  const length = daysFromTo(from, to)
  // Its usual place already past, in a term under way: as long, from tomorrow.
  const today = toYmd()
  if (to < today) {
    from = addDays(today, 1)
    to = addDays(from, length - 1)
  }
  // Days its work already has a window on: as long, from the day after that window.
  const day = (iso) => toLocalInput(iso).slice(0, 10)
  const own = windows
    .filter((row) => row.type === type)
    .sort((a, b) => a.starts_at.localeCompare(b.starts_at))
  for (const row of own) {
    if (day(row.starts_at) <= to && day(row.ends_at) >= from) {
      from = addDays(day(row.ends_at), 1)
      to = addDays(from, length - 1)
    }
  }
  return { starts: `${from}T08:00`, ends: `${to}T23:59` }
}

/** The first exam period no mark-entry window covers yet; the last one when all are covered. */
function periodWithoutMarks(semester, windows) {
  const periods = [...(semester?.exam_periods ?? [])]
    .filter((period) => period.starts_on && period.ends_on)
    .sort((a, b) => a.starts_on.localeCompare(b.starts_on))
  if (!periods.length) return null
  const day = (iso) => toLocalInput(iso).slice(0, 10)
  const covered = (period) =>
    windows.some(
      (row) =>
        row.type === 'grade_entry' &&
        day(row.starts_at) <= period.ends_on &&
        day(row.ends_at) >= period.starts_on,
    )
  return periods.find((period) => !covered(period)) ?? periods[periods.length - 1]
}
