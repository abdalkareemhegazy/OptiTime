/**
 * What the server refuses on the structure page, as i18n keys. Its text is
 * never shown as it is: the code and the fields it names are matched to words
 * in the interface's language.
 */
const BASE = 'pages.organization.errors'

const CODES = {
  // Faculties and departments answer with a word of their own; units with a code.
  has_dependents: 'inUse',
  ORG_HAS_DEPENDENTS: 'inUse',
  ORG_UNIT_CYCLE: 'cycle',
  ORG_UNIT_TOO_DEEP: 'tooDeep',
  ORG_LEADER_INELIGIBLE: 'leaderIneligible',
  ORG_UNIT_MANAGER_INELIGIBLE: 'leaderIneligible',
  ORG_UNIT_MEMBER_INELIGIBLE: 'memberIneligible',
  // Naming a dean or a head waits for the person to confirm who they are.
  AUTH_STEP_UP_REQUIRED: 'stepUp',
}

// The file checks a code's shape before sending it, so a code the server
// still refuses is one somebody else took in the meantime.
const FIELDS = {
  code: 'codeTaken',
  color: 'colorInvalid',
  graduation_hours: 'hoursInvalid',
  studying_level: 'yearsInvalid',
  faculty_id: 'facultyInvalid',
  parent_id: 'parentInvalid',
  building_id: 'buildingInvalid',
  email: 'emailInvalid',
  phone: 'phoneInvalid',
  user_id: 'leaderIneligible',
  ends_at: 'endsInvalid',
}

export function structureErrorKey(error, fallback = 'save') {
  // What never reached the server has no status.
  if (!error?.status) return `${BASE}.network`
  if (CODES[error.code]) return `${BASE}.${CODES[error.code]}`
  if (error.status === 403) return `${BASE}.forbidden`
  if (error.status === 404) return `${BASE}.missing`

  const fields = error.status === 422 ? error.data?.errors || {} : {}
  if (Object.keys(fields).some((field) => field.startsWith('user_ids'))) {
    return `${BASE}.memberIneligible`
  }
  const field = Object.keys(FIELDS).find((name) => fields[name])
  return `${BASE}.${field ? FIELDS[field] : fallback}`
}
