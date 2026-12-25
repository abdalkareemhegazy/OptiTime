/**
 * Study plans as their page reads them: whose each is, who follows it, how
 * much it holds and what stands in the way of approving it; and the
 * programmes they are of, each saying whether its students have a plan.
 */
import { compareCodes } from '@/lib/formats'
import { folded, localName } from '@/lib/names'
import { placesOf } from '@/lib/places'

export const STATES = ['active', 'draft', 'archived']

/** The colour each state is said in. */
export const STATE_LOOKS = { active: 'is-success', draft: 'is-seal', archived: 'is-plain' }

/** What holds plans back: an open programme with none approved, and a draft ready, or not, to be approved. */
export const REASONS = ['uncovered', 'ready', 'lacking']

/** The years of admission each approved plan serves: from its own to the year before the next one's. */
function untilOf(plans) {
  const until = new Map()
  const approved = plans
    .filter((plan) => plan.status === 'active')
    .sort((a, b) => a.effective_from_year - b.effective_from_year)
  approved.forEach((plan, at) => {
    const next = approved[at + 1]
    until.set(plan.id, next ? next.effective_from_year - 1 : null)
  })
  return until
}

/**
 * @param {{ faculties: any[], programs: any[], plans: any[] }} answer `GET /study-plans`
 * @param {string} locale
 */
export function registerOf(answer, locale) {
  const places = placesOf(answer.faculties, locale)
  const until = untilOf(answer.plans)
  const programs = answer.programs
    .map((row) => {
      const place = places.get(row.department_id) ?? {}
      const plans = answer.plans.filter((plan) => plan.program_id === row.id)
      return {
        id: row.id,
        row,
        code: row.code,
        name: localName(row, locale),
        words: folded([row.code, row.name_ar, row.name_en].join(' ')),
        hours: row.total_credit_hours,
        students: row.students,
        isOpen: row.is_active,
        count: plans.length,
        /** Open to students, and none of its plans approved for them to follow. */
        uncovered: row.is_active && !plans.some((plan) => plan.status === 'active'),
        departmentId: row.department_id,
        ...place,
      }
    })
    .sort((a, b) => compareCodes(a.code, b.code))
  const programOf = new Map(programs.map((program) => [program.id, program]))

  const plans = answer.plans.map((row) => {
    const program = programOf.get(row.program_id)
    const errors = row.errors_count
    return {
      id: row.id,
      row,
      code: row.code,
      name: localName(row, locale),
      words: folded([row.code, row.name_ar, row.name_en, program?.words].join(' ')),
      state: row.status,
      year: row.effective_from_year,
      until: until.get(row.id) ?? null,
      students: row.students,
      hours: row.total_credit_hours,
      courses: row.courses_count,
      errors,
      warnings: row.warnings_count,
      ready: row.status === 'draft' && !errors,
      lacking: row.status === 'draft' && errors > 0,
      program,
      departmentId: program?.departmentId,
      facultyId: program?.facultyId,
    }
  })
  return { programs, plans }
}
