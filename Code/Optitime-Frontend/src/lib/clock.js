/**
 * Times of the day and dates as the server writes them: "08:30", and
 * "2026-10-05" for a day of the reader's own calendar, never moved by the
 * time zone.
 */

const two = (number) => String(number).padStart(2, '0')

// The times of a day already read: a week has a few dozen, asked for hundreds of thousands of times.
const READ = new Map()

/** "08:30" as minutes from midnight; NaN for anything else. */
export function toMinutes(time) {
  let minutes = READ.get(time)
  if (minutes === undefined) {
    const [, h, m] = /^\s*(\d{1,2}):(\d{2})/.exec(`${time ?? ''}`) ?? []
    minutes = h === undefined || Number(h) > 24 || Number(m) > 59 ? NaN : Number(h) * 60 + Number(m)
    READ.set(time, minutes)
  }
  return minutes
}

/** Minutes from midnight back to "08:30". */
export function toTime(minutes) {
  const safe = Math.max(0, Math.round(Number(minutes) || 0))
  return `${two(Math.floor(safe / 60))}:${two(safe % 60)}`
}

/** Minutes as hours, to one digit after the point. */
export const hoursOf = (minutes) => Math.round(((Number(minutes) || 0) / 60) * 10) / 10

/** A date as "2026-10-05". */
export const toYmd = (date = new Date()) =>
  `${date.getFullYear()}-${two(date.getMonth() + 1)}-${two(date.getDate())}`

/** "2026-10-05" as the start of that day here; null for anything else. */
export function fromYmd(value) {
  const [, y, m, d] = /^(\d{4})-(\d{2})-(\d{2})/.exec(`${value ?? ''}`) ?? []
  return y === undefined ? null : new Date(Number(y), Number(m) - 1, Number(d))
}

/** The date so many days after another, or before it; '' for anything but a date. */
export function addDays(ymd, days) {
  const date = fromYmd(ymd)
  if (!date) return ''
  date.setDate(date.getDate() + days)
  return toYmd(date)
}

/** The Saturday that opens a date's week. */
export function weekStartOf(ymd) {
  const date = fromYmd(ymd)
  return date ? addDays(ymd, -((date.getDay() + 1) % 7)) : ''
}

/** How many days there are from one date to another, both counted; 0 when they are not in order. */
export function daysFromTo(from, to) {
  const days = Math.round((fromYmd(to) - fromYmd(from)) / 86400000) + 1
  return from && to && days > 0 ? days : 0
}

/** A moment as a `datetime-local` field holds it, which is in the reader's own time; '' for none. */
export function toLocalInput(iso) {
  const date = iso ? new Date(iso) : null
  if (!date || Number.isNaN(date.getTime())) return ''
  return `${toYmd(date)}T${two(date.getHours())}:${two(date.getMinutes())}`
}

/** What such a field holds as the moment it means; '' for anything unreadable. */
export function fromLocalInput(value) {
  const date = fromYmd(value)
  const minutes = toMinutes(`${value ?? ''}`.slice(11))
  if (!date || Number.isNaN(minutes)) return ''
  date.setMinutes(minutes)
  return date.toISOString()
}
