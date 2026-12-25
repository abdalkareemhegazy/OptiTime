/** The register: which courses are shown, in what order, under their departments. */
import { CATEGORIES, GRADING_MODES } from '@/features/courses/lib/courseRules'
import { compareCodes } from '@/lib/formats'
import { answering, choicesFrom, numbersIn } from '@/lib/narrowing'

export const STATES = ['ready', 'blocked', 'notOffered', 'archived']

/**
 * How the register opens, and what it can be narrowed by: all texts, for the
 * page's address. `open` is the course whose details are open; `edit`, the
 * part of its file another page sent somebody here to change.
 */
export const START = {
  q: '',
  college: '',
  department: '',
  state: '',
  reason: '',
  level: '',
  category: '',
  credits: '',
  grading: '',
  syllabus: '',
  sort: 'code',
  open: '',
  edit: '',
}
export const LAYOUT = ['sort', 'open', 'edit']

/** One narrowing each, true where the course stays. */
const TESTS = {
  college: (view, id) => view.facultyId === id,
  department: (view, id) => view.departmentId === id,
  reason: (view, key) => view.blockers.some((blocker) => blocker.key === key),
  level: (view, year) => (year === 'none' ? view.level === null : view.level === Number(year)),
  category: (view, key) => view.category === key,
  credits: (view, hours) => view.creditHours === Number(hours),
  grading: (view, mode) => view.gradingMode === mode,
  syllabus: (view, which) => (which === 'with') === view.topicsCount > 0,
}

/** What each narrowing under the filter button offers, of the courses there are. */
const FACETS = {
  level: (views) => [
    ...numbersIn(views, (view) => view.level),
    ...(views.some((view) => view.level === null) ? ['none'] : []),
  ],
  category: () => CATEGORIES,
  credits: (views) => numbersIn(views, (view) => view.creditHours),
  grading: () => GRADING_MODES,
  syllabus: () => ['with', 'without'],
}

export const FACET_KEYS = Object.keys(FACETS)

/**
 * The courses that answer what is asked. Archived ones show only when asked
 * for: they are out of use, and every other view leaves them out.
 *
 * @param {Array<any>} views
 * @param {typeof START} shown
 * @param {string[]} [apart] the narrowings left out (see `answering`)
 */
export function chosen(views, shown, apart = []) {
  const state = apart.includes('state') ? 'any' : shown.state
  return answering(
    views.filter((view) => state === 'any' || (state ? view.state === state : !view.archived)),
    shown,
    TESTS,
    apart,
  )
}

/** The choices of one facet, each with how many courses it would show. */
export const choicesOf = (facet, views, shown) =>
  choicesFrom(
    FACETS[facet](views.filter((view) => !view.archived)),
    chosen(views, shown, [facet]),
    TESTS[facet],
  )

const SORTERS = {
  code: (a, b) => compareCodes(a.code, b.code),
  name: (a, b) => a.name.localeCompare(b.name),
  credits: (a, b) => b.creditHours - a.creditHours,
  sections: (a, b) => b.sectionsCount - a.sectionsCount,
}

export const SORTS = Object.keys(SORTERS)

/**
 * The courses under their departments, in the colleges' order. `first` is any
 * of a department's courses, for what they share.
 *
 * @returns {Array<{ key: string, first: any, rows: Array<any>, offered: number }>}
 */
export function grouped(views, sort) {
  const groups = new Map()
  for (const view of [...views].sort((a, b) => SORTERS[sort](a, b) || SORTERS.code(a, b))) {
    const key = view.departmentId
    if (!groups.has(key)) groups.set(key, { key, first: view, rows: [], offered: 0 })
    const group = groups.get(key)
    group.rows.push(view)
    group.offered += view.offered ? 1 : 0
  }
  return [...groups.values()].sort((a, b) => a.first.order - b.first.order)
}
