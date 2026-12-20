import { apiJson } from '@/api/client'
import { codeText } from '@/lib/names'

/** The editor's draft as the server reads an account. */
function payloadFrom(draft, { includePassword, includeRole, includeUnit }) {
  const payload = {
    full_name: draft.name.trim(),
    name_en: draft.name_en.trim() || null,
    email: draft.email.trim().toLowerCase(),
    phone: draft.phone.trim() || null,
    username: draft.username.trim() || null,
    department_id: draft.department_id || null,
  }
  // Left blank, the server issues the next number (or keeps the one it has).
  const number = codeText(draft.employee_number)
  if (number) payload.employee_number = number
  // Sent only when the editor could offer the units: without them, a left
  // blank field would take a staff member out of the unit they are in.
  if (includeUnit) payload.administrative_unit_id = draft.administrative_unit_id || null
  // A locked account is only unlocked on purpose, never by saving the form.
  if (draft.status !== 'locked') payload.status = draft.status
  // On an existing account the roles are saved with their reach, separately.
  if (includeRole) payload.role_id = draft.role_id
  if (includePassword && draft.password) {
    payload.password = draft.password
    payload.must_change_password = Boolean(draft.must_change_password)
  }
  return payload
}

export const usersService = {
  async getUser(id) {
    const { data } = await apiJson(`/admin/users/${id}`, { skipLoading: true })
    return data
  },

  /** Makes an account, or saves one's fields; its roles are saved apart (saveUserRoles). */
  async saveUser(id, draft, { withUnit = false } = {}) {
    const { data } = await apiJson(id ? `/admin/users/${id}` : '/admin/users', {
      method: id ? 'PUT' : 'POST',
      json: payloadFrom(draft, {
        includePassword: !id || Boolean(draft.password),
        includeRole: !id,
        includeUnit: withUnit,
      }),
    })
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
