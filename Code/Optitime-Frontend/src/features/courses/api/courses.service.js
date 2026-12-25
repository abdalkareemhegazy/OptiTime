import { apiJson } from '@/api/client'
import { read } from '@/api/fresh'
import { CATEGORIES, GRADING_MODES } from '@/features/courses/lib/courseRules'
import { flatIds, groupsToApi, requirementsFromApi } from '@/features/courses/lib/requirements'
import { equivalenciesFromApi, equivalenciesToApi } from '@/features/courses/lib/equivalencies'

const UUID_RE = /^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i

function isUuid(id) {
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
 * department and the coordinator timetable matches students by both.
 *
 * @param {Record<string, unknown>} apiCourse
 * @param {unknown[]} faculties
 */
function mapApiCourseToRow(apiCourse, faculties = []) {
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
        // Which part of the course it teaches (Phase 6, step 4): its lectures,
        // a lab group or a tutorial; null where the server does not say.
        component: ['theory', 'lab', 'tutorial'].includes(section.component)
          ? section.component
          : null,
        capacity: toCount(section.capacity),
        // Kept for its history: no lecture of it is placed.
        cancelled: section.status === 'cancelled',
        // How this group is actually taught. Empty means "work it out from the
        // course's weekly hours": a three-credit course may still be taught as
        // one three-hour session and an hour and a half of lab.
        meetings_per_week: section.meetings_per_week ?? null,
        meeting_minutes: section.meeting_minutes ?? null,
        instructor_ids: (section.assignments ?? []).map((item) => item.instructor_id),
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
        sessions_count: toCount(section.sessions_count),
        published_sessions_count: toCount(section.published_sessions_count),
        graded_count: toCount(section.graded_count),
      }))
    : []

  const constraint = apiCourse.course_constraint
  const requirements = requirementsFromApi(apiCourse)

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
    // What a student earns, apart from the weekly hours it is taught.
    credit_hours:
      apiCourse.credit_hours === null || apiCourse.credit_hours === undefined
        ? toCount(apiCourse.required_hours)
        : Number(apiCourse.credit_hours),
    category: CATEGORIES.includes(apiCourse.category) ? apiCourse.category : 'theoretical',
    level: toBound(apiCourse.level),
    description_ar: apiCourse.description_ar ?? '',
    description_en: apiCourse.description_en ?? '',
    grading_mode: GRADING_MODES.includes(apiCourse.grading_mode)
      ? apiCourse.grading_mode
      : 'letter',
    is_repeatable: Boolean(apiCourse.is_repeatable),
    // Archived: kept with its history, and offered no more.
    is_active: apiCourse.is_active !== false,
    // How many usual grade components it has; none means the standard four.
    assessment_template_count: toCount(apiCourse.assessment_template_count),
    // Its syllabus: how many topics, and the last week they reach.
    topics_count: toCount(apiCourse.topics_count),
    topics_last_week: toBound(apiCourse.topics_last_week),
    sections,
    min_student_year_level: toBound(constraint?.min_student_year_level),
    max_student_year_level: toBound(constraint?.max_student_year_level),
    // Every group needed; any one course of a group will do.
    prerequisite_groups: requirements.prerequisites,
    // Taken with it at the latest: passed before, or studied alongside.
    corequisite_groups: requirements.corequisites,
    // Every course it names as a prerequisite, for what only needs the list.
    prerequisite_course_ids: flatIds(requirements.prerequisites),
    // Courses whose pass counts for it, or for which its pass counts.
    equivalencies: equivalenciesFromApi(apiCourse),
    sessions_count: toCount(apiCourse.sessions_count),
    published_sessions_count: toCount(apiCourse.published_sessions_count),
    graded_count: toCount(apiCourse.graded_count),
    required_by_count: toCount(apiCourse.required_by_count),
    study_plans_count: toCount(apiCourse.study_plans_count),
  }
}

function optionalNumber(value) {
  return value === null || value === undefined || String(value).trim() === '' ? null : Number(value)
}

function optionalText(value) {
  const text = String(value ?? '').trim()
  return text === '' ? null : text
}

/** The editor's draft as one request body: the course with every section and teacher. */
function toApiPayload(draft) {
  const category = CATEGORIES.includes(draft.category) ? draft.category : 'theoretical'
  return {
    department_id: draft.department_id,
    code: String(draft.code ?? '')
      .trim()
      .toUpperCase(),
    name_ar: String(draft.name_ar ?? '').trim(),
    name_en: String(draft.name_en ?? '').trim(),
    required_hours: Number(draft.required_hours),
    // A kind of section the course cannot have has no hours of its own.
    room_consumed_hours:
      category === 'practical' ? null : optionalNumber(draft.room_consumed_hours),
    lab_consumed_hours:
      category === 'theoretical' ? null : optionalNumber(draft.lab_consumed_hours),
    credit_hours: Number(draft.credit_hours),
    category,
    level: optionalNumber(draft.level),
    description_ar: optionalText(draft.description_ar),
    description_en: optionalText(draft.description_en),
    grading_mode: GRADING_MODES.includes(draft.grading_mode) ? draft.grading_mode : 'letter',
    is_repeatable: Boolean(draft.is_repeatable),
    min_student_year_level: optionalNumber(draft.min_student_year_level),
    max_student_year_level: optionalNumber(draft.max_student_year_level),
    prerequisites: groupsToApi(draft.prerequisite_groups, true),
    corequisites: groupsToApi(draft.corequisite_groups, false),
    equivalencies: equivalenciesToApi(draft.equivalencies),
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
  /**
   * The register in one answer: the running term, the colleges with their
   * departments and the rooms each may use, the teachers, what the term offers,
   * and the courses with its sections.
   */
  async getRegister(get = read) {
    const register = await get('/admin/courses/register')
    return {
      ...register,
      courses: register.courses.map((row) => mapApiCourseToRow(row, register.faculties)),
    }
  },

  /**
   * @param {string} [semesterId] whose sections the courses carry (Phase 6,
   *   step 6: the timetable board works on the term it plans); the current one by default
   */
  async getCourses(faculties = [], semesterId = '', get = read) {
    const query = semesterId ? `?semester_id=${encodeURIComponent(semesterId)}` : ''
    const [data, places] = await Promise.all([get(`/admin/courses${query}`), faculties])
    return (Array.isArray(data) ? data : []).map((row) => mapApiCourseToRow(row, places))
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

  /** Out of use: kept with its history, and offered no more. */
  async archiveCourse(id, faculties = []) {
    const { data } = await apiJson(`/admin/courses/${id}/archive`, { method: 'POST' })
    return mapApiCourseToRow(data, faculties)
  },

  async restoreCourse(id, faculties = []) {
    const { data } = await apiJson(`/admin/courses/${id}/restore`, { method: 'POST' })
    return mapApiCourseToRow(data, faculties)
  },

  /** Its usual grade components: `has_template` false means the standard four, listed. */
  getAssessmentTemplate: (id, get = read) => get(`/admin/courses/${id}/assessment-template`),

  async saveAssessmentTemplate(id, items) {
    const { data } = await apiJson(`/admin/courses/${id}/assessment-template`, {
      method: 'PUT',
      json: { items },
    })
    return data ?? null
  },

  async clearAssessmentTemplate(id) {
    const { data } = await apiJson(`/admin/courses/${id}/assessment-template`, {
      method: 'DELETE',
    })
    return data ?? null
  },

  /** The letters a minimum grade may name: every graded letter of every scale. */
  async getRequirementLetters(get = read) {
    const data = await get('/admin/prerequisites/letters')
    return Array.isArray(data?.letters) ? data.letters.map(String) : []
  },

  /** The syllabus, week by week, with how many weeks a term teaches. */
  getTopics: (id, get = read) => get(`/admin/courses/${id}/topics`),

  /** The whole syllabus, in the order taught; topics sent with an id keep it. */
  async saveTopics(id, topics) {
    const { data } = await apiJson(`/admin/courses/${id}/topics`, {
      method: 'PUT',
      json: { topics },
    })
    return data ?? null
  },

  async getCourseOfferingsBySemester(semesterId, get = read) {
    if (!semesterId) return []
    const data = await get(`/admin/course-offerings?semester_id=${encodeURIComponent(semesterId)}`)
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
