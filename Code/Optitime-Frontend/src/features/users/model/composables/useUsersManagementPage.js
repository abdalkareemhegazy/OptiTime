import { storeToRefs } from 'pinia'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useFresh } from '@/api/useFresh'
import { useList } from '@/api/useList'
import { useOrganizationStore } from '@/features/organization/model/stores/organization.store'
import { useUnitsStore } from '@/features/organization/model/stores/units.store'
import { roleName } from '@/features/roles/lib/roleIdentity'
import { useSearchHandoff } from '@/features/search/lib/searchHandoff'
import { usersService } from '@/features/users/api/users.service'
import {
  PROFILE_ROLES,
  buildDepartmentIndex,
  decorateUser,
  mapUser,
} from '@/features/users/lib/userDirectory'
import { useAuthStore } from '@/store/auth.store'

const NO_TOTALS = { all: 0, staff: 0, instructors: 0, students: 0, active: 0, never: 0 }

export function useUsersManagementPage() {
  const organization = useOrganizationStore()
  const authStore = useAuthStore()
  const { t, te, locale } = useI18n()

  const can = {
    create: computed(() => authStore.hasPermission('users.create')),
    update: computed(() => authStore.hasPermission('users.update')),
    delete: computed(() => authStore.hasPermission('users.delete')),
  }

  /* ---- One page of accounts -------------------------------------------------- */

  const search = ref('')
  // A result chosen in the top bar's search lands here with the same words.
  useSearchHandoff(search)
  const scope = ref('staff')
  const status = ref('all')
  const roleFilter = ref('')
  const sort = ref('name')
  // Another kind of account opens in other roles.
  watch(scope, () => (roleFilter.value = ''), { flush: 'sync' })

  const list = useList(
    '/admin/users',
    { q: search, scope, status, role: roleFilter, sort },
    { storageKey: 'users' },
  )
  const filtered = computed(
    () => search.value.trim() !== '' || status.value !== 'all' || Boolean(roleFilter.value),
  )
  const totals = computed(() => list.data.value?.totals ?? NO_TOTALS)

  function clearFilters() {
    search.value = ''
    status.value = 'all'
    roleFilter.value = ''
  }

  /* ---- What the rows and the editor name ------------------------------------- */

  // The structure supplies the faculty and department names beside each account.
  const { faculties } = storeToRefs(organization)
  organization.ensureInitialized()
  const departmentIndex = computed(() => buildDepartmentIndex(faculties.value, locale.value))

  // The administrative units, for the account editor's field and each row's
  // office; left out for someone who cannot read them.
  const unitsStore = useUnitsStore()
  const { units } = storeToRefs(unitsStore)
  if (authStore.hasPermission('administrative_units.view')) unitsStore.ensureInitialized()
  const unitIndex = computed(() => new Map(units.value.map((row) => [row.id, row])))

  const { data: roleRows, reload: reloadRoles } = useFresh('/admin/roles')
  const roles = computed(() => (Array.isArray(roleRows.value) ? roleRows.value : []))
  /** Roles an account can be given here; the rest are set on their own pages. */
  const assignableRoles = computed(() =>
    roles.value.filter((role) => !PROFILE_ROLES.includes(role.code)),
  )
  /** The roles held in the kind of account shown, for the role filter. */
  const roleFilterOptions = computed(() =>
    (list.data.value?.roles ?? []).map((role) => ({
      code: role.code,
      count: role.count,
      label: roleName(role, { t, te, locale: locale.value }),
    })),
  )

  function viewOf(row) {
    return decorateUser(mapUser(row, departmentIndex.value), {
      locale: locale.value,
      t,
      te,
      currentUserId: authStore.user?.id ?? '',
      departmentIndex: departmentIndex.value,
      unitIndex: unitIndex.value,
    })
  }
  const views = computed(() => list.rows.value.map(viewOf))

  /** One account as it stands now, for a dialog whose row may be out of date. */
  async function freshView(id) {
    return viewOf(await usersService.getUser(id))
  }

  function refresh() {
    reloadRoles()
    return list.reload()
  }

  return {
    can,
    list,
    views,
    totals,
    refresh,
    freshView,
    search,
    scope,
    status,
    roleFilter,
    roleFilterOptions,
    sort,
    filtered,
    clearFilters,
    roles,
    assignableRoles,
    faculties,
    units,
  }
}
