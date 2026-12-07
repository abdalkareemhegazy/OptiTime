/**
 * Maps room API failures to i18n keys. The backend answers in English only, so
 * its text is never shown: refusal codes and validation fields are matched to
 * translated messages instead.
 */

const BASE = 'pages.roomsManagement.errors'

const FIELD_KEYS = {
  resource_ids: 'noSpareUnits',
  capacity: 'capacityRange',
  type: 'typeInvalid',
  status: 'statusInvalid',
  name_ar: 'nameInvalid',
  name_en: 'nameInvalid',
}

export function roomErrorKey(error, fallback = 'save') {
  // A fetch that never reached the server has no status.
  if (!error?.status) return `${BASE}.network`
  if (error.data?.code === 'has_dependents') return `${BASE}.inUse`
  if (error.status === 403) return `${BASE}.forbidden`
  if (error.status === 404) return `${BASE}.missing`

  const fields = error.status === 422 ? error.data?.errors || {} : {}
  for (const [field, key] of Object.entries(FIELD_KEYS)) {
    if (Array.isArray(fields[field])) return `${BASE}.${key}`
  }

  return `${BASE}.${fallback}`
}

/** What a refused delete says the room still carries. */
export function scheduledSessionsFrom(error) {
  if (error?.data?.code !== 'has_dependents') return null
  return {
    sessions: Number(error.data.sessions_count) || 0,
    resources: Number(error.data.resources_count) || 0,
  }
}
