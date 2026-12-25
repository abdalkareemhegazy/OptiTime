/** The courses there are, to be put on the board: which of them are shown, and in what order. */
import { CATEGORIES } from '@/features/courses/lib/courseRules'
import { compareCodes } from '@/lib/formats'
import { folded, localName } from '@/lib/names'
import { answering, choicesFrom, numbersIn, tally } from '@/lib/narrowing'

/** What the list is asked, as it opens. */
export const START = { q: '', department: '', level: '', category: '', credits: '', sort: 'near' }

/** The other departments' courses as they are sent, each with its department. */
export function elsewhereOf({ colleges, courses }) {
  const departments = new Map(
    colleges.flatMap((college) => college.departments).map((one) => [one.id, one]),
  )
  return {
    colleges,
    courses: courses.map((one) => ({ ...one, department: departments.get(one.department_id) })),
  }
}

/**
 * A course as the list reads it: `needed` is how many courses need it, and
 * `far`, how far it is from what it is chosen for. One that is `shut` is on the
 * board and cannot be chosen: it is only shown where it stands.
 */
export const rowOf = (
  course,
  { departmentId, needed = 0, here = true, far = 0, shut = false } = {},
) => ({
  id: course.id,
  course,
  code: course.code,
  name: localName(course),
  departmentId,
  needed,
  far,
  shut,
  /** On the board already: it is moved, or a line is drawn to it where it stands. */
  here,
  level: course.level ?? null,
  category: course.category,
  credits: course.credit_hours,
  words: folded(
    `${course.code} ${course.name_ar} ${course.name_en} ${localName(course.department)}`,
  ),
})

/** One narrowing each, true where the course stays. */
const TESTS = {
  department: (row, id) => row.departmentId === id,
  level: (row, year) => String(row.level ?? 'none') === year,
  category: (row, key) => row.category === key,
  credits: (row, hours) => String(row.credits) === hours,
}

/** What each narrowing under the filter button offers, of the courses there are. */
const FACETS = {
  level: (rows) => [
    ...numbersIn(rows, (row) => row.level),
    ...(rows.some((row) => row.level === null) ? ['none'] : []),
  ],
  category: () => CATEGORIES,
  credits: (rows) => numbersIn(rows, (row) => row.credits),
}
export const FACET_KEYS = Object.keys(FACETS)

const SORTERS = {
  near: (a, b) => a.far - b.far || b.needed - a.needed,
  needed: (a, b) => b.needed - a.needed,
  code: () => 0,
  name: (a, b) => a.name.localeCompare(b.name),
  level: (a, b) => (a.level ?? Infinity) - (b.level ?? Infinity),
}
export const SORTS = Object.keys(SORTERS)

export const chosen = (rows, shown) =>
  answering(rows, shown, TESTS).sort(
    (a, b) => SORTERS[shown.sort](a, b) || compareCodes(a.code, b.code),
  )

export const choicesOf = (facet, rows, shown) =>
  choicesFrom(FACETS[facet](rows), answering(rows, shown, TESTS, [facet]), TESTS[facet])

/** How many each department has. */
export const inDepartments = (rows) => tally(rows, (row) => row.departmentId)
