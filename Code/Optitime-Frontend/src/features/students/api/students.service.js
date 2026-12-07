import { apiJson } from '@/api/client'

/**
 * One admin student row, in the shape the screens use.
 *
 * The faculty is derived here from the department, because the API returns only
 * the department: the coordinator schedule store matches students to courses by
 * faculty and department, so both ids must be present on every row.
 *
 * @param {Record<string, unknown>} apiRow
 * @param {unknown[]} faculties
 */
export function mapApiStudentToRow(apiRow, faculties = []) {
  const departmentId = apiRow.department_id ?? ''
  let facultyId = ''
  if (departmentId && Array.isArray(faculties)) {
    for (const faculty of faculties) {
      if (faculty.departments?.some((department) => department.id === departmentId)) {
        facultyId = faculty.id
        break
      }
    }
  }

  return {
    id: apiRow.id ?? apiRow.user_id,
    user_id: apiRow.user_id,
    name: apiRow.name ?? '',
    email: apiRow.email ?? '',
    avatar_url: apiRow.avatar_url ?? '',
    university_number: apiRow.university_number ?? '',
    completed_hours: Number(apiRow.completed_hours) || 0,
    year_level: Number(apiRow.year_level) || 0,
    study_status: apiRow.study_status ?? 'regular',
    faculty_id: facultyId,
    department_id: departmentId,
    is_active: apiRow.is_active !== false,
    last_login_at: apiRow.last_login_at ?? null,
    role: 'student',

    // What they already sit on, and what would be lost with them.
    sessions_count: Number(apiRow.sessions_count) || 0,
    graded_count: Number(apiRow.graded_count) || 0,
    courses_count: Number(apiRow.courses_count) || 0,
  }
}

/** The draft the editor holds, turned into the body the API expects. */
export function toApiPayload(draft, { creating }) {
  const body = {
    full_name: String(draft.name ?? '').trim(),
    email: String(draft.email ?? '')
      .trim()
      .toLowerCase(),
    department_id: draft.department_id || null,
    completed_hours: Number(draft.completed_hours) || 0,
    year_level: Number(draft.year_level) || 1,
    study_status: draft.study_status,
    is_active: Boolean(draft.is_active),
  }

  // Left blank on create, the server allocates one; on edit, blank means "keep".
  const universityNumber = String(draft.university_number ?? '').trim()
  if (creating || universityNumber) body.university_number = universityNumber

  const password = String(draft.password ?? '').trim()
  if (password) body.password = password

  return body
}

export const studentsService = {
  async getStudentsRaw() {
    const { data } = await apiJson('/admin/students')
    return Array.isArray(data) ? data : []
  },

  async createStudent(body) {
    const { data } = await apiJson('/admin/students', { method: 'POST', json: body })
    return data
  },

  /** @param {string} id user id, which is the student's primary key */
  async updateStudent(id, body) {
    const { data } = await apiJson(`/admin/students/${id}`, { method: 'PUT', json: body })
    return data
  },

  async deleteStudent(id) {
    await apiJson(`/admin/students/${id}`, { method: 'DELETE' })
  },
}
