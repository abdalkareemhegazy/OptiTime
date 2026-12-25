/** A pasted plan put on the board: its courses in their years, and the lines between them. */
import {
  added,
  brought,
  drawn,
  moved,
  refusal,
  stageOfLevel,
  withOther,
} from '@/features/requirements/lib/drawing'
import { codeIn, groupsIn } from '@/features/requirements/lib/pastedPlan'
import { folded } from '@/lib/names'

/** What a line said of a new course; it meets as many hours a week as it counts, unless it says. */
function knownOf({ code, name_ar, name_en, credit_hours, required_hours }) {
  const hours = required_hours || credit_hours
  return {
    code,
    name_ar,
    name_en,
    ...(credit_hours === undefined ? {} : { credit_hours }),
    ...(hours ? { required_hours: hours } : {}),
  }
}

/** Compared without its marks: "برمجة (1)" is "برمجة 1". */
const plain = (said) =>
  folded(said)
    .replace(/[^\p{L}\d]+/gu, ' ')
    .trim()
/** What a course is called by. */
const callsOf = ({ code, name_ar, name_en }) =>
  [...new Set([code, name_ar, name_en].map(plain))].filter(Boolean)

/**
 * The code of the course something is said of, by its code or its name: one of
 * the plan's or the department's first; of the other departments', what two of
 * them are called is neither's.
 */
function caller(near, far) {
  const ours = new Map()
  for (const course of near) {
    for (const call of callsOf(course)) if (!ours.has(call)) ours.set(call, course.code)
  }
  const theirs = new Map()
  for (const course of far) {
    for (const call of callsOf(course)) theirs.set(call, theirs.has(call) ? '' : course.code)
  }
  return (said) => {
    const call = plain(codeIn(said) || said)
    return ours.get(call) || theirs.get(call) || ''
  }
}

/**
 * The drawing with a plan's courses on it and the lines between them: a course
 * there is stays itself, whichever department teaches it, and the rest are
 * added.
 *
 * @param {import('./drawing').Drawing} drawing
 * @param {any[]} rows as `readPlan` gives them
 * @param {{ stage: number|null, elsewhere: any[] }} how the stage of those that
 *   say none, and the other departments' courses
 * @returns {{
 *   drawing: import('./drawing').Drawing, lines: number,
 *   courses: Array<{ row: any, id: string, how: 'new'|'here'|'theirs' }>,
 *   missing: string[], refused: Array<{ from: string, to: string, why: string }>,
 * }} `missing`, what is asked for and is no course; `refused`, the lines that
 *   cannot be drawn
 */
export function pasted(drawing, rows, { stage, elsewhere, into = '', fresh = {} }) {
  let next = drawing
  const plan = drawing.kind === 'term'
  /** Where a row says it stands: its year, or in a plan its term (of its year, when both are said). */
  const at = ({ year, term }) => {
    if (!plan) return year
    if (term && year && term <= 2) return (year - 1) * 2 + term
    return term ?? stageOfLevel(drawing, year)
  }
  const here = [...drawing.courses.values()]
  const [own, others] = [here.filter((one) => !one.external), here.filter((one) => one.external)]
  const ids = new Map([...others, ...own].map((one) => [one.code, one.id]))
  const far = new Map([...others, ...elsewhere].map((one) => [one.id, one]))
  const codeOf = caller([...rows, ...own], far.values())

  /** The course of a code: on the board, or brought onto it from the one department that has it. */
  function find(code) {
    const there = ids.has(code) ? [] : elsewhere.filter((one) => one.code === code)
    if (there.length === 1) {
      next = brought(next, there[0])
      ids.set(code, there[0].id)
    }
    return ids.get(code)
  }

  const courses = rows.map((row) => {
    const id = find(row.code)
    if (!id) {
      const made = added(next, at(row) ?? stage, { ...fresh, ...knownOf(row) })
      next = made.drawing
      ids.set(row.code, made.id)
      return { row, id: made.id, how: 'new' }
    }
    // In a plan, a course of the university joins it.
    if (plan && next.courses.get(id).external)
      next = moved(next, id, at(row) ?? stage, Infinity, into)
    if (next.courses.get(id).external) return { row, id, how: 'theirs' }
    if (at(row)) next = moved(next, id, at(row), Infinity, into)
    return { row, id, how: 'here' }
  })

  let lines = 0
  const missing = new Set()
  const refused = []
  function tie(to, cell, pen) {
    for (const group of groupsIn(cell, codeOf)) {
      // The line the others of the group stand with, drawn now or there before.
      let first
      for (const said of group) {
        const code = codeOf(said)
        const from = code && find(code)
        const why = from && refusal(next, { from, to, pen })
        if (!from) missing.add(codeIn(said) || said)
        else if (!why) {
          next = drawn(next, { from, to, pen })
          if (first) next = withOther(next, next.lines.at(-1), first)
          lines += 1
        } else if (!['there', 'self'].includes(why)) refused.push({ from, to, why })
        first ??= next.lines.find(
          (one) => one.from === from && one.to === to && one.soft === (pen === 'with'),
        )
      }
    }
  }
  for (const { row, id } of courses) {
    tie(id, row.needs, 'needs')
    tie(id, row.with, 'with')
  }
  return { drawing: next, courses, lines, missing: [...missing], refused }
}
