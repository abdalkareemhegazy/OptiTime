/**
 * What the server refuses of a study plan, as i18n keys: its text is never
 * shown as it is, the code and the fields it names are.
 */
const BASE = 'pages.plans.errors'

const CODES = {
  CUR_PLAN_LOCKED: 'locked',
  CUR_PLAN_INVALID: 'invalid',
  CUR_PLAN_NOT_ACTIVE: 'notActive',
  CUR_PLAN_CHANGED: 'changed',
  CUR_REQUIREMENT_LOOP: 'loop',
}

// The form checks a code's shape before sending it, so a code the server
// still refuses is one somebody else took in the meantime.
const FIELDS = {
  code: 'codeTaken',
  effective_from_year: 'yearInvalid',
  total_credit_hours: 'hoursInvalid',
  name_ar: 'namesInvalid',
  name_en: 'namesInvalid',
}

export function planErrorKey(error, fallback = 'save') {
  // What never reached the server has no status.
  if (!error?.status) return `${BASE}.network`
  if (CODES[error.code]) return `${BASE}.${CODES[error.code]}`
  if (error.status === 403) return `${BASE}.forbidden`
  if (error.status === 404) return `${BASE}.missing`
  const fields = error.status === 422 ? error.data?.errors || {} : {}
  const field = Object.keys(FIELDS).find((name) => fields[name])
  return `${BASE}.${field ? FIELDS[field] : fallback}`
}
