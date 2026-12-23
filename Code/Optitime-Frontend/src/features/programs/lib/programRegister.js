/** The programmes' register: which are shown, under their colleges, and the departments that have none. */
import { DEGREES } from '@/features/programs/lib/programRules'
import { answering, tally } from '@/lib/narrowing'
import { folded, localName } from '@/lib/names'

/** How it opens and what it can be narrowed by, for the page's address; `open` is the programme whose details are. */
export const START = { q: '', college: '', state: '', reason: '', degree: '', open: '' }

/** A department that awards nothing: not a programme's lack, but the page's. */
export const NO_PROGRAM = 'noProgram'

const TESTS = {
  college: (view, id) => view.facultyId === id,
  state: (view, state) => view.state === state,
  reason: (view, key) => view.lacks.includes(key),
  degree: (view, degree) => view.degree === degree,
}

export const chosen = (views, shown, apart) => answering(views, shown, TESTS, apart)

/** The degrees there are, each with how many programmes choosing it would show. */
export function degreesIn(views, shown) {
  const count = tally(chosen(views, shown, ['degree']), (view) => view.degree)
  return DEGREES.filter((degree) => views.some((view) => view.degree === degree)).map((value) => ({
    value,
    count: count(value),
  }))
}

/** The departments in use that award nothing yet, with the college each is in. */
export function bareDepartments(views, faculties) {
  const awarding = new Set(views.map((view) => view.departmentId))
  return faculties
    .filter((faculty) => faculty.is_active)
    .flatMap((faculty) =>
      faculty.departments
        .filter((department) => department.is_active && !awarding.has(department.id))
        .map((department) => ({
          ...department,
          facultyId: faculty.id,
          words: folded([department.code, department.name_ar, department.name_en].join(' ')),
        })),
    )
}

/**
 * The programmes under their colleges, in the colleges' order, each with its
 * departments that award none: those are shown while nothing but the college
 * or words narrows the page, or when they are what is asked for.
 *
 * @returns {Array<{ key: string, title: string, tint: string, rows: any[], bare: any[], students: number }>}
 */
export function grouped(visible, bare, faculties, shown, locale) {
  const asksRows = shown.state || shown.degree || (shown.reason && shown.reason !== NO_PROGRAM)
  const shownBare = asksRows
    ? []
    : answering(bare, shown, { college: (department, id) => department.facultyId === id })
  return faculties
    .map((faculty) => {
      const rows = visible.filter((view) => view.facultyId === faculty.id)
      return {
        key: faculty.id,
        title: localName(faculty, locale),
        tint: faculty.color || 'var(--ot-border-strong)',
        rows,
        bare: shownBare.filter((department) => department.facultyId === faculty.id),
        students: rows.reduce((sum, view) => sum + view.students, 0),
      }
    })
    .filter((group) => group.rows.length || group.bare.length)
}
