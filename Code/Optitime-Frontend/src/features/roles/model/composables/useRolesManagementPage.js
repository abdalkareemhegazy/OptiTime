import { storeToRefs } from 'pinia'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { buildCatalog, coverageOf } from '@/features/roles/lib/permissionCatalog'
import {
  roleAltName,
  roleBlurb,
  roleIcon,
  roleName,
  safeColor,
  sortRoles,
} from '@/features/roles/lib/roleIdentity'
import { useRolesStore } from '@/features/roles/model/stores/roles.store'
import { useAuthStore } from '@/store/auth.store'
import { initialsOf } from '@/lib/names'

export function useRolesManagementPage() {
  const store = useRolesStore()
  const authStore = useAuthStore()
  const { t, te, locale } = useI18n()
  const { roles, permissionRecords, initialized, loading, loadError } = storeToRefs(store)
  store.ensureInitialized()

  const can = {
    create: computed(() => authStore.hasPermission('roles.create')),
    update: computed(() => authStore.hasPermission('roles.update')),
    delete: computed(() => authStore.hasPermission('roles.delete')),
  }

  const catalog = computed(() => buildCatalog(permissionRecords.value))

  /** Everything a role card, the matrix and the dialogs show, computed once. */
  const views = computed(() => {
    const i18n = { t, te, locale: locale.value }
    return sortRoles(roles.value).map((role) => {
      const name = roleName(role, i18n)
      const granted = new Set(role.permissions)
      return {
        id: role.id,
        role,
        name,
        altName: roleAltName(role, i18n),
        blurb: roleBlurb(role, i18n),
        icon: roleIcon(role.code),
        initials: initialsOf(name),
        color: safeColor(role.sidebar_color),
        granted,
        coverage: coverageOf(granted, catalog.value),
        isOwn: role.code === authStore.roleKey,
        // Why deleting is not offered, if it is not.
        deleteBlock: role.is_system ? 'system' : role.users_count > 0 ? 'members' : '',
      }
    })
  })

  const search = ref('')
  const query = computed(() => search.value.trim().toLowerCase())

  const filteredViews = computed(() => {
    if (!query.value) return views.value
    return views.value.filter((view) =>
      [view.name, view.altName, view.role.code, view.blurb].some((value) =>
        String(value || '')
          .toLowerCase()
          .includes(query.value),
      ),
    )
  })

  const stats = computed(() => ({
    roles: roles.value.length,
    custom: roles.value.filter((role) => !role.is_system).length,
    members: roles.value.reduce((sum, role) => sum + role.users_count, 0),
    permissions: catalog.value.total,
  }))

  return {
    initialized,
    loading,
    loadError,
    refresh: store.refresh,
    deleteRole: store.deleteRole,
    catalog,
    views,
    filteredViews,
    search,
    query,
    stats,
    can,
  }
}
