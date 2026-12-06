import { apiJson } from '@/api/client'
import { buildStructure } from '@/features/organization/lib/orgStructure'

export const organizationService = {
  /** Both lists in one round trip, nested into faculties with their departments. */
  async getStructure() {
    const [{ data: faculties }, { data: departments }] = await Promise.all([
      apiJson('/admin/faculties'),
      apiJson('/admin/departments'),
    ])
    return buildStructure(
      Array.isArray(faculties) ? faculties : [],
      Array.isArray(departments) ? departments : [],
    )
  },

  async createFaculty(body) {
    const { data } = await apiJson('/admin/faculties', { method: 'POST', json: body })
    return data
  },

  async updateFaculty(id, body) {
    const { data } = await apiJson(`/admin/faculties/${id}`, { method: 'PUT', json: body })
    return data
  },

  async deleteFaculty(id) {
    await apiJson(`/admin/faculties/${id}`, { method: 'DELETE' })
  },

  async createDepartment(body) {
    const { data } = await apiJson('/admin/departments', { method: 'POST', json: body })
    return data
  },

  async updateDepartment(id, body) {
    const { data } = await apiJson(`/admin/departments/${id}`, { method: 'PUT', json: body })
    return data
  },

  async deleteDepartment(id) {
    await apiJson(`/admin/departments/${id}`, { method: 'DELETE' })
  },
}
