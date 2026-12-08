/**
 * Time helpers for the notifications UI. Intl handles Arabic plurals and
 * phrasing natively, so no relative-time strings live in the locale files.
 */

const UNITS = [
  ['year', 31_536_000],
  ['month', 2_592_000],
  ['week', 604_800],
  ['day', 86_400],
  ['hour', 3_600],
  ['minute', 60],
]

function toTime(value) {
  const time = new Date(value).getTime()
  return Number.isNaN(time) ? null : time
}

export function relativeTime(value, locale, now = Date.now()) {
  const time = toTime(value)
  if (time === null) return ''
  const diff = Math.round((time - now) / 1000)
  const rtf = new Intl.RelativeTimeFormat(locale === 'ar' ? 'ar' : 'en', { numeric: 'auto' })
  for (const [unit, seconds] of UNITS) {
    if (Math.abs(diff) >= seconds) return rtf.format(Math.round(diff / seconds), unit)
  }
  return rtf.format(0, 'second')
}

export function fullDateTime(value, locale) {
  const time = toTime(value)
  if (time === null) return ''
  return new Intl.DateTimeFormat(locale === 'ar' ? 'ar-EG-u-nu-latn' : 'en-GB', {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  }).format(time)
}

function startOfDay(time) {
  const date = new Date(time)
  date.setHours(0, 0, 0, 0)
  return date.getTime()
}

/** Buckets a timestamp into today / yesterday / week / older, by calendar day. */
export function dayGroup(value, now = Date.now()) {
  const time = toTime(value)
  if (time === null) return 'older'
  const today = startOfDay(now)
  const day = 86_400_000
  if (time >= today) return 'today'
  if (time >= today - day) return 'yesterday'
  if (time >= today - 6 * day) return 'week'
  return 'older'
}

export function isToday(value, now = Date.now()) {
  return dayGroup(value, now) === 'today'
}
