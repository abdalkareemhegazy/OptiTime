import { storeToRefs } from 'pinia'
import { computed, ref } from 'vue'
import {
  calendarTotals,
  currentSemester as pickCurrent,
  decorateSemester,
  filterSemesters,
} from '@/features/semesters/lib/semesterCalendar'
import { useSemestersStore } from '@/features/semesters/model/stores/semesters.store'
import { useAuthStore } from '@/store/auth.store'
import { useSearchHandoff } from '@/features/search/lib/searchHandoff'

/** Today as YYYY-MM-DD, read once per page so every row measures against the same day. */
function todayKey() {
  const now = new Date()
  const month = String(now.getMonth() + 1).padStart(2, '0')
  const day = String(now.getDate()).padStart(2, '0')
  return `${now.getFullYear()}-${month}-${day}`
}

export function useSemestersManagementPage() {
  const store = useSemestersStore()
  const authStore = useAuthStore()

  const { semesters, initialized, loading, loadError } = storeToRefs(store)

  const can = {
    view: computed(() => authStore.hasPermission('semesters.view')),
    create: computed(() => authStore.hasPermission('semesters.create')),
    update: computed(() => authStore.hasPermission('semesters.update')),
    delete: computed(() => authStore.hasPermission('semesters.delete')),
  }

  store.ensureInitialized()

  const today = ref(todayKey())

  const codeById = computed(() => new Map(semesters.value.map((row) => [row.id, row.code])))

  const views = computed(() =>
    can.view.value
      ? semesters.value.map((row) =>
          decorateSemester(row, { today: today.value, codeById: codeById.value }),
        )
      : [],
  )

  const current = computed(() => pickCurrent(views.value))

  const search = ref('')
  // A result chosen in the top bar's search lands here with the same words.
  useSearchHandoff(search)
  const state = ref('all') // all | current | running | upcoming | finished
  const sort = ref('start')

  const visible = computed(() =>
    filterSemesters(views.value, {
      query: search.value,
      state: state.value,
      sort: sort.value,
    }),
  )

  const totals = computed(() => calendarTotals(views.value))

  const filtered = computed(() => search.value.trim() !== '' || state.value !== 'all')

  function clearFilters() {
    search.value = ''
    state.value = 'all'
  }

  return {
    initialized,
    loading,
    loadError,
    refresh: store.refresh,
    semesters,
    today,
    views,
    visible,
    current,
    totals,
    search,
    state,
    sort,
    filtered,
    clearFilters,
    can,
  }
}
