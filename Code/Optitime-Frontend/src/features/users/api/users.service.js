import { apiJson } from '@/api/client'

export const usersService = {
  async getUsers() {
    const { data } = await apiJson('/admin/users')
    return Array.isArray(data) ? data : []
  },

  /** Roles as the directory needs them: code, both names, colour and reach. */
  async getRoles() {
    const { data } = await apiJson('/admin/roles')
    return (Array.isArray(data) ? data : []).map((role) => ({
      id: role.id,
      code: role.code ?? '',
      name_ar: role.name_ar ?? '',
      name_en: role.name_en ?? '',
      sidebar_color: role.sidebar_color ?? '',
      scope_level: role.scope_level ?? 'global',
      requires_two_factor: Boolean(role.requires_two_factor),
      is_active: role.is_active !== false,
      is_system: Boolean(role.is_system),
      users_count: Number(role.users_count) || 0,
      assignments_count: Number(role.assignments_count) || 0,
    }))
  },

  async createUser(body) {
    const { data } = await apiJson('/admin/users', { method: 'POST', json: body })
    return data
  },

  async updateUser(id, body) {
    const { data } = await apiJson(`/admin/users/${id}`, { method: 'PUT', json: body })
    return data
  },

  async deleteUser(id) {
    await apiJson(`/admin/users/${id}`, { method: 'DELETE' })
  },

  /* ---- Roles and reach ------------------------------------------------------ */

  async getUserRoles(id) {
    const { data } = await apiJson(`/admin/users/${id}/roles`, { skipLoading: true })
    return data
  },

  /** Asks the person to confirm who they are first (the client handles it). */
  async saveUserRoles(id, { assignments, primaryRoleId }) {
    const { data } = await apiJson(`/admin/users/${id}/roles`, {
      method: 'PUT',
      json: {
        assignments: assignments.map((row) => ({
          role_id: row.role_id,
          scope_type: row.scope_type || 'global',
          scope_id: row.scope_type && row.scope_type !== 'global' ? row.scope_id || null : null,
          starts_at: row.starts_at || null,
          ends_at: row.ends_at || null,
        })),
        primary_role_id: primaryRoleId || null,
      },
    })
    return data
  },

  /* ---- Security ------------------------------------------------------------- */

  async unlock(id) {
    const { data } = await apiJson(`/admin/users/${id}/unlock`, { method: 'POST' })
    return data
  },

  async sendResetCode(id) {
    await apiJson(`/admin/users/${id}/reset-password`, { method: 'POST' })
  },

  async getSessions(id) {
    const { data } = await apiJson(`/admin/users/${id}/sessions`, { skipLoading: true })
    return Array.isArray(data) ? data : []
  },

  async endSessions(id) {
    const { data } = await apiJson(`/admin/users/${id}/sessions`, { method: 'DELETE' })
    return Number(data?.ended) || 0
  },

  async resetTwoFactor(id) {
    const { data } = await apiJson(`/admin/users/${id}/two-factor`, { method: 'DELETE' })
    return data
  },

  async getLoginAttempts(id) {
    const { data } = await apiJson(`/admin/users/${id}/login-attempts`, { skipLoading: true })
    return Array.isArray(data) ? data : []
  },
}
