/**
 * Which weeks of its term a lecture is held in (Phase 6, step 6): every week,
 * or every other week — the odd weeks or the even ones, counted from the week
 * classes start, a week running Saturday to Friday. A holiday does not shift
 * the count: the weeks alternate as the calendar does. The server counts them
 * the same way (App\Support\Scheduling\WeekPattern).
 *
 * Two lectures can only meet in a week both are held, so an odd-week lab and
 * an even-week lab may share a room, a teacher or a section at the same hour.
 */

export const WEEK_PATTERNS = ['every', 'odd', 'even']

/** A known pattern; every week for anything else (a lecture saved before patterns existed). */
export function normalizeWeeks(value) {
  const pattern = `${value ?? ''}`.trim().toLowerCase()
  return WEEK_PATTERNS.includes(pattern) ? pattern : 'every'
}

/** Whether two lectures are ever held in the same week. */
export function weeksOverlap(a, b) {
  const left = normalizeWeeks(a)
  const right = normalizeWeeks(b)
  return left === 'every' || right === 'every' || left === right
}

/** Whether a lecture is held every other week rather than every week. */
function alternates(value) {
  return normalizeWeeks(value) !== 'every'
}

/** How much of a week a lecture counts for, on average: half when it alternates. */
export function weeklyShare(value) {
  return alternates(value) ? 0.5 : 1
}

function ymdToDate(value) {
  const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(`${value || ''}`)
  return match ? new Date(Date.UTC(Number(match[1]), Number(match[2]) - 1, Number(match[3]))) : null
}

/** The Saturday a week starts on, as a UTC date. */
function weekStart(date) {
  return new Date(date.getTime() - ((date.getUTCDay() + 1) % 7) * 86400000)
}

/**
 * The week of its term a date falls in: 1 for the week classes start in,
 * 0 for the one before.
 *
 * @param {{ classes_start_date?: string, start_date?: string }|null} term
 * @param {string|Date} date YYYY-MM-DD or a local date
 */
export function weekOfTerm(term, date) {
  const opens = ymdToDate(term?.classes_start_date || term?.start_date)
  const day =
    date instanceof Date
      ? new Date(Date.UTC(date.getFullYear(), date.getMonth(), date.getDate()))
      : ymdToDate(date)
  if (!opens || !day) return 1
  const days = Math.round((weekStart(day) - weekStart(opens)) / 86400000)
  return Math.floor(days / 7) + 1
}

/** Whether a lecture of this pattern is held on a date of its term. */
export function heldOn(pattern, term, date) {
  const weeks = normalizeWeeks(pattern)
  if (weeks === 'every') return true
  const week = weekOfTerm(term, date)
  return weeks === 'odd' ? week % 2 === 1 : week % 2 === 0
}
