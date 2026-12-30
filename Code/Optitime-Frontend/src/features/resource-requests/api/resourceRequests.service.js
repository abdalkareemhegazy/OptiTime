import { apiJson } from '@/api/client'
import { read } from '@/api/fresh'

/**
 * Resource requests (Phase 5, step 4): a teacher's own, and the ones the
 * coordinator answers.
 */
function mapApiRequest(row) {
  if (!row || typeof row !== 'object') return null
  return {
    ...row,
    id: `${row.id ?? ''}`,
    reference: `${row.reference ?? ''}`,
    request_type: ['room', 'equipment', 'other'].includes(row.request_type)
      ? row.request_type
      : 'other',
    status: `${row.status || 'pending'}`,
    allowed: Array.isArray(row.allowed) ? row.allowed : [],
    features: Array.isArray(row.features) ? row.features : [],
    feature_list: Array.isArray(row.feature_list) ? row.feature_list : [],
    quantity: Number(row.quantity) || 1,
    reason: `${row.reason ?? ''}`,
    item: row.item || '',
    review_notes: row.review_notes || '',
    sittings:
      row.sittings && typeof row.sittings === 'object' ? row.sittings : { count: 0, coming: 0 },
    lecture: row.lecture && typeof row.lecture === 'object' ? row.lecture : null,
    room: row.room && typeof row.room === 'object' ? row.room : null,
    units: Array.isArray(row.units) ? row.units : [],
    attention: Array.isArray(row.attention) ? row.attention : [],
    dates: Array.isArray(row.dates) ? row.dates : null,
    history: Array.isArray(row.history) ? row.history : [],
    options: row.options && typeof row.options === 'object' ? row.options : null,
  }
}

const post = (path, json = {}) => apiJson(path, { method: 'POST', json })
const many = (data) => (Array.isArray(data) ? data : []).map(mapApiRequest).filter(Boolean)

/** The teacher's side. */
export const myResourceRequestsService = {
  async list(get = read) {
    const data = await get('/instructor/resource-requests')
    return many(data)
  },

  async get(id, get = read) {
    return mapApiRequest(await get(`/instructor/resource-requests/${id}`))
  },

  /** The portable kinds of equipment, the room features and the kinds of room. */
  async options(get = read) {
    const data = await get('/instructor/resource-requests/options')
    return {
      kinds: Array.isArray(data?.kinds) ? data.kinds : [],
      features: Array.isArray(data?.features) ? data.features : [],
      roomTypes: data?.room_types && typeof data.room_types === 'object' ? data.room_types : {},
      maxQuantity: Number(data?.max_quantity) || 60,
      // lecture id → the coming dates it is not held (apologies, cancellations)
      calledOff: data?.called_off && typeof data.called_off === 'object' ? data.called_off : {},
    }
  },

  async create(payload) {
    const { data } = await post('/instructor/resource-requests', payload)
    return mapApiRequest(data)
  },

  async update(id, payload) {
    const { data } = await apiJson(`/instructor/resource-requests/${id}`, {
      method: 'PATCH',
      json: payload,
    })
    return mapApiRequest(data)
  },

  async withdraw(id, reason) {
    const { data } = await post(`/instructor/resource-requests/${id}/cancel`, { reason })
    return mapApiRequest(data)
  },
}

/** The coordinator's side. */
export const resourceRequestsService = {
  /** @param {'open' | 'pending' | 'approved' | 'closed'} status */
  async list(status = 'open', get = read) {
    const data = await get(`/resource-requests?status=${status}`)
    return many(data)
  },

  async summary(get = read) {
    const data = await get('/resource-requests/summary')
    return data && typeof data === 'object' ? data : {}
  },

  async get(id, get = read) {
    return mapApiRequest(await get(`/resource-requests/${id}`))
  },

  /** approve | reject | cancel | fulfil */
  async act(id, action, payload = {}) {
    const { data } = await post(`/resource-requests/${id}/${action}`, payload)
    return mapApiRequest(data)
  },
}
