/**
 * "1.4 MB" / "1.4 ميغابايت" for a byte count, in the interface language.
 * Uses the browser's unit formatting, so the unit name is translated too.
 */
const UNITS = ['byte', 'kilobyte', 'megabyte', 'gigabyte', 'terabyte']

export function formatBytes(bytes, locale = 'ar') {
  const value = Number(bytes)
  if (!Number.isFinite(value) || value < 0) return ''
  let size = value
  let unit = 0
  while (size >= 1024 && unit < UNITS.length - 1) {
    size /= 1024
    unit += 1
  }
  const tag = locale === 'ar' ? 'ar-EG-u-nu-latn' : 'en-GB'
  try {
    return new Intl.NumberFormat(tag, {
      style: 'unit',
      unit: UNITS[unit],
      unitDisplay: 'short',
      maximumFractionDigits: unit === 0 ? 0 : 1,
    }).format(size)
  } catch {
    return `${size.toFixed(unit === 0 ? 0 : 1)} ${['B', 'KB', 'MB', 'GB', 'TB'][unit]}`
  }
}

/** A date and time in the interface language ("22 Sep 2026, 14:05"). */
export function formatDateTime(value, locale = 'ar') {
  if (!value) return ''
  const date = new Date(value)
  if (Number.isNaN(date.getTime())) return ''
  return new Intl.DateTimeFormat(locale === 'ar' ? 'ar-EG-u-nu-latn' : 'en-GB', {
    dateStyle: 'medium',
    timeStyle: 'short',
  }).format(date)
}
