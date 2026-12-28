/**
 * A teacher as the teachers' page reads them: who they are and where, what
 * they teach and may teach, the hours they carry against the hours agreed,
 * and what the timetable still lacks of them.
 */
import { folded, localName } from '@/lib/names'

/** How a teacher stands: within their hours, short of them, past them, or with the account switched off. */
export const STATES = ['ready', 'short', 'over', 'off']

/** The colour each state is said in, and that of a record still incomplete. */
export const STATE_LOOKS = {
  ready: 'is-success',
  short: 'is-seal',
  over: 'is-danger',
  off: 'is-plain',
}
export const RECORD_LOOK = 'is-warning is-plain'

/**
 * What the timetable lacks of an active teacher, in the order it is put
 * right: hours past their most (no timetable can be made while it stands), no
 * course they may teach, and no week sent for the term being collected.
 */
export const LACKS = ['over', 'noCourses', 'noWeek']

/**
 * @param {any} row a teacher of `GET /admin/instructors/register`
 * @param {{ locale: string, places: Map<string, any>, specializations: Map<string, any> }} world
 */
export function teacherOf(row, { locale, places, specializations }) {
  const place = places.get(row.department_id) ?? {}
  const specialization = specializations.get(row.specialization_id)
  const hours = Math.round((Number(row.planned_weekly_minutes) || 0) / 60)
  const [min, max] = [
    Number(row.min_work_hours_per_week) || 0,
    Number(row.max_work_hours_per_week) || 0,
  ]
  const week = row.availability?.status ?? 'none'
  const state = !row.is_active
    ? 'off'
    : max > 0 && hours > max
      ? 'over'
      : !row.sections_count || hours < min
        ? 'short'
        : 'ready'
  const lacks = row.is_active
    ? [
        state === 'over' && 'over',
        !row.qualified_courses_count && 'noCourses',
        week === 'none' && 'noWeek',
      ].filter(Boolean)
    : []
  return {
    id: row.id,
    row,
    name: row.name,
    email: row.email,
    number: row.employee_number ?? '',
    words: folded(
      [row.name, row.email, row.employee_number, localName(specialization, locale)].join(' '),
    ),
    specialization: specialization ? localName(specialization, locale) : '',
    specializationId: row.specialization_id ?? '',
    rank: row.academic_rank ?? '',
    degree: row.highest_degree ?? '',
    hours,
    min,
    max,
    sections: Number(row.sections_count) || 0,
    courses: Number(row.qualified_courses_count) || 0,
    week,
    partTime: row.is_part_time,
    proctor: row.can_proctor,
    isActive: row.is_active,
    state,
    lacks,
    /** What their record lacks: their rank, field or degrees, and their own record to whoever keeps the accounts. */
    missing: row.missing ?? [],
    departmentId: row.department_id ?? '',
    ...place,
  }
}
