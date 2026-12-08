/**
 * Dates for a teacher's requests: which sittings of a lecture are still to
 * come, and what a date means in the week.
 *
 * An apology used to ask for any date and then refuse it for falling on the
 * wrong weekday. The dates it can be for are known — every coming sitting of
 * that lecture until the end of term — so they are offered instead.
 */

const WEEKDAYS = ['sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat']

/** A local calendar date as YYYY-MM-DD, never shifted by the time zone. */
export function toYmd(date) {
  const y = date.getFullYear()
  const m = String(date.getMonth() + 1).padStart(2, '0')
  const d = String(date.getDate()).padStart(2, '0')
  return `${y}-${m}-${d}`
}

/** YYYY-MM-DD as a local date at midnight, or null. */
export function fromYmd(value) {
  const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(`${value || ''}`)
  if (!match) return null
  const date = new Date(Number(match[1]), Number(match[2]) - 1, Number(match[3]))
  return Number.isNaN(date.getTime()) ? null : date
}

/** Which day of the week a date falls on, as the timetable names days. */
export function weekdayOf(value) {
  const date = value instanceof Date ? value : fromYmd(value)
  return date ? WEEKDAYS[date.getDay()] : ''
}

/** The first date a request may be for: tomorrow — today is an absence, not a request. */
export function firstRequestDate(now = new Date()) {
  const tomorrow = new Date(now.getFullYear(), now.getMonth(), now.getDate() + 1)
  return toYmd(tomorrow)
}

/**
 * Every coming date a lecture on this weekday meets, from tomorrow to the end
 * of term.
 *
 * @param {string} day            'sun' … 'sat'
 * @param {{ start_date?: string, end_date?: string }|null} semester
 * @param {{ now?: Date, limit?: number }} [options]
 * @returns {string[]} YYYY-MM-DD
 */
export function comingSittings(day, semester, { now = new Date(), limit = 20 } = {}) {
  const target = WEEKDAYS.indexOf(day)
  if (target < 0) return []

  let cursor = fromYmd(firstRequestDate(now))
  const termStart = fromYmd(semester?.start_date)
  if (termStart && termStart > cursor) cursor = termStart
  const termEnd = fromYmd(semester?.end_date)

  // Forward to the first date on the lecture's weekday.
  cursor = new Date(
    cursor.getFullYear(),
    cursor.getMonth(),
    cursor.getDate() + ((target - cursor.getDay() + 7) % 7),
  )

  const out = []
  // A term with no end date still offers the next few weeks rather than none.
  const hardStop =
    termEnd ?? new Date(cursor.getFullYear(), cursor.getMonth(), cursor.getDate() + 7 * 8)
  while (cursor <= hardStop && out.length < limit) {
    out.push(toYmd(cursor))
    cursor = new Date(cursor.getFullYear(), cursor.getMonth(), cursor.getDate() + 7)
  }
  return out
}

/** "الأحد 28 أيلول" — a date as a reader says it, in the page's language. */
export function sayDate(value, locale, { weekday = true } = {}) {
  const date = value instanceof Date ? value : fromYmd(value)
  if (!date) return ''
  const tag = locale === 'ar' ? 'ar-SY-u-nu-latn' : 'en-GB'
  return new Intl.DateTimeFormat(tag, {
    ...(weekday ? { weekday: 'long' } : {}),
    day: 'numeric',
    month: 'long',
  }).format(date)
}

/** Minutes since midnight for "HH:MM", or NaN. */
export function clockMinutes(value) {
  const match = /^(\d{1,2}):(\d{2})/.exec(`${value || ''}`)
  return match ? Number(match[1]) * 60 + Number(match[2]) : NaN
}

/** "HH:MM" for minutes since midnight. */
export function clockOf(minutes) {
  const safe = Math.max(0, Math.round(minutes))
  return `${String(Math.floor(safe / 60)).padStart(2, '0')}:${String(safe % 60).padStart(2, '0')}`
}
