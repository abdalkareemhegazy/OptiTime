import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { useOrganizationStore } from '@/features/organization/model/stores/organization.store'
import { usersService } from '@/features/users/api/users.service'
import { PROFILE_ROLES } from '@/features/users/lib/userDirectory'

export const useUsersStore = defineStore('users', () => {
  const users = ref([])
  const roles = ref([])
  const initialized = ref(false)
  const loading = ref(false)
  const loadError = ref(false)
  let loadPromise = null

  /** Roles an account can be given here; the rest are set on their own pages. */
  const assignableRoles = computed(() =>
    roles.value.filter((role) => !PROFILE_ROLES.includes(role.code)),
  )

  async function refresh() {
    loading.value = true
    loadError.value = false
    try {
      // The structure supplies the faculty and department names beside each account.
      const organization = useOrganizationStore()
      const [userRows, roleRows] = await Promise.all([
        usersService.getUsers(),
        usersService.getRoles(),
        organization.ensureInitialized(),
      ])
      users.value = userRows
      roles.value = roleRows
      initialized.value = true
      return true
    } catch {
      loadError.value = true
      return false
    } finally {
      loading.value = false
    }
  }

  function ensureInitialized() {
    if (initialized.value) return Promise.resolve(true)
    if (!loadPromise) loadPromise = refresh().finally(() => (loadPromise = null))
    return loadPromise
  }

  function payloadFrom(draft, { includePassword, includeRole }) {
    const payload = {
      full_name: draft.name.trim(),
      name_en: draft.name_en.trim() || null,
      email: draft.email.trim().toLowerCase(),
      phone: draft.phone.trim() || null,
      username: draft.username.trim() || null,
      department_id: draft.department_id || null,
    }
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

  /** Throws the API error on failure; the caller turns it into a message. */
  async function saveUser(id, draft, { refreshAfter = true } = {}) {
    const payload = payloadFrom(draft, {
      includePassword: !id || Boolean(draft.password),
      includeRole: !id,
    })
    const saved = id
      ? await usersService.updateUser(id, payload)
      : await usersService.createUser(payload)
    if (refreshAfter) await refresh()
    return saved
  }

  /** Replaces the roles an account holds; the server asks to confirm who you are. */
  async function saveRoles(id, assignments, primaryRoleId) {
    const saved = await usersService.saveUserRoles(id, { assignments, primaryRoleId })
    await refresh()
    return saved
  }

  async function removeUser(id) {
    await usersService.deleteUser(id)
    await refresh()
  }

  return {
    users,
    roles,
    assignableRoles,
    initialized,
    loading,
    loadError,
    refresh,
    ensureInitialized,
    saveUser,
    saveRoles,
    removeUser,
  }
})
