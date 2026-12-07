import { apiJson } from '@/api/client'

/**
 * One admin room row, in the shape the screens use.
 *
 * The booking figures are what make a room readable: how many sessions sit in
 * it, against how many slots the teaching week actually has.
 */
export function mapApiRoom(row) {
  if (!row || typeof row !== 'object') return row
  const capacity = Number.parseInt(String(row.capacity), 10)
  const ids = row.resource_ids
  const resourceIds = Array.isArray(ids)
    ? ids.filter((id) => typeof id === 'string' && id.trim())
    : []

  return {
    ...row,
    capacity: Number.isFinite(capacity) ? capacity : 0,
    resource_ids: resourceIds,
    sessions_count: Number(row.sessions_count) || 0,
    booked_minutes: Number(row.booked_minutes) || 0,
    open_minutes_per_week: Number(row.open_minutes_per_week) || 0,
    study_days: Number(row.study_days) || 0,
    sections_too_large: Number(row.sections_too_large) || 0,
    sections_total: Number(row.sections_total) || 0,
    largest_section: Number(row.largest_section) || 0,
  }
}

export const roomsService = {
  async getRooms() {
    const { data } = await apiJson('/admin/rooms')
    const list = Array.isArray(data) ? data : []
    return list.map(mapApiRoom)
  },

  async createRoom(payload) {
    const { data } = await apiJson('/admin/rooms', { method: 'POST', json: payload })
    return mapApiRoom(data)
  },

  async updateRoom(roomId, payload) {
    const { data } = await apiJson(`/admin/rooms/${roomId}`, { method: 'PUT', json: payload })
    return mapApiRoom(data)
  },

  async deleteRoom(roomId) {
    await apiJson(`/admin/rooms/${roomId}`, { method: 'DELETE' })
    return true
  },
}
