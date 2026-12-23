/**
 * The years and terms as their page reads them: each term where it stands
 * against today and in its phases, under the year it belongs to.
 */
import { decorateSemester } from '@/features/semesters/lib/semesterCalendar'
import { SEMESTER_STATUSES } from '@/lib/semesters'
import { folded } from '@/lib/names'
import { answering, choicesFrom } from '@/lib/narrowing'

/**
 * How it opens and what it can be narrowed by, for the page's address:
 * `open` is the term beside the table, `year` the year.
 */
export const START = { q: '', state: '', phase: '', open: '', year: '' }

/** Where a term stands against today. */
export const STATES = ['running', 'upcoming', 'finished']

/** The colour a term's mark is said in: the current one, where it stands against today, or no days yet. */
export const TERM_LOOKS = {
  current: 'is-brand',
  running: 'is-success',
  upcoming: 'is-info',
  finished: 'is-plain',
  undated: 'is-warning',
}

/** The heading of terms filed under no year. */
const NO_YEAR = 'none'

/**
 * @param {any} row a term of `GET /semesters/register`
 * @param {{ today: string, codeById: Map<string, string>, locale: string }} world
 */
export function termOf(row, world) {
  const view = decorateSemester(row, world)
  return {
    ...view,
    words: folded([view.code, view.nameAr, view.nameEn, view.academicYear].join(' ')),
  }
}

const TESTS = {
  state: (view, state) => view.phase === state,
  phase: (view, phase) => view.status === phase,
}

export const chosen = (views, shown, apart) => answering(views, shown, TESTS, apart)

/** The phases as choices under the filter button, each with how many choosing it would show. */
export const phaseChoices = (views, shown) =>
  choicesFrom(SEMESTER_STATUSES, chosen(views, shown, ['phase']), TESTS.phase)

/** The holidays that start within a year's days. */
export const holidaysIn = (year, holidays) =>
  holidays.filter((one) => one.starts_on >= year.starts_on && one.starts_on <= year.ends_on)

/** A heading's colour: the current year's, then the others'. */
const TINTS = { current: 'var(--ot-brand-500)', other: 'var(--ot-border-strong)' }

/**
 * The terms under their years, the newest year first and its terms in order.
 * Every year is a heading, an empty one too, since that is where its first
 * term is added; while the register is narrowed, only those with a term
 * shown. Terms in no year come last.
 */
export function grouped(visible, years, holidays, { narrowed }) {
  const order = (a, b) => a.start.localeCompare(b.start) || a.code.localeCompare(b.code)
  const groups = [...years]
    .sort((a, b) => b.starts_on.localeCompare(a.starts_on))
    .map((year) => ({
      key: year.id,
      year,
      tint: TINTS[year.is_current ? 'current' : 'other'],
      holidays: holidaysIn(year, holidays).length,
      rows: visible.filter((view) => view.yearId === year.id).sort(order),
    }))
    .filter((group) => !narrowed || group.rows.length)
  const known = new Set(years.map((year) => year.id))
  const loose = visible.filter((view) => !known.has(view.yearId)).sort(order)
  if (loose.length)
    groups.push({ key: NO_YEAR, year: null, tint: TINTS.other, holidays: 0, rows: loose })
  return groups
}
