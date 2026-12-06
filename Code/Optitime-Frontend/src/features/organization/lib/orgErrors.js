/**
 * Maps API failures to i18n keys. The backend answers in English only, so its
 * text is never shown as-is: the refusal code and the validation fields it
 * sends are matched to translated messages instead.
 */

const BASE = 'pages.organization.errors'

const FIELD_KEYS = {
  code: 'codeTaken',
  color: 'colorInvalid',
  icon_url: 'iconTooLarge',
  graduation_hours: 'hoursInvalid',
  studying_level: 'yearsInvalid',
  faculty_id: 'facultyInvalid',
}

export function organizationErrorKey(error, fallback = 'save') {
  // A fetch that never reached the server has no status.
  if (!error?.status) return `${BASE}.network`
  if (error.data?.code === 'has_dependents') return `${BASE}.inUse`
  if (error.status === 403) return `${BASE}.forbidden`
  if (error.status === 404) return `${BASE}.missing`

  const fields = error.status === 422 ? error.data?.errors || {} : {}
  for (const [field, key] of Object.entries(FIELD_KEYS)) {
    if (Array.isArray(fields[field])) {
      if (field === 'code' && !/taken/i.test(String(fields.code[0]))) return `${BASE}.codeFormat`
      return `${BASE}.${key}`
    }
  }

  return `${BASE}.${fallback}`
}

/** What a refused delete says is still inside, for the dialog to show. */
export function dependentsFrom(error) {
  if (error?.data?.code !== 'has_dependents') return null
  return {
    departments: Number(error.data.departments_count) || 0,
    courses: Number(error.data.courses_count) || 0,
    members: Number(error.data.members_count) || 0,
  }
}
