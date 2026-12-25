/** The plans' register: which are shown, under their programmes, and the programmes that have none to show. */
import { answering } from '@/lib/narrowing'

/** How it opens and what it can be narrowed by, for the page's address. */
export const START = { q: '', college: '', department: '', state: '', reason: '' }

const PLACES = {
  college: (one, id) => one.facultyId === id,
  department: (one, id) => one.departmentId === id,
}
const TESTS = {
  ...PLACES,
  state: (view, state) => view.state === state,
  reason: (view, key) => (key === 'uncovered' ? view.program.uncovered : view[key]),
}

export const chosen = (views, shown, apart) => answering(views, shown, TESTS, apart)

/**
 * The plans under their programmes, each programme with its college's
 * colour. One with no plan to show stands too, for one to be made, while
 * nothing but where it is and words narrows the page, or when it is the one
 * asked for.
 */
export function grouped(visible, programs, shown) {
  const asksRows = shown.state || (shown.reason && shown.reason !== 'uncovered')
  const asked = shown.reason === 'uncovered' ? programs.filter((one) => one.uncovered) : programs
  const bare = asksRows ? [] : answering(asked, shown, PLACES)
  return programs
    .map((program) => ({
      program,
      rows: visible.filter((view) => view.program?.id === program.id),
      bare: bare.includes(program),
    }))
    .filter((group) => group.rows.length || group.bare)
}
