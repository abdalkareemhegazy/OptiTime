import { apiJson } from '@/api/client'
import { read } from '@/api/fresh'

function permissionCodes(role) {
  if (!Array.isArray(role?.permissions)) return []
  return role.permissions
    .map((item) => (typeof item === 'string' ? item : item?.code))
    .filter(Boolean)
}

/** One shape for the UI: `permissions` is always a list of codes. */
function mapRoleFromApi(role) {
  if (!role || typeof role !== 'object') return null
  return {
    id: role.id,
    code: role.code ?? '',
    name_ar: role.name_ar ?? '',
    name_en: role.name_en ?? '',
    sidebar_color: role.sidebar_color ?? '',
    description: role.description ?? '',
    is_system: Boolean(role.is_system),
    is_active: role.is_active !== false,
    scope_level: role.scope_level ?? 'global',
    requires_two_factor: Boolean(role.requires_two_factor),
    users_count: Number(role.users_count) || 0,
    // Accounts holding it as one of several roles count too.
    assignments_count: Number(role.assignments_count) || 0,
    created_at: role.created_at ?? null,
    permissions: permissionCodes(role),
  }
}

export const rolesService = {
  async getPermissionsCatalog(get = read) {
    const data = await get('/admin/permissions')
    return Array.isArray(data) ? data : []
  },

  async getRoles(get = read) {
    const data = await get('/admin/roles')
    return (Array.isArray(data) ? data : []).map(mapRoleFromApi).filter(Boolean)
  },

  async createRole(body) {
    const { data } = await apiJson('/admin/roles', { method: 'POST', json: body })
    return mapRoleFromApi(data)
  },

  async updateRole(id, body) {
    const { data } = await apiJson(`/admin/roles/${id}`, { method: 'PUT', json: body })
    return mapRoleFromApi(data)
  },

  async deleteRole(id) {
    await apiJson(`/admin/roles/${id}`, { method: 'DELETE' })
  },
}
