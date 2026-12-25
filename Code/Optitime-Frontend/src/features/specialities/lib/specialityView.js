/**
 * A speciality as its page reads it: who holds it, where they teach, and
 * whether it is offered to new teachers. Deleting one takes its teachers with
 * it unless they are moved, so every row leads with the people on it.
 */
import { compareCodes } from '@/lib/formats'
import { folded, localName, text } from '@/lib/names'
import { answering, choicesFrom } from '@/lib/narrowing'

/** How it opens and what it can be narrowed by, for the page's address; `open` is the one whose details are. */
export const START = { q: '', state: '', college: '', open: '' }

/**
 * Where a speciality stands: in use; offered with nobody under it; switched
 * off while teachers still stand under it; switched off and empty.
 */
export const STATES = ['staffed', 'empty', 'stranded', 'retired']

/** The colour each state is said in. */
export const STATE_LOOKS = {
  staffed: 'is-success',
  empty: 'is-seal',
  stranded: 'is-danger',
  retired: 'is-plain',
}

/** A teacher filed under no department, or of no rank. */
export const NONE = 'none'

function stateOf(isActive, teachers) {
  if (!isActive) return teachers ? 'stranded' : 'retired'
  return teachers ? 'staffed' : 'empty'
}

/**
 * @param {any} row a speciality of `GET /admin/specializations/register`
 * @param {{ locale: string, places: Map<string, any> }} world
 */
export function specialityOf(row, { locale, places }) {
  const teachers = row.instructors_count
  const where = row.departments.map((one) => ({ ...one, ...(places.get(one.id) ?? {}) }))
  return {
    id: row.id,
    row,
    code: text(row.code),
    name: localName(row, locale),
    alt: text(locale === 'ar' ? row.name_en : row.name_ar),
    words: folded([row.code, row.name_ar, row.name_en].join(' ')),
    isActive: row.is_active,
    state: stateOf(row.is_active, teachers),
    teachers,
    off: teachers - row.active_instructors_count,
    sections: row.sections_count,
    lectures: row.lectures_count,
    /** The departments its teachers are in, the most first: `{ id, count, departmentName, facultyId, facultyName }`. */
    where,
    colleges: [...new Set(where.map((one) => one.facultyId).filter(Boolean))],
    ranks: row.ranks.map((one) => ({ key: one.key || NONE, count: one.count })),
  }
}

const TESTS = {
  state: (view, state) => view.state === state,
  college: (view, id) => view.colleges.includes(id),
}

export const chosen = (views, shown, apart) => answering(views, shown, TESTS, apart)

/** The choices of a narrowing under the filter button, each with how many it would show. */
export const choicesOf = (key, values, views, shown) =>
  choicesFrom(values, chosen(views, shown, [key]), TESTS[key])

/** A heading's colour: those offered, then those switched off. */
const TINTS = { on: 'var(--ot-success)', off: 'var(--ot-border-strong)' }

/**
 * Those offered to new teachers, then those switched off, each by name.
 *
 * @returns {Array<{ key: 'on'|'off', tint: string, rows: any[], teachers: number }>}
 */
export function grouped(visible, locale) {
  const order = (a, b) => a.name.localeCompare(b.name, locale) || compareCodes(a.code, b.code)
  return ['on', 'off']
    .map((key) => ({
      key,
      tint: TINTS[key],
      rows: visible.filter((view) => view.isActive === (key === 'on')).sort(order),
    }))
    .filter((group) => group.rows.length)
    .map((group) => ({
      ...group,
      teachers: group.rows.reduce((sum, view) => sum + view.teachers, 0),
    }))
}

/** Where its teachers could be moved: another speciality still offered. */
export const movesTo = (views, from) =>
  views
    .filter((view) => view.id !== from && view.isActive)
    .sort((a, b) => a.name.localeCompare(b.name))
