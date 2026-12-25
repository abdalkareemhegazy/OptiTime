/**
 * Maps course API failures to i18n keys. The backend answers in English only,
 * so its text is never shown: refusal codes and validation fields are matched
 * to translated messages instead.
 */

const BASE = 'pages.coursesManagement.errors'

/** The server's reason for a requirement it refused → the message it deserves. */
const REQUIREMENT_REASONS = {
  self: 'prerequisiteSelf',
  duplicate: 'requirementDuplicate',
  both: 'requirementBoth',
  archived: 'requirementArchived',
  missing: 'prerequisiteInvalid',
  min_grade: 'requirementGrade',
  too_many: 'requirementTooMany',
  equivalent: 'requirementEquivalent',
}

/** The server's reason for an equivalency it refused. */
const EQUIVALENCY_REASONS = {
  self: 'equivalencySelf',
  duplicate: 'equivalencyDuplicate',
  missing: 'equivalencyMissing',
  requirement: 'equivalencyRequirement',
  direction: 'equivalencyInvalid',
  notes: 'equivalencyNotes',
  too_many: 'equivalencyTooMany',
  reach: 'equivalencyReach',
}

/** A validation field path → the message it deserves. Section fields keep their index. */
function keyForField(field, message) {
  const text = String(message || '')
  if (field === 'code') return /taken/i.test(text) ? 'codeTaken' : 'codeInvalid'
  if (field === 'department_id') return 'departmentInvalid'
  if (field === 'category') return 'categorySections'
  if (field === 'credit_hours') return 'creditRange'
  if (field === 'level') return 'levelRange'
  if (field === 'description_ar' || field === 'description_en') return 'descriptionLong'
  if (field === 'name_ar' || field === 'name_en') return 'nameInvalid'
  if (['required_hours', 'room_consumed_hours', 'lab_consumed_hours'].includes(field)) {
    return 'hoursRange'
  }
  if (field === 'min_student_year_level' || field === 'max_student_year_level') {
    return /below/i.test(text) ? 'yearOrder' : 'yearRange'
  }
  // Requirements in groups: the server gives a reason per course.
  if (/^(prerequisites|corequisites)(\.|$)/.test(field)) {
    return REQUIREMENT_REASONS[text] || 'requirementInvalid'
  }
  if (/^equivalencies(\.|$)/.test(field)) {
    return EQUIVALENCY_REASONS[text] || 'equivalencyInvalid'
  }
  if (/^sections\.\d+\.section_name$/.test(field)) {
    return /share/i.test(text) ? 'sectionNameTaken' : 'sectionNameInvalid'
  }
  if (/^sections\.\d+\.capacity$/.test(field)) return 'capacityRange'
  if (/^sections\.\d+\.id$/.test(field)) return 'sectionForeign'
  if (/^sections\.\d+\.instructor_ids/.test(field)) return 'teacherInvalid'
  if (field === 'sections') return 'sectionsInvalid'
  return null
}

export function courseErrorKey(error, fallback = 'save') {
  // A fetch that never reached the server has no status.
  if (!error?.status) return `${BASE}.network`
  if (error.data?.code === 'protected_lectures') return `${BASE}.protectedLectures`
  if (error.data?.code === 'has_dependents') return `${BASE}.hasDependents`
  // Offered in a term still running, or archived and asked to be offered.
  if (error.data?.code === 'CUR_COURSE_OFFERED') return `${BASE}.archiveOffered`
  if (error.data?.code === 'CUR_COURSE_ARCHIVED') return `${BASE}.offeringArchived`
  // The requirements would tie courses into a loop; the codes are in loopCourses().
  if (error.data?.code === 'CUR_REQUIREMENT_LOOP') return `${BASE}.requirementLoop`
  // An offering whose figures are agreed, or a term that is over, stays as it is.
  if (error.data?.code === 'OFR_CONFIRMED') return `${BASE}.offeringConfirmed`
  if (error.data?.code === 'OFR_TERM_CLOSED') return `${BASE}.termClosed`
  if (error.data?.code === 'GEN_FORBIDDEN_SCOPE') return `${BASE}.outOfReach`
  if (error.status === 403) return `${BASE}.forbidden`
  if (error.status === 404) return `${BASE}.missing`

  if (error.status === 422) {
    for (const [field, messages] of Object.entries(error.data?.errors || {})) {
      const key = keyForField(field, Array.isArray(messages) ? messages[0] : messages)
      if (key) return `${BASE}.${key}`
    }
  }

  return `${BASE}.${fallback}`
}

/**
 * Field errors placed where they belong in the editor: "code", "sections.2.capacity" …
 *
 * @returns {Record<string, string>} field path → i18n key
 */
export function courseFieldErrors(error) {
  if (error?.status !== 422) return {}
  const found = {}
  for (const [field, messages] of Object.entries(error.data?.errors || {})) {
    const key = keyForField(field, Array.isArray(messages) ? messages[0] : messages)
    if (!key) continue
    // A requirement's trouble is shown once, under the requirements.
    const at = /^(prerequisites|corequisites)(\.|$)/.test(field)
      ? 'requirements'
      : /^equivalencies(\.|$)/.test(field)
        ? 'equivalencies'
        : field.replace(/\.instructor_ids.*$/, '.instructor_ids')
    if (!found[at]) found[at] = `${BASE}.${key}`
  }
  return found
}

/** The course codes a refused requirement would have tied into a loop. */
export function loopCourses(error) {
  if (error?.data?.code !== 'CUR_REQUIREMENT_LOOP') return []
  const list = error.data?.details?.courses
  return Array.isArray(list) ? list.map((item) => String(item?.code || '')).filter(Boolean) : []
}

/** What a refused change says it would have destroyed. */
export function protectionFrom(error) {
  if (error?.data?.code !== 'protected_lectures') return null
  return {
    sectionId: error.data.section_id || '',
    sectionName: error.data.section_name || '',
    instructorId: error.data.instructor_id || '',
    published: Number(error.data.published_sessions_count) || 0,
    graded: Number(error.data.graded_count) || 0,
  }
}

/** What a refused delete says the course still holds. */
export function dependentsFrom(error) {
  if (error?.data?.code !== 'has_dependents') return null
  return {
    published: Number(error.data.published_sessions_count) || 0,
    graded: Number(error.data.graded_count) || 0,
    requiredBy: Number(error.data.required_by_count) || 0,
    studyPlans: Number(error.data.study_plans_count) || 0,
    draft: Number(error.data.draft_sessions_count) || 0,
  }
}
