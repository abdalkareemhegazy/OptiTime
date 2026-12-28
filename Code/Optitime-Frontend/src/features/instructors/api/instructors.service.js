import { apiJson } from '@/api/client'
import { read } from '@/api/fresh'

/**
 * One teacher as every screen reads them: the account's fields, the teaching
 * load, and the state of their week for the term being collected.
 *
 * @param {{ facultyOf: Map<string, string>, specialities: Map<string, object> }} names  the faculty behind a department, and what each specialization is called
 */
export function mapApiInstructorToRow(row, { facultyOf, specialities }) {
  return {
    ...row,
    employee_number: row.employee_number ?? '',
    avatar_url: row.avatar_url ?? '',
    specialization_id: row.specialization_id ?? '',
    specialization: specialities.get(row.specialization_id) ?? null,
    faculty_id: facultyOf.get(row.department_id) ?? '',
    department_id: row.department_id ?? '',
    academic_rank: row.academic_rank ?? '',
    highest_degree: row.highest_degree ?? '',
    office_location: row.office_location ?? '',
  }
}

export const instructorsService = {
  getInstructorsRaw(get = read) {
    return get('/admin/instructors')
  },

  /** The teachers' page in one answer: the teachers, where they are filed, specializations, the term collected, the profile's options. */
  getRegister: (get = read) => get('/admin/instructors/register'),

  async createInstructor(body) {
    const { data } = await apiJson('/admin/instructors', { method: 'POST', json: body })
    return data
  },

  async updateInstructor(id, body) {
    const { data } = await apiJson(`/admin/instructors/${id}`, { method: 'PUT', json: body })
    return data
  },

  async deleteInstructor(id) {
    await apiJson(`/admin/instructors/${id}`, { method: 'DELETE' })
  },
}
