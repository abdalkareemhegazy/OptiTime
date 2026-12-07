import { apiJson } from '@/api/client'

/**
 * One API row flattened for the app: the account fields other screens already
 * read (the courses page filters by faculty, the schedule board looks people up
 * by name or email), plus the teaching load and availability this page shows.
 *
 * @param {Record<string, unknown>} apiRow
 * @param {unknown[]} faculties  the structure, to name the faculty behind a department
 */
export function mapApiInstructorToRow(apiRow, faculties = []) {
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
    id: apiRow.id,
    user_id: apiRow.user_id,
    name: apiRow.name ?? '',
    email: apiRow.email ?? '',
    avatar_url: apiRow.avatar_url ?? '',
    // Kept under both names: other screens use the older one.
    speciality_id: apiRow.specialization_id ?? '',
    specialization_id: apiRow.specialization_id ?? '',
    specialization: apiRow.specialization ?? null,
    min_work_hours_per_week: Number(apiRow.min_work_hours_per_week) || 0,
    max_work_hours_per_week: Number(apiRow.max_work_hours_per_week) || 0,
    faculty_id: facultyId,
    department_id: departmentId,
    is_active: apiRow.is_active !== false,
    last_login_at: apiRow.last_login_at ?? null,
    role: 'instructor',

    // What they are booked to teach, and what the grid says about their week.
    sections_count: Number(apiRow.sections_count) || 0,
    planned_sections_count: Number(apiRow.planned_sections_count) || 0,
    planned_weekly_minutes: Number(apiRow.planned_weekly_minutes) || 0,
    availability: {
      has_profile: Boolean(apiRow.availability?.has_profile),
      unavailable_minutes: Number(apiRow.availability?.unavailable_minutes) || 0,
      preferred_minutes: Number(apiRow.availability?.preferred_minutes) || 0,
    },
  }
}

export const instructorsService = {
  async getInstructorsRaw() {
    const { data } = await apiJson('/admin/instructors')
    return Array.isArray(data) ? data : []
  },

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
