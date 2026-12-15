import i18n from '@/i18n'

/**
 * What people, places and things are called. The server sends both names of
 * everything (`name_ar` and `name_en`; a person's Arabic one is `name`), and
 * the one shown follows the interface's language, the other standing in for a
 * name that was never written.
 */

const now = () => i18n.global.locale.value

/** A value as words: trimmed, and '' for nothing. */
export const text = (value) => String(value ?? '').trim()

/** The name of a person or a thing; a thing with none is called by its code. */
export function localName(thing, locale = now()) {
  if (!thing) return ''
  const ar = text(thing.name_ar || thing.nameAr || thing.name || thing.full_name)
  const en = text(thing.name_en || thing.nameEn)
  return (locale === 'en' ? en || ar : ar || en) || text(thing.code)
}

/** Anything else kept in both languages: a `title`, a `summary`, an `address`. */
export function localText(thing, field, locale = now()) {
  const ar = text(thing?.[`${field}_ar`])
  const en = text(thing?.[`${field}_en`])
  return locale === 'en' ? en || ar : ar || en
}

// What is said before a person's name, and would otherwise become their initials.
const TITLES = /^(?:(?:أ\.?\s*د|د|أ|م|Dr|Prof|Eng|Mr|Mrs|Ms)\.?\s+)+/i

/** Two letters for a name, its titles and the Arabic article left out: «د. تامر الحلاق» gives «تح». */
export function initialsOf(name) {
  const words = text(name)
    .replace(TITLES, '')
    .split(/\s+/)
    .filter(Boolean)
    .map((word) => word.replace(/^ال(?=..)/, ''))
  if (!words.length) return '?'
  const letters =
    words.length === 1 ? [...words[0]].slice(0, 2) : [[...words[0]][0], [...words[1]][0]]
  return letters.join('').toUpperCase()
}

/** Words as a search compares them: no case, no Arabic marks, and one form of each letter. */
export const folded = (value) =>
  text(value)
    .toLowerCase()
    .normalize('NFKD')
    .replace(/\p{M}|\u0640/gu, '')
    .replace(/ى/g, 'ي')
    .replace(/ة/g, 'ه')

/** A code as the server keeps it: capitals, and no spaces. */
export const codeText = (value) => text(value).toUpperCase().replace(/\s+/g, '')
