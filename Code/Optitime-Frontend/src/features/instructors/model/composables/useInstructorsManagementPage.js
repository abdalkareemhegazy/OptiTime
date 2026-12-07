import { storeToRefs } from 'pinia'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  buildDepartmentIndex,
  decorateInstructor,
  directoryTotals,
  filterInstructors,
} from '@/features/instructors/lib/instructorDirectory'
import { useInstructorsStore } from '@/features/instructors/model/stores/instructors.store'
import { useOrganizationStore } from '@/features/organization/model/stores/organization.store'
import { useSpecialitiesStore } from '@/features/specialities/model/stores/specialities.store'
import { facultyGroups, inFaculty } from '@/lib/facultyGroups'
import { useAuthStore } from '@/store/auth.store'
import { useSearchHandoff } from '@/features/search/lib/searchHandoff'

export function useInstructorsManagementPage() {
  const store = useInstructorsStore()
  const organization = useOrganizationStore()
  const specialities = useSpecialitiesStore()
  const authStore = useAuthStore()
  const { locale, t } = useI18n()
  const { instructors, initialized, loading, loadError } = storeToRefs(store)
  const { faculties } = storeToRefs(organization)
  const { specialities: specializations } = storeToRefs(specialities)
  store.ensureInitialized()

  // Instructor accounts are user accounts, so they follow the same permissions.
  const can = {
    create: computed(() => authStore.hasPermission('users.create')),
    update: computed(() => authStore.hasPermission('users.update')),
    delete: computed(() => authStore.hasPermission('users.delete')),
    createSpecialization: computed(() => authStore.hasPermission('specializations.create')),
  }

  const departmentIndex = computed(() => buildDepartmentIndex(faculties.value, locale.value))

  const views = computed(() =>
    instructors.value.map((row) =>
      decorateInstructor(row, { locale: locale.value, departmentIndex: departmentIndex.value }),
    ),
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
  const status = ref('all') // all | active | inactive
  const load = ref('all') // all | over | under | free | noAvailability
  const specialization = ref('')
  const sort = ref('name')

  const visible = computed(() =>
    filterInstructors(inScope.value, {
      query: search.value,
      status: status.value,
      load: load.value,
      specialization: specialization.value,
      sort: sort.value,
    }),
  )

  // What is on screen, so a college's page does not report the whole faculty
  // body back at it.
  const totals = computed(() => directoryTotals(inScope.value))
  const filtered = computed(
    () =>
      search.value.trim() !== '' ||
      status.value !== 'all' ||
      load.value !== 'all' ||
      Boolean(specialization.value),
  )

  /** Specializations that are actually in use, with how many teach under each. */
  const specializationOptions = computed(() => {
    const counts = new Map()
    for (const view of views.value) {
      if (!view.specializationId) continue
      const entry = counts.get(view.specializationId) ?? {
        id: view.specializationId,
        label: view.specializationName,
        count: 0,
      }
      entry.count += 1
      counts.set(view.specializationId, entry)
    }
    return [...counts.values()].sort((a, b) => b.count - a.count)
  })

  function clearFilters() {
    search.value = ''
    status.value = 'all'
    load.value = 'all'
    specialization.value = ''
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
    instructors,
    specializations,
    faculties,
    views,
    visible,
    totals,
    search,
    status,
    load,
    specialization,
    specializationOptions,
    sort,
    filtered,
    clearFilters,
    can,
  }
}
