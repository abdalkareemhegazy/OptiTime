/**
 * What the server refuses on the rooms page, as i18n keys. Its text is never
 * shown as it is: the code and the fields it names are matched to words in
 * the interface's language.
 */
const BASE = 'pages.roomsManagement.errors'

const CODES = {
  // A campus with buildings, a building with rooms, a room with lectures.
  ORG_HAS_DEPENDENTS: 'inUse',
  has_dependents: 'inUse',
  RES_FEATURE_IN_USE: 'featureHeld',
}

// The file checks a code's shape before sending it, so a code the server
// still refuses is one somebody else took in the meantime.
const FIELDS = {
  code: 'codeTaken',
  key: 'keyTaken',
  campus_id: 'campusInvalid',
  building_id: 'buildingInvalid',
  department_id: 'departmentFaculty',
  faculty_id: 'facultyInvalid',
  floors_count: 'floorsInvalid',
  latitude: 'pointInvalid',
  longitude: 'pointInvalid',
  capacity: 'seatsInvalid',
  exam_capacity: 'examInvalid',
  seat_rows: 'mapInvalid',
  seat_columns: 'mapInvalid',
  floor: 'floorInvalid',
  features: 'featuresInvalid',
}

export function placeErrorKey(error, fallback = 'save') {
  // What never reached the server has no status.
  if (!error?.status) return `${BASE}.network`
  if (CODES[error.code]) return `${BASE}.${CODES[error.code]}`
  if (error.status === 403) return `${BASE}.forbidden`
  if (error.status === 404) return `${BASE}.missing`

  const fields = Object.keys(error.status === 422 ? error.data?.errors || {} : {})
  const field = Object.keys(FIELDS).find((name) =>
    fields.some((one) => one === name || one.startsWith(`${name}.`)),
  )
  return `${BASE}.${field ? FIELDS[field] : fallback}`
}
