import { apiJson } from '@/api/client'

const UUID_RE = /^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i

export function isUuid(id) {
  return typeof id === 'string' && UUID_RE.test(id)
}

function toCount(value) {
  return Number(value) || 0
}

function toBound(value) {
  // An unset bound stays null: '' and null both became 0 through Number(), and
  // 0 read as a real maximum excluded every student from the course.
  return value === null || value === undefined || value === '' ? null : Number(value)
}

/**
 * One course row, in the shape the screens use.
 *
 * The faculty is derived from the department, because the API returns only the
 * department and the coordinator timetable matches students by both. Section
 * teachers stay as instructor_ids, which the timetable board reads too.
 *
 * @param {Record<string, unknown>} apiCourse
 * @param {unknown[]} faculties
 */
export function mapApiCourseToRow(apiCourse, faculties = []) {
  const departmentId = apiCourse.department_id != null ? String(apiCourse.department_id) : ''
  let facultyId = ''
  if (departmentId && Array.isArray(faculties)) {
    for (const faculty of faculties) {
      if (faculty?.departments?.some((department) => department.id === departmentId)) {
        facultyId = faculty.id
        break
      }
    }
  }

  const sections = Array.isArray(apiCourse.sections)
    ? apiCourse.sections.map((section) => ({
        id: section.id,
        section_name: section.section_name ?? '',
        section_type: section.section_type === 'lab' ? 'lab' : 'room',
        capacity: toCount(section.capacity),
        // How this group is actually taught. Empty means "work it out from the
        // course's weekly hours": a three-credit course may still be taught as
        // one three-hour session and an hour and a half of lab.
        meetings_per_week: section.meetings_per_week ?? null,
        meeting_minutes: section.meeting_minutes ?? null,
        instructor_ids: Array.isArray(section.instructors)
          ? section.instructors.map((item) => item.id).filter(Boolean)
          : [],
        assignments: Array.isArray(section.assignments)
          ? section.assignments.map((item) => ({
              // The section-instructor link's own id. A session is stored
              // against this, not against the section and the instructor
              // separately, so building one by hand needs it.
              id: item.id,
              instructor_id: item.instructor_id,
              sessions_count: toCount(item.sessions_count),
              published_sessions_count: toCount(item.published_sessions_count),
              graded_count: toCount(item.graded_count),
            }))
          : [],
        units_per_instructor: toCount(section.units_per_instructor),
        weekly_sessions: toCount(section.weekly_sessions),
        sessions_count: toCount(section.sessions_count),
        published_sessions_count: toCount(section.published_sessions_count),
        graded_count: toCount(section.graded_count),
      }))
    : []

  const constraint = apiCourse.course_constraint
  const prerequisites = Array.isArray(apiCourse.course_prerequisites)
    ? apiCourse.course_prerequisites
    : []

  return {
    id: apiCourse.id,
    code: apiCourse.code ?? '',
    name_ar: apiCourse.name_ar ?? '',
    name_en: apiCourse.name_en ?? '',
    faculty_id: facultyId,
    department_id: departmentId,
    required_hours: toCount(apiCourse.required_hours),
    room_consumed_hours: toBound(apiCourse.room_consumed_hours),
    lab_consumed_hours: toBound(apiCourse.lab_consumed_hours),
    has_lab_component: Boolean(apiCourse.has_lab_component),
    sections,
    min_student_year_level: toBound(constraint?.min_student_year_level),
    max_student_year_level: toBound(constraint?.max_student_year_level),
    prerequisite_course_ids: prerequisites.map((row) => row.prerequisite_course_id).filter(Boolean),
    weekly_sessions: toCount(apiCourse.weekly_sessions),
    sessions_count: toCount(apiCourse.sessions_count),
    published_sessions_count: toCount(apiCourse.published_sessions_count),
    graded_count: toCount(apiCourse.graded_count),
    students_count: toCount(apiCourse.students_count),
    required_by_count: toCount(apiCourse.required_by_count),
  }
}

function optionalNumber(value) {
  return value === null || value === undefined || String(value).trim() === '' ? null : Number(value)
}

/** The editor's draft as one request body: the course with every section and teacher. */
export function toApiPayload(draft) {
  return {
    department_id: draft.department_id,
    code: String(draft.code ?? '')
      .trim()
      .toUpperCase(),
    name_ar: String(draft.name_ar ?? '').trim(),
    name_en: String(draft.name_en ?? '').trim(),
    required_hours: Number(draft.required_hours),
    room_consumed_hours: optionalNumber(draft.room_consumed_hours),
    lab_consumed_hours: optionalNumber(draft.lab_consumed_hours),
    min_student_year_level: optionalNumber(draft.min_student_year_level),
    max_student_year_level: optionalNumber(draft.max_student_year_level),
    prerequisite_course_ids: [...(draft.prerequisite_course_ids || [])],
    sections: (draft.sections || []).map((section) => ({
      // Only a real id is sent; a section added in the editor has none yet.
      id: isUuid(section.id) ? section.id : null,
      section_name: String(section.section_name ?? '').trim(),
      section_type: section.section_type === 'lab' ? 'lab' : 'room',
      capacity: Number(section.capacity),
      meetings_per_week: optionalNumber(section.meetings_per_week),
      meeting_minutes: optionalNumber(section.meeting_minutes),
      instructor_ids: [...(section.instructor_ids || [])],
    })),
  }
}

/** The semester the "offered" switch refers to: the active one, else the first. */
export function pickCurrentSemester(semesters) {
  const list = Array.isArray(semesters) ? semesters : []
  return list.find((item) => item.is_active) ?? list[0] ?? null
}

function normalizeOfferingRow(row) {
  if (!row || typeof row !== 'object') return row
  return {
    ...row,
    is_active:
      row.is_active === true ||
      row.is_active === 1 ||
      row.is_active === '1' ||
      row.is_active === 'true',
  }
}

export const coursesService = {
  async getCourses(faculties = []) {
    const { data } = await apiJson('/admin/courses')
    return (Array.isArray(data) ? data : []).map((row) => mapApiCourseToRow(row, faculties))
  },

  /**
   * Saves the course with all of its sections and teachers in one request, so
   * a failure can never leave it half-saved.
   *
   * @returns {Promise<{ course: object, removedDraftSessions: number }>}
   */
  async saveCourse(id, draft, faculties = []) {
    const { data } = await apiJson(id ? `/admin/courses/${id}` : '/admin/courses', {
      method: id ? 'PUT' : 'POST',
      json: toApiPayload(draft),
    })
    return {
      course: mapApiCourseToRow(data, faculties),
      removedDraftSessions: toCount(data?.removed_draft_sessions),
    }
  },

  /** @returns {Promise<number>} lectures removed from draft timetables */
  async deleteCourse(id) {
    const { data } = await apiJson(`/admin/courses/${id}`, { method: 'DELETE' })
    return toCount(data?.removed_draft_sessions)
  },

  async getSemesters() {
    const { data } = await apiJson('/admin/semesters')
    return Array.isArray(data) ? data : []
  },

  async getCourseOfferingsBySemester(semesterId) {
    if (!semesterId) return []
    const { data } = await apiJson(
      `/admin/course-offerings?semester_id=${encodeURIComponent(semesterId)}`,
    )
    return (Array.isArray(data) ? data : []).map((item) => normalizeOfferingRow({ ...item }))
  },

  async setCourseOfferingActivation({ semesterId, courseId, isActive }) {
    const { data } = await apiJson('/admin/course-semester', {
      method: 'POST',
      json: {
        course_id: courseId,
        semester_id: semesterId,
        status: isActive ? 'active' : 'inactive',
      },
    })
    return normalizeOfferingRow(data)
  },
}
