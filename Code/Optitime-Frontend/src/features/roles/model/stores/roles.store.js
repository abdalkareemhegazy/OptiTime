import { defineStore } from 'pinia'
import { shallowRef } from 'vue'
import { useShelf } from '@/api/useShelf'
import { rolesService } from '@/features/roles/api/roles.service'
import { useAuthStore } from '@/store/auth.store'

export const useRolesStore = defineStore('roles', () => {
  const authStore = useAuthStore()
  const roles = shallowRef([])
  const permissionRecords = shallowRef([])

  const { initialized, loading, loadError, refresh, ensureInitialized } = useShelf(
    (get) => Promise.all([rolesService.getRoles(get), rolesService.getPermissionsCatalog(get)]),
    ([roleRows, permissionRows]) => {
      roles.value = roleRows
      permissionRecords.value = permissionRows
    },
    [[], []],
  )

  function permissionIds(codes) {
    const wanted = new Set(codes)
    return permissionRecords.value
      .filter((record) => wanted.has(record.code))
      .map((record) => record.id)
  }

  function payloadFrom(draft) {
    return {
      code: draft.code.trim().toLowerCase(),
      name_ar: draft.name_ar.trim(),
      name_en: draft.name_en.trim(),
      sidebar_color: draft.sidebar_color,
      description: draft.description.trim() || null,
      is_active: Boolean(draft.is_active),
      scope_level: draft.scope_level,
      requires_two_factor: Boolean(draft.requires_two_factor),
      permission_ids: permissionIds(draft.permissions),
    }
  }

  /**
   * Keeps the signed-in user's menu and colour in step when a role they hold
   * changes. An account can hold several roles, so the session is read again
   * from the server rather than patched from one of them.
   */
  function syncSession(previous) {
    if (!authStore.user || !previous) return
    const holdsIt =
      authStore.roles.some((assignment) => assignment.roleId === previous.id) ||
      authStore.roleKey === previous.code
    if (holdsIt) authStore.restoreSession()
  }

  /** Throws the API error on failure; the caller turns it into a message. */
  async function createRole(draft) {
    const created = await rolesService.createRole(payloadFrom(draft))
    roles.value = [...roles.value, created]
    return created
  }

  async function updateRole(roleId, draft) {
    const previous = roles.value.find((role) => role.id === roleId)
    const updated = await rolesService.updateRole(roleId, payloadFrom(draft))
    roles.value = roles.value.map((role) => (role.id === roleId ? updated : role))
    syncSession(previous)
    return updated
  }

  async function deleteRole(roleId) {
    await rolesService.deleteRole(roleId)
    roles.value = roles.value.filter((role) => role.id !== roleId)
  }

  return {
    roles,
    permissionRecords,
    initialized,
    loading,
    loadError,
    refresh,
    ensureInitialized,
    createRole,
    updateRole,
    deleteRole,
  }
})
