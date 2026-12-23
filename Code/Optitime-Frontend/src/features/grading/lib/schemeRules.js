/**
 * What a grading scheme may be, and the scale it makes.
 *
 * A letter is given by where it starts ("B from 80"); where it ends follows
 * from the next one up, so 0 to 100 is covered with no gap and no overlap.
 * Whether it passes follows from the pass mark, which has to be where a letter
 * starts. The special codes (W, I, P, NP, FA, EX) are reached by no mark, and
 * are given their meaning directly. The checks are the server's, so a mistake
 * is said where it is made.
 */
import { number } from '@/lib/formats'

export const MAX_NAME = 100
export const MAX_WORDS = 50
export const MAX_LETTERS = 20
export const MAX_CODES = 12
/** What a code says of the student who has it. */
export const MEANINGS = ['is_passing', 'counts_in_gpa', 'counts_as_earned']
const LETTER = /^[A-Z][A-Z+-]{0,2}$/

const isNumber = (value) =>
  value !== '' && value !== null && value !== undefined && Number.isFinite(Number(value))
const round = (value) => Math.round(value * 100) / 100

/** Points as a transcript writes them: 4.00, 3.75. */
export const points = (value) => (isNumber(value) ? Number(value).toFixed(2) : '—')

export const lettersOf = (scheme) => scheme.items.filter((item) => !item.is_special)
export const codesOf = (scheme) => scheme.items.filter((item) => item.is_special)

/**
 * The scale some letters make, highest first: where each starts and ends,
 * whether it passes, and how far up the passing ones it is (0 to 1), for its
 * colour. A letter that has no start yet is left out.
 *
 * @param {Array<{ letter: string, min_mark: any, grade_points: any }>} letters
 * @param {number|string} passMark
 */
export function scaleOf(letters, passMark) {
  const rows = letters
    .filter((row) => isNumber(row.min_mark))
    .map((row) => ({ ...row, from: Number(row.min_mark) }))
    .sort((a, b) => b.from - a.from)
  const passing = rows.filter((row) => row.from >= Number(passMark)).length
  return rows.map((row, index) => ({
    ...row,
    to: index ? round(rows[index - 1].from - 0.01) : 100,
    /** Where the next one starts: the width it takes of the hundred. */
    until: index ? rows[index - 1].from : 100,
    passes: index < passing,
    share: passing > 1 ? Math.max(0, 1 - index / (passing - 1)) : 1,
  }))
}

/** The letter a mark earns on a scale. */
export const letterAt = (scale, mark) => scale.find((row) => Number(mark) >= row.from) ?? null

/** A letter's colour: the red of a fail, or from the seal's bronze at the pass mark up to green. */
export const toneOf = (row) =>
  row.passes
    ? `color-mix(in oklab, var(--ot-success) ${Math.round(row.share * 100)}%, var(--ot-seal))`
    : 'var(--ot-danger)'

/* ---- The draft an editor holds ---------------------------------------------------------- */

let serial = 0
const row = (item) => ({
  key: `s${(serial += 1)}`,
  letter: item.letter ?? '',
  description_ar: item.description_ar ?? '',
  description_en: item.description_en ?? '',
  grade_points: item.grade_points ?? '',
})

export const letterRow = (item = {}) => ({ ...row(item), min_mark: item.min_mark ?? '' })
export const codeRow = (item = {}) => ({
  ...row(item),
  ...Object.fromEntries(MEANINGS.map((meaning) => [meaning, Boolean(item[meaning])])),
})

export const draftOf = (scheme) => ({
  name_ar: scheme.name_ar,
  name_en: scheme.name_en,
  max_points: scheme.max_points,
  pass_mark: scheme.pass_mark,
  letters: lettersOf(scheme).map(letterRow),
  codes: codesOf(scheme).map(codeRow),
})

/**
 * What is wrong with a draft, as reasons by field: `letters.2.min_mark`,
 * `codes.0.letter`, `pass_mark`.
 */
export function problemsOf(draft) {
  const found = {}
  const put = (field, reason) => (found[field] ??= reason)
  for (const name of ['name_ar', 'name_en']) if (!draft[name].trim()) put(name, 'required')
  const most = Number(draft.max_points)
  if (!isNumber(draft.max_points) || most < 1 || most > 9.99) put('max_points', 'maxPoints')

  const seen = new Set()
  const checkLetter = (letter, field) => {
    if (!letter) put(field, 'required')
    else if (!LETTER.test(letter)) put(field, 'letterFormat')
    else if (seen.has(letter)) put(field, 'duplicate')
    seen.add(letter)
  }
  draft.letters.forEach((row, index) => {
    const at = `letters.${index}`
    checkLetter(row.letter, `${at}.letter`)
    if (!isNumber(row.min_mark)) put(`${at}.min_mark`, 'required')
    else if (Number(row.min_mark) > 100) put(`${at}.min_mark`, 'markRange')
    if (!isNumber(row.grade_points)) put(`${at}.grade_points`, 'required')
    else if (Number(row.grade_points) > most) put(`${at}.grade_points`, 'pointsRange')
  })
  draft.codes.forEach((row, index) => {
    const at = `codes.${index}`
    checkLetter(row.letter, `${at}.letter`)
    if (row.counts_in_gpa && !isNumber(row.grade_points)) {
      put(`${at}.grade_points`, 'required_in_gpa')
    }
  })
  if (draft.letters.length < 2) put('letters', 'too_few_letters')

  // As a whole: no two start together, fewer marks never earn more points,
  // the lowest starts from nought, and passing starts where a letter does.
  const ordered = draft.letters
    .map((row, index) => ({ ...row, index }))
    .filter((row) => isNumber(row.min_mark))
    .sort((a, b) => Number(b.min_mark) - Number(a.min_mark))
  ordered.forEach((row, at) => {
    const above = ordered[at - 1]
    if (!above) return
    if (Number(row.min_mark) === Number(above.min_mark)) {
      put(`letters.${row.index}.min_mark`, 'duplicate_start')
    } else if (Number(row.grade_points) > Number(above.grade_points)) {
      put(`letters.${row.index}.grade_points`, 'points_order')
    }
  })
  const lowest = ordered.at(-1)
  if (lowest && Number(lowest.min_mark)) put(`letters.${lowest.index}.min_mark`, 'lowest_not_zero')
  if (!ordered.some((row) => Number(row.min_mark) === Number(draft.pass_mark))) {
    put('pass_mark', 'inside_letter')
  }
  return found
}

const words = (value) => String(value).trim() || null
const figure = (value) => (isNumber(value) ? Number(value) : null)

/** The draft as the API takes it: the letters, then the codes. */
export function bodyOf(draft) {
  const item = (row) => ({
    letter: row.letter,
    grade_points: figure(row.grade_points),
    description_ar: words(row.description_ar),
    description_en: words(row.description_en),
  })
  return {
    name_ar: draft.name_ar.trim(),
    name_en: draft.name_en.trim(),
    max_points: Number(draft.max_points),
    pass_mark: Number(draft.pass_mark),
    items: [
      ...draft.letters.map((row) => ({
        ...item(row),
        min_mark: Number(row.min_mark),
        is_special: false,
      })),
      ...draft.codes.map((row) => ({
        ...item(row),
        ...Object.fromEntries(MEANINGS.map((meaning) => [meaning, row[meaning]])),
        is_special: true,
      })),
    ],
  }
}

/** "95 – 100": a letter's marks. */
export const marksOf = (row) => `${number(row.from)} – ${number(row.to)}`
