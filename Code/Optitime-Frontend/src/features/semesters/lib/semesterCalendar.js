/**
 * The academic calendar, as this page reasons about it.
 *
 * One semester at a time is the current one: course offerings, the timetable
 * board, teaching loads and the weekly screens all read "the active semester",
 * so a second one switched on leaves them disagreeing about which term they are
 * in. And a semester holds its offerings, its timetables, every lecture in them
 * and the marks on those lectures, all of which the database deletes along with
 * it — so each row leads with what stands inside it.
 */

/** Codes are identifiers; the server trims them and keeps up to 50 characters. */
export const CODE_PATTERN = /^.{1,50}$/u
export const MAX_NAME_LENGTH = 150
export const MAX_YEAR_LABEL_LENGTH = 20
/** A term longer than two years is a typing slip, as on the server. */
export const MAX_DAYS = 730
const DAY_MS = 86400000

function text(value) {
  return String(value ?? '').trim()
}

/** 'YYYY-MM-DD' → a UTC midnight date, so day arithmetic never drifts by a timezone. */
export function toDay(value) {
  const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(text(value))
  if (!match) return null
  const date = new Date(Date.UTC(Number(match[1]), Number(match[2]) - 1, Number(match[3])))
  return Number.isNaN(date.getTime()) ? null : date
}

export function daysBetween(from, to) {
  const start = toDay(from)
  const end = toDay(to)
  if (!start || !end) return 0
  return Math.round((end.getTime() - start.getTime()) / DAY_MS)
}

/**
 * Where a term sits against today: still to come, running, or over. A row with
 * no dates at all is "undated" and cannot be placed on the calendar.
 */
export function phaseOf({ start, end, today }) {
  const from = toDay(start)
  const to = toDay(end)
  const now = toDay(today)
  if (!from || !to || !now) return 'undated'
  if (now.getTime() < from.getTime()) return 'upcoming'
  if (now.getTime() > to.getTime()) return 'finished'
  return 'running'
}

/** Everything a card, the editor header and the delete dialog show. */
export function decorateSemester(row, { today, codeById = new Map() } = {}) {
  const start = text(row?.start_date).slice(0, 10)
  const end = text(row?.end_date).slice(0, 10)
  const isCurrent = row?.is_active === true
  const phase = phaseOf({ start, end, today })

  // Inclusive of both end days: a term that starts and ends today lasts a day.
  const days = start && end ? daysBetween(start, end) + 1 : 0
  const elapsed =
    phase === 'finished' ? days : phase === 'running' ? daysBetween(start, today) + 1 : 0
  const remaining = Math.max(0, days - elapsed)

  const offerings = Number(row?.offerings_count) || 0
  const plans = Number(row?.plans_count) || 0
  const lectures = Number(row?.lectures_count) || 0
  const jobs = Number(row?.jobs_count) || 0
  const overlaps = Array.isArray(row?.overlaps) ? row.overlaps : []

  const hasContent = offerings + plans + lectures + jobs > 0

  return {
    id: row?.id ?? '',
    row,
    code: text(row?.code),
    name: text(row?.name),
    academicYear: text(row?.academic_year),
    start,
    end,
    isCurrent,
    phase,
    // The badge a card wears: being the current term outranks where it sits.
    state: isCurrent ? 'current' : phase,
    days,
    elapsed,
    remaining,
    percent: days ? Math.min(100, Math.max(0, Math.round((elapsed / days) * 100))) : 0,
    weeks: days ? Math.round(days / 7) : 0,

    offerings,
    activeOfferings: Number(row?.active_offerings_count) || 0,
    plans,
    publishedPlans: Number(row?.published_plans_count) || 0,
    lectures,
    graded: Number(row?.graded_count) || 0,
    jobs,
    hasContent,

    overlaps,
    overlapCodes: overlaps.map((id) => codeById.get(id)).filter(Boolean),
    // The current term is never deleted, and neither is one holding anything.
    deleteBlocked: isCurrent || hasContent,
    // Worth saying out loud: the term everything is planned in is already over,
    // or has not started, or nothing has been offered in it yet.
    currentEnded: isCurrent && phase === 'finished',
    currentNotStarted: isCurrent && phase === 'upcoming',
    currentEmpty: isCurrent && offerings === 0,
  }
}

const SORTERS = {
  start: (a, b) => b.start.localeCompare(a.start) || a.code.localeCompare(b.code),
  oldest: (a, b) => a.start.localeCompare(b.start) || a.code.localeCompare(b.code),
  code: (a, b) => a.code.localeCompare(b.code, undefined, { numeric: true }),
  name: (a, b) => a.name.localeCompare(b.name) || a.code.localeCompare(b.code),
  content: (a, b) =>
    b.lectures - a.lectures || b.offerings - a.offerings || a.code.localeCompare(b.code),
}

/**
 * @param {{ query?: string, state?: string, sort?: string }} options
 *   state: all | current | running | upcoming | finished
 */
export function filterSemesters(views, { query = '', state = 'all', sort = 'start' } = {}) {
  const needle = query.trim().toLowerCase()

  const result = views.filter((view) => {
    if (state === 'current' && !view.isCurrent) return false
    if (state !== 'all' && state !== 'current' && view.phase !== state) return false
    if (!needle) return true
    return [view.code, view.name, view.academicYear].some((value) =>
      String(value || '')
        .toLowerCase()
        .includes(needle),
    )
  })

  return result.sort(SORTERS[sort] || SORTERS.start)
}

export function calendarTotals(views) {
  return views.reduce(
    (totals, view) => ({
      all: totals.all + 1,
      current: totals.current + (view.isCurrent ? 1 : 0),
      running: totals.running + (view.phase === 'running' ? 1 : 0),
      upcoming: totals.upcoming + (view.phase === 'upcoming' ? 1 : 0),
      finished: totals.finished + (view.phase === 'finished' ? 1 : 0),
      offerings: totals.offerings + view.offerings,
      lectures: totals.lectures + view.lectures,
      overlapping: totals.overlapping + (view.overlaps.length ? 1 : 0),
    }),
    {
      all: 0,
      current: 0,
      running: 0,
      upcoming: 0,
      finished: 0,
      offerings: 0,
      lectures: 0,
      overlapping: 0,
    },
  )
}

/** The current term, which every other screen works inside. */
export function currentSemester(views) {
  return views.find((view) => view.isCurrent) ?? null
}
