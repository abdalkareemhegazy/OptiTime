/**
 * What the server refuses of a teacher, as i18n keys: its text is never
 * shown, the code and the fields it names are.
 */
const BASE = 'pages.teachers.errors'

// The form checks an address's and a number's shape before sending, so one
// the server still refuses is somebody else's.
const FIELDS = {
  email: 'emailTaken',
  employee_number: 'numberTaken',
  password: 'passwordWeak',
  specialization_id: 'specializationOff',
  min_work_hours_per_week: 'hoursRange',
  max_work_hours_per_week: 'hoursRange',
  department_id: 'departmentInvalid',
  full_name: 'nameInvalid',
}

/** The account's fields a refusal names, with the key of each. */
export function accountRefusals(error) {
  const fields = error?.status === 422 ? (error.data?.errors ?? {}) : {}
  return Object.fromEntries(
    Object.keys(FIELDS)
      .filter((field) => fields[field])
      .map((field) => [field, `${BASE}.${FIELDS[field]}`]),
  )
}

export function teacherErrorKey(error, fallback = 'save') {
  // What never reached the server has no status.
  if (!error?.status) return `${BASE}.network`
  if (error.data?.code === 'has_dependents') return `${BASE}.stillTeaching`
  if (error.status === 403) return `${BASE}.forbidden`
  if (error.status === 404) return `${BASE}.missing`
  const [first] = Object.values(accountRefusals(error))
  return first ?? `${BASE}.${fallback}`
}

/** What a refused deletion says the teacher still holds. */
export function stillTeaching(error) {
  if (error?.data?.code !== 'has_dependents') return null
  return {
    sections: Number(error.data.sections_count) || 0,
    sessions: Number(error.data.sessions_count) || 0,
  }
}
