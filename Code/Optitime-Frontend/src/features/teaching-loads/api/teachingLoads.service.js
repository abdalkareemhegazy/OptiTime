import { read } from '@/api/fresh'
import { queryOf } from '@/api/queryOf'
import { list } from '@/api/shapes'

/**
 * Teaching loads against their limits (Phase 6, step 10): a unit's teachers
 * in a term (`GET /teaching-loads`), and one teacher's sections with their
 * meetings (`GET /instructors/{id}/load`). With no unit the server picks the
 * widest one the person reaches; with no term, the one in force.
 */
export const teachingLoadsService = {
  async report({ semesterId = '', facultyId = '', departmentId = '' } = {}, get = read) {
    const asked = { semester_id: semesterId, department_id: departmentId, faculty_id: facultyId }
    const answer = (await get(`/teaching-loads${queryOf(asked)}`)) ?? {}
    return {
      terms: list(answer.terms),
      term: answer.term ?? null,
      units: list(answer.units),
      unit: answer.unit ?? { type: 'none', id: null },
      global: Boolean(answer.global),
      published: Boolean(answer.published),
      teachers: list(answer.teachers),
      totals: answer.totals ?? {},
    }
  },

  async teacher(id, { semesterId = '' } = {}) {
    const answer =
      (await read(`/instructors/${id}/load${queryOf({ semester_id: semesterId })}`)) ?? {}
    return {
      term: answer.term ?? null,
      published: Boolean(answer.published),
      teacher: answer.teacher ?? null,
      sections: list(answer.sections),
    }
  },
}
