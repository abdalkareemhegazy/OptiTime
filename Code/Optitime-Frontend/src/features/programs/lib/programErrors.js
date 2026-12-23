/**
 * What the server refuses on the programmes' page, as i18n keys: its text is
 * never shown as it is, the code and the fields it names are.
 */
const BASE = 'pages.programs.errors'

// The editor checks a code's shape before sending it, so a code the server
// still refuses is one somebody else took in the meantime.
const FIELDS = {
  code: 'codeTaken',
  department_id: 'departmentInvalid',
  degree_level: 'degreeInvalid',
  total_credit_hours: 'hoursInvalid',
  duration_semesters: 'durationInvalid',
  max_duration_semesters: 'longestInvalid',
  grading_scheme_id: 'schemeInvalid',
}

/** The words the API gives for the years' beginnings it refuses. */
const THRESHOLDS = ['first_not_zero', 'not_rising', 'beyond_total', 'too_many', 'shape']

export function programErrorKey(error, fallback = 'save') {
  // What never reached the server has no status.
  if (!error?.status) return `${BASE}.network`
  if (error.code === 'ORG_HAS_DEPENDENTS') return `${BASE}.inUse`
  if (error.code === 'ORG_PROGRAM_HAS_STUDENTS') return `${BASE}.hasStudents`
  if (error.status === 403) return `${BASE}.forbidden`
  if (error.status === 404) return `${BASE}.missing`

  const fields = error.status === 422 ? error.data?.errors || {} : {}
  if (Object.keys(fields).some((field) => field.startsWith('level_thresholds'))) {
    const word = String(fields.level_thresholds?.[0] ?? '')
    return `${BASE}.thresholds.${THRESHOLDS.includes(word) ? word : 'shape'}`
  }
  const field = Object.keys(FIELDS).find((name) => fields[name])
  return `${BASE}.${field ? FIELDS[field] : fallback}`
}
