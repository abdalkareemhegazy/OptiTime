import { storeToRefs } from 'pinia'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useOrganizationStore } from '@/features/organization/model/stores/organization.store'
import {
  buildDepartmentIndex,
  decorateUser,
  directoryTotals,
  filterUsers,
  mapUser,
} from '@/features/users/lib/userDirectory'
import { useUsersStore } from '@/features/users/model/stores/users.store'
import { useAuthStore } from '@/store/auth.store'
import { useSearchHandoff } from '@/features/search/lib/searchHandoff'

export function useUsersManagementPage() {
  const store = useUsersStore()
  const organization = useOrganizationStore()
  const authStore = useAuthStore()
  const { t, te, locale } = useI18n()
  const { users, roles, assignableRoles, initialized, loading, loadError } = storeToRefs(store)
  const { faculties } = storeToRefs(organization)
  store.ensureInitialized()

  const can = {
    create: computed(() => authStore.hasPermission('users.create')),
    update: computed(() => authStore.hasPermission('users.update')),
    delete: computed(() => authStore.hasPermission('users.delete')),
  }

  const departmentIndex = computed(() => buildDepartmentIndex(faculties.value, locale.value))

  /** Every account, decorated once for the list, the editor and the dialogs. */
  const views = computed(() => {
    const context = {
      locale: locale.value,
      t,
      te,
      currentUserId: authStore.user?.id ?? '',
      departmentIndex: departmentIndex.value,
    }
    return users.value.map((row) => decorateUser(mapUser(row, departmentIndex.value), context))
  })

  const search = ref('')
  // A result chosen in the top bar's search lands here with the same words.
  useSearchHandoff(search)
  const scope = ref('staff') // all | staff | instructor | student
  const status = ref('all') // all | active | inactive | never
  const roleFilter = ref('')
  const sort = ref('name')

  const visible = computed(() =>
    filterUsers(views.value, {
      query: search.value,
      scope: scope.value,
      status: status.value,
      role: roleFilter.value,
      sort: sort.value,
    }),
  )

  const totals = computed(() => directoryTotals(views.value))
  const filtered = computed(
    () => search.value.trim() !== '' || status.value !== 'all' || Boolean(roleFilter.value),
  )

  /** Roles present in the current scope, for the role filter. */
  const roleFilterOptions = computed(() => {
    const counts = new Map()
    for (const view of views.value) {
      if (scope.value === 'staff' && view.hasProfile) continue
      if (
        (scope.value === 'instructor' || scope.value === 'student') &&
        view.roleCode !== scope.value
      )
        continue
      const entry = counts.get(view.roleCode) ?? {
        code: view.roleCode,
        label: view.roleName,
        count: 0,
      }
      entry.count += 1
      counts.set(view.roleCode, entry)
    }
    return [...counts.values()].sort((a, b) => b.count - a.count)
  })

  function clearFilters() {
    search.value = ''
    status.value = 'all'
    roleFilter.value = ''
  }

  return {
    initialized,
    loading,
    loadError,
    refresh: store.refresh,
    users,
    roles,
    assignableRoles,
    faculties,
    views,
    visible,
    totals,
    search,
    scope,
    status,
    roleFilter,
    roleFilterOptions,
    sort,
    filtered,
    clearFilters,
    can,
  }
}
