/**
 * A study plan as its own page reads it: its courses on the requirements map
 * in the terms it puts them, each with its group and what the plan's report
 * found of it; its groups with the hours each holds and asks; and its terms
 * with the load of each.
 */
import { firstTermOf } from '@/features/requirements/lib/drawing'
import { mapOf } from '@/features/requirements/lib/mapData'
import { compareCodes } from '@/lib/formats'
import { localName } from '@/lib/names'

/** What the report finds of the plan as a whole, of a group, and of a course. */
export const OF_PLAN = ['empty', 'total_mismatch', 'program_total']
export const OF_GROUP = ['group_short', 'group_over']
/** Credit hours past which a term is heavy for a student: no rule, a mark for the eye. */
export const HEAVY = 21

const byPlace = (a, b) =>
  (a.stage ?? Infinity) - (b.stage ?? Infinity) || compareCodes(a.code, b.code)

/**
 * @param {Record<string, any>} answer `GET /study-plans/{id}`
 * @param {string} locale
 */
export function planMapOf(answer, locale) {
  const map = mapOf({ ...answer, plan: true }, locale)
  const rows = [
    ...answer.report.errors.map((row) => ({ ...row, error: true })),
    ...answer.report.warnings.map((row) => ({ ...row, error: false })),
  ]

  const groups = answer.groups.map((group) => ({
    id: group.id,
    type: group.type,
    required: group.required,
    name: localName(group, locale),
    min: group.min_credit_hours,
    ids: new Set(group.courses.map((entry) => entry.course_id)),
    rows: rows.filter((row) => row.group === group.id),
  }))
  const groupOf = (id) => groups.find((group) => group.ids.has(id)) ?? null

  for (const course of map.courses) {
    course.group = course.other ? null : groupOf(course.id)
    course.required = Boolean(course.group?.required)
    course.stage = course.other ? firstTermOf(course.year) : course.semester
    course.report = rows.filter((row) => row.course_id === course.id)
    course.lacks = [...new Set(course.report.map((row) => row.code))]
  }

  for (const group of groups) {
    group.courses = map.own.filter((course) => course.group === group).sort(byPlace)
    group.held = group.courses.reduce((sum, course) => sum + (course.hours ?? 0), 0)
    // An elective's share of a year: what its group asks of what it offers.
    group.share = group.required || !group.held ? 1 : Math.min(1, group.min / group.held)
  }

  const last = Math.max(answer.program.duration_semesters, ...map.own.map((one) => one.stage ?? 0))
  const stages = Array.from({ length: last }, (_, at) => at + 1)
  const terms = [...stages, null]
    .map((stage) => {
      const courses = map.own.filter((course) => course.stage === stage)
      const required = courses.filter((course) => course.required)
      const electives = courses.filter((course) => !course.required)
      const hours = required.reduce((sum, course) => sum + (course.hours ?? 0), 0)
      const load = electives.reduce(
        (sum, course) => sum + (course.hours ?? 0) * (course.group?.share ?? 1),
        hours,
      )
      return {
        stage,
        courses,
        hours,
        electives: electives.length,
        load: Math.round(load),
        heavy: load > HEAVY,
      }
    })
    .filter((term) => term.stage !== null || term.courses.length)

  return {
    ...map,
    stages,
    groups,
    terms,
    rows,
    ofPlan: rows.filter((row) => OF_PLAN.includes(row.code)),
  }
}
