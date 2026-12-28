import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { useToast } from 'vue-toastification'
import { availabilityOverviewService } from '@/features/availability-overview/api/availabilityOverview.service'
import {
  decorate,
  departmentsOf,
  filterRows,
  heatGrid,
  KEY,
  overviewErrorKey,
} from '@/features/availability-overview/lib/overview'
import { countKey } from '@/lib/countKey'
import { useTermPage } from '@/lib/useTermPage'
import { useAuthStore } from '@/store/auth.store'

/**
 * The teachers' availability for a term, for whoever builds the timetable
 * or oversees the teachers (Phase 6, step 2): who has handed in their week,
 * the week of each, when they are free between them, and reminders.
 */
export function useAvailabilityOverview() {
  const authStore = useAuthStore()
  const route = useRoute()
  const router = useRouter()
  const { t, locale } = useI18n()
  const toast = useToast()

  const { data, loading, turning, failed, error, reload, onceShown, asked, switchTerm } =
    useTermPage((semesterId, get) => availabilityOverviewService.overview(semesterId, get))
  const loadError = computed(() => (failed.value ? overviewErrorKey(error.value) : ''))
  const reminding = ref('')

  const status = ref('all')
  const department = ref('')
  const query = ref('')
  const sort = ref('status')

  /** One teacher's week, in the side panel. */
  const panel = ref({ open: false, loading: false, error: '', week: null, row: null })

  const can = computed(() => ({
    remind:
      Boolean(data.value?.can?.remind) && authStore.hasPermission('instructor_availability.remind'),
  }))

  const term = computed(() => data.value?.term ?? null)
  const terms = computed(() => data.value?.terms ?? [])
  const counts = computed(() => data.value?.counts ?? null)
  const rows = computed(() => (data.value?.rows ?? []).map((row) => decorate(row, locale.value)))
  const departments = computed(() => departmentsOf(rows.value))
  const visible = computed(() =>
    filterRows(rows.value, {
      status: status.value,
      department: department.value,
      query: query.value,
      sort: sort.value,
    }),
  )
  const heat = computed(() => heatGrid(data.value?.heat))
  const outstanding = computed(() => rows.value.filter((row) => row.status !== 'submitted'))

  // A notice or a link may point at one teacher's week.
  onceShown(() => {
    const row = rows.value.find((item) => item.id === route.query.instructor)
    if (row) openWeek(row)
  })

  watch(asked, () => {
    status.value = 'all'
  })

  /* ---- One teacher's week ------------------------------------------------------------- */

  async function openWeek(row) {
    if (!term.value) return
    panel.value = { open: true, loading: true, error: '', week: null, row }
    try {
      const week = await availabilityOverviewService.week(row.id, term.value.id)
      if (panel.value.row?.id === row.id) panel.value = { ...panel.value, loading: false, week }
    } catch (error) {
      if (panel.value.row?.id === row.id) {
        panel.value = { ...panel.value, loading: false, error: overviewErrorKey(error) }
      }
    }
  }

  function closeWeek() {
    panel.value = { ...panel.value, open: false }
    if (route.query.instructor) {
      const next = { ...route.query }
      delete next.instructor
      router.replace({ query: next })
    }
  }

  /* ---- Reminders --------------------------------------------------------------------------- */

  /** Everyone who has not handed in (`ids` null), or the ones named. */
  async function remind(ids = null) {
    if (!can.value.remind || reminding.value || !term.value) return
    reminding.value = ids ? ids.join(',') : 'all'
    try {
      const result = await availabilityOverviewService.remind(term.value.id, ids)
      const sent = result.reminded.length
      const recent = result.skipped.filter((item) => item.reason === 'recent').length
      if (sent) {
        toast.success(t(countKey(`${KEY}.toasts.reminded`, sent), { count: sent }))
      } else {
        toast.info(t(recent ? `${KEY}.toasts.alreadyReminded` : `${KEY}.toasts.nobody`))
      }
      await reload()
      if (panel.value.open && panel.value.row) {
        const row = rows.value.find((item) => item.id === panel.value.row.id)
        if (row) openWeek(row)
      }
    } catch (error) {
      toast.error(t(overviewErrorKey(error, 'remind')))
    } finally {
      reminding.value = ''
    }
  }

  function clearFilters() {
    status.value = 'all'
    department.value = ''
    query.value = ''
  }

  return {
    loading,
    turning,
    loadError,
    data,
    term,
    terms,
    counts,
    rows,
    visible,
    departments,
    heat,
    outstanding,
    can,
    reminding,
    status,
    department,
    query,
    sort,
    panel,
    reload,
    switchTerm,
    openWeek,
    closeWeek,
    remind,
    clearFilters,
  }
}
