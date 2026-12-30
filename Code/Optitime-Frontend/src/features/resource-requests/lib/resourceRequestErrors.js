/**
 * Resource request failures as i18n keys. The server's own text is never
 * shown: refusal codes and the fields a refusal names are matched to
 * translated messages.
 */

const BASE = 'pages.resourceRequests.errors'

/** field → { reason code → key }, with '*' for any other reason on that field. */
const FIELD_KEYS = {
  schedule_session_id: { not_published: 'notPublished', '*': 'lectureMissing' },
  first_date: { past: 'past', no_sittings: 'noSittings', '*': 'dates' },
  last_date: { '*': 'dates' },
  equipment_category: { unknown_kind: 'unknownKind', '*': 'unknownKind' },
  quantity: { too_many: 'tooMany', '*': 'quantity' },
  item: { '*': 'item' },
  reason: { '*': 'reason' },
  features: { '*': 'features' },
  'features.0': { '*': 'features' },
  min_seats: { '*': 'seats' },
  room_id: { not_free: 'roomNotFree', required: 'roomRequired', '*': 'roomNotFree' },
  unit_ids: {
    not_free: 'unitNotFree',
    too_many: 'unitsTooMany',
    required: 'unitsRequired',
    '*': 'unitNotFree',
  },
  decision: { no_sittings: 'over', '*': 'save' },
  request: { over: 'over', '*': 'save' },
  note: { '*': 'noteRequired' },
}

/** @returns {{ key: string, params?: object }} */
export function resourceRequestError(error, fallback = 'save') {
  // A fetch that never reached the server has no status.
  if (!error?.status) return { key: `${BASE}.network` }
  const code = error.data?.code
  if (code === 'RES_REQUEST_EXISTS') {
    return { key: `${BASE}.duplicate`, params: { reference: error.data?.details?.reference || '' } }
  }
  if (code === 'RES_REQUEST_ANSWERED') return { key: `${BASE}.answered` }
  if (code === 'GEN_INVALID_TRANSITION') return { key: `${BASE}.moved` }
  if (error.status === 403) return { key: `${BASE}.forbidden` }
  if (error.status === 404) return { key: `${BASE}.missing` }

  const errors = error.status === 422 ? error.data?.errors || {} : {}
  for (const [field, reasons] of Object.entries(FIELD_KEYS)) {
    const found = errors[field]
    if (!Array.isArray(found)) continue
    return { key: `${BASE}.${reasons[found[0]] ?? reasons['*']}` }
  }

  return { key: `${BASE}.${fallback}` }
}
