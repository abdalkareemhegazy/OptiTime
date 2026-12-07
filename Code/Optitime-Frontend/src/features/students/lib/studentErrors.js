/**
 * Maps student API failures to i18n keys. The backend answers in English only,
 * so its text is never shown: refusal codes and validation fields are matched
 * to translated messages instead.
 */

const BASE = 'pages.studentsManagement.errors'

const FIELD_KEYS = {
  email: 'emailTaken',
  password: 'passwordWeak',
  university_number: 'numberTaken',
  department_id: 'departmentRequired',
  completed_hours: 'hoursRange',
  year_level: 'yearRange',
  study_status: 'statusInvalid',
  full_name: 'nameInvalid',
}

export function studentErrorKey(error, fallback = 'save') {
  // A fetch that never reached the server has no status.
  if (!error?.status) return `${BASE}.network`
  if (error.data?.code === 'has_grades') return `${BASE}.hasGrades`
  if (error.status === 403) return `${BASE}.forbidden`
  if (error.status === 404) return `${BASE}.missing`

  const fields = error.status === 422 ? error.data?.errors || {} : {}
  for (const [field, key] of Object.entries(FIELD_KEYS)) {
    if (Array.isArray(fields[field])) {
      if (field === 'email' && !/taken/i.test(String(fields.email[0]))) {
        return `${BASE}.emailInvalid`
      }
      if (
        field === 'university_number' &&
        !/taken|unique/i.test(String(fields.university_number[0]))
      ) {
        return `${BASE}.numberInvalid`
      }
      return `${BASE}.${key}`
    }
  }

  return `${BASE}.${fallback}`
}

/** What a refused delete says the student's record still holds. */
export function gradeRecordFrom(error) {
  if (error?.data?.code !== 'has_grades') return null
  return {
    graded: Number(error.data.graded_count) || 0,
    sessions: Number(error.data.sessions_count) || 0,
  }
}
