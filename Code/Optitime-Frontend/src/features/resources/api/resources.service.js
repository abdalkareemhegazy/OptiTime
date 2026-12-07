import { apiJson } from '@/api/client'

/**
 * One admin resource row, in the shape the screens use.
 *
 * The room link is the part that matters: room_ids says where this equipment is
 * installed, and spare_quantity how many units are still free to deploy.
 */
export function mapApiResource(row) {
  if (!row || typeof row !== 'object') return row
  const quantity = Number.parseInt(String(row.quantity), 10)
  const roomIds = Array.isArray(row.room_ids) ? row.room_ids : []

  return {
    ...row,
    quantity: Number.isFinite(quantity) ? quantity : 0,
    room_ids: roomIds,
    rooms_count: Number(row.rooms_count) || roomIds.length,
    spare_quantity: Number(row.spare_quantity) || 0,
  }
}

export const resourcesService = {
  async getResources() {
    const { data } = await apiJson('/admin/resources')
    const list = Array.isArray(data) ? data : []
    return list.map(mapApiResource)
  },

  async createResource(payload) {
    const { data } = await apiJson('/admin/resources', { method: 'POST', json: payload })
    return mapApiResource(data)
  },

  async updateResource(resourceId, payload) {
    const { data } = await apiJson(`/admin/resources/${resourceId}`, {
      method: 'PUT',
      json: payload,
    })
    return mapApiResource(data)
  },

  async deleteResource(resourceId) {
    await apiJson(`/admin/resources/${resourceId}`, { method: 'DELETE' })
    return true
  },
}
