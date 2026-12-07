/**
 * Maps resource API failures to i18n keys. The backend answers in English only,
 * so its text is never shown: refusal codes and validation fields are matched
 * to translated messages instead.
 */

const BASE = 'pages.resourcesManagement.errors'

const FIELD_KEYS = {
  room_ids: 'stockTooSmall',
  resource_ids: 'noSpareUnits',
  quantity: 'quantityRange',
  status: 'statusInvalid',
  type: 'typeInvalid',
  name_ar: 'nameInvalid',
  name_en: 'nameInvalid',
}

export function resourceErrorKey(error, fallback = 'save') {
  // A fetch that never reached the server has no status.
  if (!error?.status) return `${BASE}.network`
  if (error.data?.code === 'has_dependents') return `${BASE}.installed`
  if (error.status === 403) return `${BASE}.forbidden`
  if (error.status === 404) return `${BASE}.missing`

  const fields = error.status === 422 ? error.data?.errors || {} : {}
  for (const [field, key] of Object.entries(FIELD_KEYS)) {
    if (Array.isArray(fields[field])) return `${BASE}.${key}`
  }

  return `${BASE}.${fallback}`
}

/** How many rooms a refused delete says the equipment still serves. */
export function installedRoomsFrom(error) {
  if (error?.data?.code !== 'has_dependents') return null
  return Number(error.data.rooms_count) || 0
}
