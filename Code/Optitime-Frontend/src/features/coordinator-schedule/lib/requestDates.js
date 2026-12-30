/**
 * Dates for a teacher's requests: which sittings of a lecture are still to
 * come, and what a date means in the week.
 *
 * An apology used to ask for any date and then refuse it for falling on the
 * wrong weekday. The dates it can be for are known — every coming sitting of
 * that lecture until the end of term — so they are offered instead.
 */

import { heldOn } from '@/features/coordinator-schedule/lib/weekPattern'
import { fromYmd, toYmd } from '@/lib/clock'

const WEEKDAYS = ['sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat']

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

/** The first and last day lectures meet: the teaching weeks, or the whole term without them. */
export function teachingSpan(semester) {
  return {
    start: semester?.classes_start_date || semester?.start_date || '',
    end: semester?.classes_end_date || semester?.end_date || '',
  }
}

/** The holiday on this day that stops classes, if any (the term's holidays travel with it). */
export function holidayOn(value, semester) {
  const day = value instanceof Date ? toYmd(value) : `${value || ''}`
  if (!day) return null
  return (
    (semester?.holidays ?? []).find(
      (holiday) =>
        holiday.affects_classes !== false && holiday.starts_on <= day && holiday.ends_on >= day,
    ) ?? null
  )
}

/** The exam period that pauses teaching on this day, if any (the term's periods travel with it). */
export function examPauseOn(value, semester) {
  const day = value instanceof Date ? toYmd(value) : `${value || ''}`
  if (!day) return null
  return (
    (semester?.exam_periods ?? []).find(
      (period) => period.suspends_classes && period.starts_on <= day && period.ends_on >= day,
    ) ?? null
  )
}

/**
 * Every coming date a lecture on this weekday meets, from tomorrow to the end
 * of the teaching weeks, leaving out the days classes are off and the days an
 * exam period pauses them — and, for a lecture held every other week, the
 * weeks it is not held (Phase 6, step 6).
 *
 * @param {string} day            'sun' … 'sat'
 * @param {{ start_date?: string, end_date?: string, classes_start_date?: string, classes_end_date?: string, holidays?: object[] }|null} semester
 * @param {{ now?: Date, limit?: number, weeks?: string }} [options]
 * @returns {string[]} YYYY-MM-DD
 */
export function comingSittings(
  day,
  semester,
  { now = new Date(), limit = 20, weeks = 'every' } = {},
) {
  const target = WEEKDAYS.indexOf(day)
  if (target < 0) return []

  const span = teachingSpan(semester)
  let cursor = fromYmd(firstRequestDate(now))
  const termStart = fromYmd(span.start)
  if (termStart && termStart > cursor) cursor = termStart
  const termEnd = fromYmd(span.end)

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
    // No lecture meets on a day classes are off, so there is nothing to ask off.
    if (
      !holidayOn(cursor, semester) &&
      !examPauseOn(cursor, semester) &&
      heldOn(weeks, semester, cursor)
    ) {
      out.push(toYmd(cursor))
    }
    cursor = new Date(cursor.getFullYear(), cursor.getMonth(), cursor.getDate() + 7)
  }
  return out
}
