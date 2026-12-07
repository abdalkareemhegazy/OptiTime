import { storeToRefs } from 'pinia'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useOrganizationStore } from '@/features/organization/model/stores/organization.store'
import {
  buildDepartmentIndex,
  decorateStudent,
  directoryTotals,
  filterStudents,
  yearOptions,
} from '@/features/students/lib/studentDirectory'
import { useStudentsStore } from '@/features/students/model/stores/students.store'
import { facultyGroups, inFaculty } from '@/lib/facultyGroups'
import { useAuthStore } from '@/store/auth.store'
import { useSearchHandoff } from '@/features/search/lib/searchHandoff'

export function useStudentsManagementPage() {
  const store = useStudentsStore()
  const organization = useOrganizationStore()
  const authStore = useAuthStore()
  const { locale, t } = useI18n()
  const { students, initialized, loading, loadError } = storeToRefs(store)
  const { faculties } = storeToRefs(organization)
  store.ensureInitialized()

  // Student accounts are user accounts, so they follow the same permissions.
  const can = {
    create: computed(() => authStore.hasPermission('users.create')),
    update: computed(() => authStore.hasPermission('users.update')),
    delete: computed(() => authStore.hasPermission('users.delete')),
  }

  const departmentIndex = computed(() => buildDepartmentIndex(faculties.value, locale.value))

  const views = computed(() =>
    students.value.map((row) => decorateStudent(row, { departmentIndex: departmentIndex.value })),
  )

  /** '' is the gateway: no college picked, so the boxes stand in for the list. */
  const facultyId = ref('')

  // Nothing to group means nothing to choose between, so the page falls
  // through to the list and its own empty state.
  const canGroupByFaculty = computed(() => faculties.value.length > 0 && views.value.length > 0)

  const groups = computed(() =>
    facultyGroups(views.value, faculties.value, {
      locale: locale.value,
      sharedName: t('common.faculty.sharedPeople'),
      countIf: (view) => view.is_active === false,
    }),
  )

  const inScope = computed(() => inFaculty(views.value, facultyId.value))

  const search = ref('')
  // A result chosen in the top bar's search lands here with the same words.
  useSearchHandoff(search)
  const status = ref('all') // all | regular | suspended | graduated | inactive
  const placement = ref('all') // all | ready | blocked | graduating | finished
  const department = ref('')
  const year = ref('')
  const sort = ref('name')

  const visible = computed(() =>
    filterStudents(inScope.value, {
      query: search.value,
      status: status.value,
      placement: placement.value,
      department: department.value,
      year: year.value,
      sort: sort.value,
    }),
  )

  // What is on screen, not the whole student body.
  const totals = computed(() => directoryTotals(inScope.value))
  const years = computed(() => yearOptions(views.value))
  const filtered = computed(
    () =>
      search.value.trim() !== '' ||
      status.value !== 'all' ||
      placement.value !== 'all' ||
      Boolean(department.value) ||
      Boolean(year.value),
  )

  /** Departments that actually hold students, with how many are in each. */
  const departmentOptions = computed(() => {
    const counts = new Map()
    for (const view of views.value) {
      if (!view.departmentId) continue
      const entry = counts.get(view.departmentId) ?? {
        id: view.departmentId,
        label: view.departmentName,
        faculty: view.facultyName,
        count: 0,
      }
      entry.count += 1
      counts.set(view.departmentId, entry)
    }
    return [...counts.values()].sort((a, b) => b.count - a.count)
  })

  function clearFilters() {
    search.value = ''
    status.value = 'all'
    placement.value = 'all'
    department.value = ''
    year.value = ''
  }

  return {
    facultyId,
    canGroupByFaculty,
    groups,
    inScope,
    initialized,
    loading,
    loadError,
    refresh: store.refresh,
    students,
    faculties,
    views,
    visible,
    totals,
    years,
    search,
    status,
    placement,
    department,
    departmentOptions,
    year,
    sort,
    filtered,
    clearFilters,
    can,
  }
}
