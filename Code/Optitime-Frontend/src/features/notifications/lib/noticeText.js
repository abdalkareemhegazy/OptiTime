/** What a notice's payload is read with, whatever the notice is of. */
import { dateFormat, together } from '@/lib/formats'

export function asObject(value) {
  return value && typeof value === 'object' && !Array.isArray(value) ? value : {}
}

export function asText(value) {
  return value === null || value === undefined ? '' : String(value).trim()
}

const FSI = String.fromCharCode(0x2068) // FIRST STRONG ISOLATE
const PDI = String.fromCharCode(0x2069) // POP DIRECTIONAL ISOLATE

/** The value keeps its own direction inside any sentence. */
export function isolate(value) {
  const text = asText(value)
  return text ? `${FSI}${text}${PDI}` : ''
}

/** Payloads may carry an Arabic variant as "<key>_ar"; each language prefers its own. */
export function localized(payload, key, locale) {
  const plain = asText(payload[key])
  const arabic = asText(payload[`${key}_ar`])
  return locale === 'ar' ? arabic || plain : plain || arabic
}

/** A day of the calendar, the same wherever the reader is; a line does not break in it. */
export function calendarDate(value, locale) {
  const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(asText(value))
  if (!match) return asText(value)
  const date = new Date(Date.UTC(Number(match[1]), Number(match[2]) - 1, Number(match[3])))
  return together(
    dateFormat(locale, { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' }),
    date,
  )
}

export function listOf(values, locale) {
  return values.filter(Boolean).join(locale === 'ar' ? '، ' : ', ')
}
