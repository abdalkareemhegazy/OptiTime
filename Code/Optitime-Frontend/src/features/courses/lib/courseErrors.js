/**
 * Maps course API failures to i18n keys. The backend answers in English only,
 * so its text is never shown: refusal codes and validation fields are matched
 * to translated messages instead.
 */

const BASE = 'pages.coursesManagement.errors'

/** A validation field path → the message it deserves. Section fields keep their index. */
function keyForField(field, message) {
  const text = String(message || '')
  if (field === 'code') return /taken/i.test(text) ? 'codeTaken' : 'codeInvalid'
  if (field === 'department_id') return 'departmentInvalid'
  if (field === 'name_ar' || field === 'name_en') return 'nameInvalid'
  if (['required_hours', 'room_consumed_hours', 'lab_consumed_hours'].includes(field)) {
    return 'hoursRange'
  }
  if (field === 'min_student_year_level' || field === 'max_student_year_level') {
    return /below/i.test(text) ? 'yearOrder' : 'yearRange'
  }
  if (field.startsWith('prerequisite_course_ids')) {
    if (/itself/i.test(text)) return 'prerequisiteSelf'
    if (/loop/i.test(text)) return 'prerequisiteLoop'
    return 'prerequisiteInvalid'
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
    if (key) found[field.replace(/\.instructor_ids.*$/, '.instructor_ids')] = `${BASE}.${key}`
  }
  return found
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
    draft: Number(error.data.draft_sessions_count) || 0,
  }
}
