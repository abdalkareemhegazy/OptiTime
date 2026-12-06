import { storeToRefs } from 'pinia'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  decorateDepartment,
  decorateFaculty,
  filterStructure,
  structureTotals,
} from '@/features/organization/lib/orgStructure'
import { useOrganizationStore } from '@/features/organization/model/stores/organization.store'
import { useAuthStore } from '@/store/auth.store'
import { useSearchHandoff } from '@/features/search/lib/searchHandoff'

export function useOrganizationPage() {
  const store = useOrganizationStore()
  const authStore = useAuthStore()
  const { locale } = useI18n()
  const { faculties, orphanDepartments, initialized, loading, loadError } = storeToRefs(store)
  store.ensureInitialized()

  const can = {
    createFaculty: computed(() => authStore.hasPermission('faculties.create')),
    updateFaculty: computed(() => authStore.hasPermission('faculties.update')),
    deleteFaculty: computed(() => authStore.hasPermission('faculties.delete')),
    createDepartment: computed(() => authStore.hasPermission('departments.create')),
    updateDepartment: computed(() => authStore.hasPermission('departments.update')),
    deleteDepartment: computed(() => authStore.hasPermission('departments.delete')),
  }

  const search = ref('')
  // A result chosen in the top bar's search lands here with the same words.
  useSearchHandoff(search)
  const status = ref('all') // all | active | inactive
  const sort = ref('code') // code | departments | courses | members
  const query = computed(() => search.value.trim().toLowerCase())

  /** Everything the cards, the tree and the dialogs show, computed once. */
  const views = computed(() =>
    filterStructure(faculties.value, {
      query: search.value,
      status: status.value,
      sort: sort.value,
      locale: locale.value,
    }).map((faculty) => decorateFaculty(faculty, locale.value)),
  )

  // Departments whose faculty was removed: surfaced so they can be moved.
  const orphans = computed(() =>
    orphanDepartments.value.map((department) => decorateDepartment(department, locale.value)),
  )

  const totals = computed(() => structureTotals(faculties.value))
  const filtered = computed(() => query.value !== '' || status.value !== 'all')

  return {
    initialized,
    loading,
    loadError,
    refresh: store.refresh,
    faculties,
    views,
    orphans,
    totals,
    search,
    query,
    status,
    sort,
    filtered,
    can,
  }
}
