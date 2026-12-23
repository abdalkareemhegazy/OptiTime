/**
 * A programme as its page reads it: what its degree takes, its students by
 * year, its study plans, and whether an open one lacks what serves them.
 */
import { asYears, yearsOf } from '@/features/programs/lib/programRules'
import { folded, localName } from '@/lib/names'

export const STATES = ['ready', 'lacking', 'closed']

/** The colour each state is said in. */
export const STATE_LOOKS = { ready: 'is-success', lacking: 'is-danger', closed: 'is-plain' }

/** What an open programme may lack, in the order it is put right. */
export const LACKS = ['departmentOff', 'noPlan']

/**
 * @param {any} row a programme of `GET /programs/register`
 * @param {{ locale: string, places: Map<string, any>, schemes: Array<any> }} world
 */
export function viewOf(row, { locale, places, schemes }) {
  const place = places.get(row.department_id) ?? {}
  const name = localName(row, locale)
  const altName = localName(row, locale === 'ar' ? 'en' : 'ar')
  const inForce = row.plans.filter((plan) => plan.status === 'active')
  const lacks = row.is_active
    ? [place.active === false && 'departmentOff', !inForce.length && 'noPlan'].filter(Boolean)
    : []
  return {
    id: row.id,
    row,
    code: row.code,
    name,
    altName: altName === name ? '' : altName,
    words: folded(
      [row.code, row.name_ar, row.name_en, place.departmentName, place.departmentCode].join(' '),
    ),
    degree: row.degree_level,
    hours: row.total_credit_hours,
    semesters: row.duration_semesters,
    longest: row.max_duration_semesters,
    years: asYears(row.duration_semesters),
    longestYears: asYears(row.max_duration_semesters),
    spans: yearsOf(row.level_thresholds, row.total_credit_hours).map((span) => ({
      ...span,
      students: Number(row.students_by_level[span.year]) || 0,
    })),
    students: row.students_count,
    regular: row.regular_students_count,
    plans: row.plans,
    /** The newest in force: the one students admitted now follow. */
    plan: inForce[0] ?? null,
    scheme: schemes.find((scheme) =>
      row.grading_scheme_id ? scheme.id === row.grading_scheme_id : scheme.is_default,
    ),
    ownScheme: Boolean(row.grading_scheme_id),
    isOpen: row.is_active,
    lacks,
    state: !row.is_active ? 'closed' : lacks.length ? 'lacking' : 'ready',
    departmentId: row.department_id,
    ...place,
  }
}
