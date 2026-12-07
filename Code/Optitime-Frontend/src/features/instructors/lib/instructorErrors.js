/**
 * Maps instructor API failures to i18n keys. The backend answers in English
 * only, so its text is never shown: refusal codes and validation fields are
 * matched to translated messages instead.
 */

const BASE = 'pages.instructorsManagement.errors'

const FIELD_KEYS = {
  email: 'emailTaken',
  password: 'passwordWeak',
  specialization_id: 'specializationInvalid',
  max_work_hours_per_week: 'hoursRange',
  min_work_hours_per_week: 'hoursRange',
  department_id: 'departmentInvalid',
  full_name: 'nameInvalid',
}

export function instructorErrorKey(error, fallback = 'save') {
  // A fetch that never reached the server has no status.
  if (!error?.status) return `${BASE}.network`
  if (error.data?.code === 'has_dependents') return `${BASE}.stillTeaching`
  if (error.status === 403) return `${BASE}.forbidden`
  if (error.status === 404) return `${BASE}.missing`

  const fields = error.status === 422 ? error.data?.errors || {} : {}
  for (const [field, key] of Object.entries(FIELD_KEYS)) {
    if (Array.isArray(fields[field])) {
      if (field === 'email' && !/taken/i.test(String(fields.email[0])))
        return `${BASE}.emailInvalid`
      return `${BASE}.${key}`
    }
  }

  return `${BASE}.${fallback}`
}

/** What a refused delete says the instructor still holds. */
export function teachingLoadFrom(error) {
  if (error?.data?.code !== 'has_dependents') return null
  return {
    sections: Number(error.data.sections_count) || 0,
    sessions: Number(error.data.sessions_count) || 0,
  }
}
