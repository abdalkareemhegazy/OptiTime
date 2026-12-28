import { apiJson } from '@/api/client'
import { read } from '@/api/fresh'
import { object } from '@/api/shapes'

export const teachingProfileService = {
  /** Ranks with their usual hours, degrees, the parts of a course, days, limits, specializations. */
  async options(get = read) {
    return object(await get('/admin/instructors/profile-options'))
  },

  async show(id, get = read) {
    return object(await get(`/admin/instructors/${id}/profile`))
  },

  /** @param {object} body academic_rank, highest_degree, specialization…, min_hours, max_hours, office… */
  async update(id, body) {
    const { data } = await apiJson(`/admin/instructors/${id}/profile`, {
      method: 'PUT',
      json: body,
      skipLoading: true,
    })
    return object(data)
  },

  /** The whole list at once: @param {{ course_id: string, components: string[] }[]} courses */
  async courses(id, courses) {
    const { data } = await apiJson(`/admin/instructors/${id}/qualified-courses`, {
      method: 'PUT',
      json: { courses },
      skipLoading: true,
    })
    return object(data)
  },

  /** Their degrees, the whole list at once: @param {object[]} degrees level, field, institution, country, year */
  async degrees(id, degrees) {
    const { data } = await apiJson(`/admin/instructors/${id}/degrees`, {
      method: 'PUT',
      json: { degrees },
      skipLoading: true,
    })
    return object(data)
  },

  /** Courses to add, by code or name (30 at most). */
  async courseOptions(q = '') {
    const { data } = await apiJson(
      `/admin/instructors/course-options?q=${encodeURIComponent(q.trim())}`,
      { skipLoading: true },
    )
    return Array.isArray(data) ? data : []
  },

  /** The teacher's own profile, with the options the page needs. */
  async mine(get = read) {
    return object(await get('/instructor/profile'))
  },

  /** @param {{ office_location?: string|null, office_hours?: object[] }} body */
  async saveOffice(body) {
    const { data } = await apiJson('/instructor/profile/office', {
      method: 'PUT',
      json: body,
      skipLoading: true,
    })
    return object(data)
  },

  /** @param {{ course_id: string, preference: number }[]} preferences */
  async savePreferences(preferences) {
    const { data } = await apiJson('/instructor/profile/preferences', {
      method: 'PUT',
      json: { preferences },
      skipLoading: true,
    })
    return object(data)
  },
}
