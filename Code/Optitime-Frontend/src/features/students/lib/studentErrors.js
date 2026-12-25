/**
 * Maps student API failures to i18n keys. The backend answers in English only,
 * so its text is never shown: refusal codes and validation fields are matched
 * to translated messages instead.
 */

const BASE = 'pages.studentsManagement.errors'

/** The words the API gives for a programme it cannot place the student in. */
const PROGRAM_KEYS = {
  choose: 'programChoose',
  closed: 'programClosed',
  other_department: 'programOther',
  not_found: 'programMissing',
}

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
  if (Array.isArray(fields.program_id)) {
    return `${BASE}.${PROGRAM_KEYS[String(fields.program_id[0])] || 'programMissing'}`
  }
  // The editor checks an address's and a number's shape before sending, so
  // one the server still refuses is taken. Reading the English word "taken"
  // out of the message failed in Arabic, where the message is Arabic.
  for (const [field, key] of Object.entries(FIELD_KEYS)) {
    if (Array.isArray(fields[field])) return `${BASE}.${key}`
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
