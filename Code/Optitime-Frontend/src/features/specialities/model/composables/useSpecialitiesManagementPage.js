import { storeToRefs } from 'pinia'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  decorateSpeciality,
  directoryTotals,
  filterSpecialities,
  moveTargets,
} from '@/features/specialities/lib/specialityDirectory'
import { useSpecialitiesStore } from '@/features/specialities/model/stores/specialities.store'
import { useAuthStore } from '@/store/auth.store'
import { useSearchHandoff } from '@/features/search/lib/searchHandoff'

export function useSpecialitiesManagementPage() {
  const store = useSpecialitiesStore()
  const authStore = useAuthStore()
  const { locale } = useI18n()

  const { specialities, initialized, loading, loadError } = storeToRefs(store)

  const can = {
    view: computed(() => authStore.hasPermission('specializations.view')),
    create: computed(() => authStore.hasPermission('specializations.create')),
    update: computed(() => authStore.hasPermission('specializations.update')),
    delete: computed(() => authStore.hasPermission('specializations.delete')),
    // The cards link to the staff standing on each speciality.
    seeInstructors: computed(() => authStore.hasPermission('users.view')),
  }

  store.ensureInitialized()

  const views = computed(() =>
    can.view.value
      ? specialities.value.map((row) => decorateSpeciality(row, { locale: locale.value }))
      : [],
  )

  const search = ref('')
  // A result chosen in the top bar's search lands here with the same words.
  useSearchHandoff(search)
  const state = ref('all') // all | staffed | empty | retired | stranded
  const sort = ref('code')

  const visible = computed(() =>
    filterSpecialities(views.value, {
      query: search.value,
      state: state.value,
      sort: sort.value,
    }),
  )

  const totals = computed(() => directoryTotals(views.value))

  const filtered = computed(() => search.value.trim() !== '' || state.value !== 'all')

  function clearFilters() {
    search.value = ''
    state.value = 'all'
  }

  /** Where the staff of one speciality could go, for the delete dialog. */
  function targetsFor(specialityId) {
    return moveTargets(views.value, specialityId)
  }

  return {
    initialized,
    loading,
    loadError,
    refresh: store.refresh,
    specialities,
    views,
    visible,
    totals,
    search,
    state,
    sort,
    filtered,
    clearFilters,
    targetsFor,
    can,
  }
}
