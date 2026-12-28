import { apiJson } from '@/api/client'
import { read } from '@/api/fresh'
import { queryOf } from '@/api/queryOf'
import { list, object } from '@/api/shapes'

/**
 * The list's sections and courses with the names they go by: what many share
 * comes beside them once (`names`), by id.
 */
function withNames(view) {
  const { courses = {}, departments = {}, teachers = {} } = object(view.names)
  for (const course of Object.values(courses)) {
    course.department = departments[course.department_id] ?? null
  }
  const sections = list(view.sections)
  const byId = new Map(sections.map((section) => [section.id, section]))
  return {
    ...view,
    sections: sections.map((section) => ({
      ...section,
      course: courses[section.course_id] ?? null,
      parent: byId.get(section.parent_section_id) ?? null,
      teachers: section.teachers.map((one) => ({ ...teachers[one.instructor_id], ...one })),
    })),
    courses: list(view.courses).map((row) => ({ ...row, course: courses[row.course_id] ?? null })),
  }
}

export const sectionsService = {
  async overview(semesterId = '', get = read) {
    return withNames(object(await get(`/sections${queryOf({ semester_id: semesterId })}`)))
  },

  async show(id) {
    const { data } = await apiJson(`/sections/${encodeURIComponent(id)}`, { skipLoading: true })
    return object(object(data).section)
  },

  async teacherOptions(id, query = '') {
    const params = new URLSearchParams({ q: query })
    const { data } = await apiJson(
      `/sections/${encodeURIComponent(id)}/teacher-options?${params}`,
      {
        skipLoading: true,
      },
    )
    return list(object(data).teachers)
  },

  /** The sections the offerings planned and do not have yet; or, with `copy`, last term's. */
  async batch(kind, semesterId, offeringIds = null) {
    const { data } = await apiJson(`/sections/${kind === 'copy' ? 'copy' : 'plan'}`, {
      method: 'POST',
      json: { semester_id: semesterId, ...(offeringIds ? { offering_ids: offeringIds } : {}) },
      skipLoading: true,
    })
    return object(data)
  },

  async create(offeringId, fields) {
    const { data } = await apiJson('/sections', {
      method: 'POST',
      json: { course_offering_id: offeringId, ...fields },
      skipLoading: true,
    })
    return object(object(data).section)
  },

  async update(id, fields) {
    const { data } = await apiJson(`/sections/${encodeURIComponent(id)}`, {
      method: 'PATCH',
      json: fields,
      skipLoading: true,
    })
    return {
      section: object(object(data).section),
      removed: Number(object(data).removed_draft_sessions) || 0,
    }
  },

  /** The whole list of teachers: who, in which role, with which share. */
  async setTeachers(id, teachers) {
    const { data } = await apiJson(`/sections/${encodeURIComponent(id)}/instructors`, {
      method: 'PUT',
      json: { teachers },
      skipLoading: true,
    })
    const result = object(data)
    return {
      section: object(result.section),
      moved: Number(result.moved) || 0,
      removed: Number(result.removed) || 0,
    }
  },

  async cancel(id, reason) {
    const { data } = await apiJson(`/sections/${encodeURIComponent(id)}/cancel`, {
      method: 'POST',
      json: { reason },
      skipLoading: true,
    })
    return {
      section: object(object(data).section),
      removed: Number(object(data).removed_draft_sessions) || 0,
    }
  },

  async restore(id) {
    const { data } = await apiJson(`/sections/${encodeURIComponent(id)}/restore`, {
      method: 'POST',
      skipLoading: true,
    })
    return object(object(data).section)
  },

  async remove(id) {
    const { data } = await apiJson(`/sections/${encodeURIComponent(id)}`, {
      method: 'DELETE',
      skipLoading: true,
    })
    return Number(object(data).removed_draft_sessions) || 0
  },
}
