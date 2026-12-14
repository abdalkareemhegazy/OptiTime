import i18n from '@/i18n'
import { fromYmd } from '@/lib/clock'

/**
 * How the interface writes numbers, dates and lists: in Arabic with the months'
 * Syrian names, and in Latin digits everywhere.
 *
 * Each formatter is made once for a language and a way of writing: making one
 * costs hundreds of times what using it does, and a table writes thousands.
 */

const TAGS = { ar: 'ar-SY-u-nu-latn', en: 'en-GB' }
const made = new Map()

function formatter(Kind, locale, options) {
  const tag = TAGS[locale === 'en' ? 'en' : 'ar']
  const key = `${Kind.name} ${tag} ${options ? JSON.stringify(options) : ''}`
  if (!made.has(key)) made.set(key, new Kind(tag, options))
  return made.get(key)
}

/** @param {string} locale the interface's language, `ar` or `en` */
export const numberFormat = (locale, options) => formatter(Intl.NumberFormat, locale, options)
export const dateFormat = (locale, options) => formatter(Intl.DateTimeFormat, locale, options)
export const relativeFormat = (locale, options) =>
  formatter(Intl.RelativeTimeFormat, locale, options)
export const listFormat = (locale, options) => formatter(Intl.ListFormat, locale, options)
/** The order of names, with the numbers in them in theirs. */
export const collatorFor = (locale) => formatter(Intl.Collator, locale, { numeric: true })

/** Codes and numbers in the order people read them: CS9 before CS10. */
export const compareCodes = collatorFor('en').compare

/* ---- What the pages write most --------------------------------------------------------
   In the interface's language, unless they are told another. */

const now = () => i18n.global.locale.value

/** A number; `digits` is the most it keeps after the point. */
export const number = (value, digits) =>
  numberFormat(now(), digits === undefined ? undefined : { maximumFractionDigits: digits }).format(
    Number(value) || 0,
  )

/** A space a line does not break at. */
export const KEPT = '\u00a0'

/** The parts of a time of day: a line may break before them, never among them. */
const TIME = new Set(['hour', 'minute', 'dayPeriod'])

/**
 * A date written so a line breaks only where a reader pauses, after the day's
 * name and before the time: a day keeps its month («6 كانون الأول»), a month
 * its two words, and a time its «في» and its «ص», so none falls alone onto the
 * next line.
 */
export function together(format, date) {
  const parts = format.formatToParts(date)
  const time = parts.findIndex((part) => TIME.has(part.type))
  return parts
    .map(({ type, value }, at) => {
      if (type === 'literal' && parts[at - 1]?.type === 'weekday') return value
      const kept = value.replaceAll(' ', KEPT)
      return type === 'literal' && at === time - 1 ? kept.replace(KEPT, ' ') : kept
    })
    .join('')
}

/** A fact this short stays on one line: it fits the narrowest column one is said in. */
const SHORT_FACT = 20

/**
 * Facts said one after another, «8 كانون الأول · يوم واحد · لا امتحانات»: a dot
 * ends its line and never begins the next, a short fact keeps its words
 * together and a long one its first two, so «لا» or "Not" does not part from
 * what it stops. Empty ones are left out.
 */
export function factLine(parts) {
  return parts
    .filter(Boolean)
    .map(String)
    .map((fact) =>
      fact.length > SHORT_FACT ? fact.replace(' ', KEPT) : fact.replaceAll(' ', KEPT),
    )
    .join(`${KEPT}· `)
}

/** Kept as it is written inside Arabic words: a number to call, a code, hours. */
export const inOrder = (value) => (value ? `\u2066${value}\u2069` : '')

/** Somebody's own words among the interface's, whichever language they wrote them in: their full stop stays at their end. */
export const asWritten = (value) => (value ? `\u2068${value}\u2069` : '')

/** «08:00–10:00»; nothing when its start is not known. */
export const hourSpan = (start, end) =>
  start ? inOrder([start, end].filter(Boolean).join('–')) : ''

/**
 * "الأحد، 28 أيلول": a day as a reader says it, from "2026-09-28" or a date;
 * with its year where nothing around it gives one, «1 أيلول 2026».
 */
export function sayDate(value, locale = now(), { weekday = true, year = false } = {}) {
  const date = value instanceof Date ? value : fromYmd(value)
  if (!date) return ''
  return together(
    dateFormat(locale, {
      ...(weekday ? { weekday: 'long' } : {}),
      day: 'numeric',
      month: 'long',
      ...(year ? { year: 'numeric' } : {}),
    }),
    date,
  )
}

/** A way of writing a moment; '' for none, and for what is not one. */
const moment =
  (options) =>
  (value, locale = now()) => {
    const date = value ? new Date(value) : null
    return date && !Number.isNaN(date.getTime()) ? together(dateFormat(locale, options), date) : ''
  }

export const longDate = moment({ day: 'numeric', month: 'long', year: 'numeric' })
export const shortDate = moment({ day: 'numeric', month: 'short', year: 'numeric' })
export const mediumDate = moment({ dateStyle: 'medium' })
export const dateTime = moment({ dateStyle: 'medium', timeStyle: 'short' })
/** Among dates written in words: «16 تشرين الثاني 2026 في 1:00 م». */
export const longDateTime = moment({ dateStyle: 'long', timeStyle: 'short' })
export const shortDateTime = moment({
  day: 'numeric',
  month: 'short',
  hour: '2-digit',
  minute: '2-digit',
})
