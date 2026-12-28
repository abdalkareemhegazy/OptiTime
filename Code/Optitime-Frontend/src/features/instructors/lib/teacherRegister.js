/** The teachers' register: which are shown, under their departments. */
import { answering, choicesFrom } from '@/lib/narrowing'
import { localName } from '@/lib/names'

/** How it opens and what it can be narrowed by, for the page's address; `open` is the teacher whose details are. */
export const START = {
  q: '',
  college: '',
  department: '',
  state: '',
  reason: '',
  specialization: '',
  rank: '',
  record: '',
  open: '',
}

/** A teacher of no department, or of no rank: filed apart. */
export const NONE = 'none'

/** Whether all a teacher's record is in: what may be lacked is the server's to say. */
export const RECORDS = ['incomplete', 'complete']

const TESTS = {
  college: (view, id) => view.facultyId === id,
  department: (view, id) => (view.departmentId || NONE) === id,
  state: (view, state) => view.state === state,
  reason: (view, key) => view.lacks.includes(key),
  specialization: (view, id) => view.specializationId === id,
  rank: (view, key) => (view.rank || NONE) === key,
  record: (view, key) => (view.missing.length ? 'incomplete' : 'complete') === key,
}

export const chosen = (views, shown, apart) => answering(views, shown, TESTS, apart)

/** The choices of a narrowing under the filter button, each with how many it would show. */
export const choicesOf = (key, values, views, shown) =>
  choicesFrom(values, chosen(views, shown, [key]), TESTS[key])

/**
 * The teachers under their departments, the colleges' order kept, each
 * heading with its college's colour and how many hours its teachers carry.
 *
 * @returns {Array<{ key: string, title: string, sub: string, tint: string, rows: any[], hours: number }>}
 */
export function grouped(visible, faculties, locale, apart) {
  const groups = faculties.flatMap((faculty) =>
    faculty.departments.map((department) => ({
      key: department.id,
      title: localName(department, locale),
      sub: localName(faculty, locale),
      tint: faculty.color || 'var(--ot-border-strong)',
      rows: visible.filter((view) => view.departmentId === department.id),
    })),
  )
  const filed = new Set(groups.map((group) => group.key))
  const loose = visible.filter((view) => !filed.has(view.departmentId))
  if (loose.length)
    groups.push({ key: NONE, title: apart, sub: '', tint: 'var(--ot-border-strong)', rows: loose })
  return groups
    .filter((group) => group.rows.length)
    .map((group) => ({ ...group, hours: group.rows.reduce((sum, view) => sum + view.hours, 0) }))
}
