/**
 * "5 minutes ago" / "منذ 5 دقائق" for a timestamp, in the interface language.
 * Falls back to a short date for anything older than a week.
 */
const UNITS = [
  ['year', 365 * 24 * 3600],
  ['month', 30 * 24 * 3600],
  ['week', 7 * 24 * 3600],
  ['day', 24 * 3600],
  ['hour', 3600],
  ['minute', 60],
  ['second', 1],
]

export function relativeTime(value, locale = 'ar') {
  const date = value instanceof Date ? value : new Date(value)
  if (Number.isNaN(date.getTime())) return ''

  const tag = locale === 'ar' ? 'ar-EG-u-nu-latn' : 'en-GB'
  const seconds = Math.round((date.getTime() - Date.now()) / 1000)
  const abs = Math.abs(seconds)

  if (abs > 7 * 24 * 3600) {
    return new Intl.DateTimeFormat(tag, { day: 'numeric', month: 'short', year: 'numeric' }).format(
      date,
    )
  }

  const formatter = new Intl.RelativeTimeFormat(tag, { numeric: 'auto' })
  for (const [unit, size] of UNITS) {
    if (abs >= size || unit === 'second') {
      return formatter.format(Math.round(seconds / size), unit)
    }
  }
  return ''
}
