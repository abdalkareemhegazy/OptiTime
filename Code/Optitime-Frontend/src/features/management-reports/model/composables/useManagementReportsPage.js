import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { managementReportsService } from '@/features/management-reports/api/managementReports.service'
import {
  fillWeek,
  normalizeResource,
  normalizeRoom,
  normalizeSessionRow,
  normalizeViolation,
  normalizeWindow,
  reportErrorKey,
  violationGroups,
} from '@/features/management-reports/lib/managementWeek'
import { useAuthStore } from '@/store/auth.store'

/**
 * The reports themselves, one reading at a time.
 *
 * The page used to fire all six reports at once, on mount, for whichever term
 * the semesters store happened to list first — six requests to draw a page a
 * reader looks at one panel of, each able to fail into a blank block carrying
 * the HTTP layer's English sentence. It now asks for the reading being looked
 * at, remembers it, and keeps a refusal as a key its own language can answer.
 */

/** Each reading, the permission that opens it, and how it is fetched. */
export const REPORT_TABS = Object.freeze([
  { key: 'rooms', permission: 'reports.classroom_occupancy', icon: 'bi bi-building' },
  { key: 'labs', permission: 'reports.lab_utilization', icon: 'bi bi-eyedropper' },
  { key: 'week', permission: 'reports.study_hours', icon: 'bi bi-bar-chart-steps' },
  { key: 'peaks', permission: 'reports.peak_periods', icon: 'bi bi-activity' },
  { key: 'resources', permission: 'reports.resource_utilization', icon: 'bi bi-box-seam' },
  { key: 'compliance', permission: 'reports.compliance', icon: 'bi bi-shield-check' },
])

const FETCHERS = {
  rooms: (id) => managementReportsService.getClassroomOccupancy(id),
  labs: (id) => managementReportsService.getLabUtilization(id),
  week: (id) => managementReportsService.getStudyHours(id),
  peaks: (id) => managementReportsService.getPeakPeriods(id),
  resources: (id) => managementReportsService.getResources(id),
  compliance: (id) => managementReportsService.getCompliance(id),
}

export function useManagementReportsPage() {
  const { t, locale } = useI18n()

  /** Which name to lead with: the reader's own language. */
  const arabicFirst = computed(() => locale.value === 'ar')
  const route = useRoute()
  const router = useRouter()
  const authStore = useAuthStore()

  const semesters = ref([])
  const semesterId = ref('')
  const bootstrapping = ref(true)
  const bootError = ref(false)

  /** One slot per reading: what came back, whether it is in flight, why it failed. */
  const panels = reactive(
    Object.fromEntries(
      REPORT_TABS.map((tab) => [tab.key, { data: null, loading: false, error: '', term: '' }]),
    ),
  )

  const tabs = computed(() =>
    REPORT_TABS.filter((tab) => authStore.hasPermission(tab.permission)).map((tab) => ({
      ...tab,
      label: t(`pages.managementReports.tabs.${tab.key}`),
    })),
  )

  const forbidden = computed(() => tabs.value.length === 0)

  /** Which reading is open; the home screen links straight to one. */
  const active = ref('')

  const panel = computed(() => panels[active.value] ?? { data: null, loading: false, error: '' })

  const semester = computed(
    () => semesters.value.find((row) => row.id === semesterId.value) ?? null,
  )

  /** The term's state, taken from whichever reading is open. */
  const state = computed(() => `${panel.value.data?.state ?? ''}`)

  const published = computed(() => state.value === 'published')

  /* ---- The readings, shaped for the panels -------------------------------- */

  const rooms = computed(() =>
    (panels.rooms.data?.rooms ?? []).map((row) => normalizeRoom(row, arabicFirst.value)),
  )
  const roomTotals = computed(() => panels.rooms.data?.totals ?? null)

  const labRooms = computed(() =>
    (panels.labs.data?.rooms ?? []).map((row) => normalizeRoom(row, arabicFirst.value)),
  )
  const labTotals = computed(() => panels.labs.data?.totals ?? null)
  const misplaced = computed(() =>
    (panels.labs.data?.misplaced ?? []).map((row) => normalizeSessionRow(row, arabicFirst.value)),
  )

  const week = computed(() =>
    fillWeek(panels.week.data?.days ?? [], panels.week.data?.frame?.days ?? []),
  )
  const hourProfile = computed(() => panels.week.data?.hours ?? [])
  const weekTotals = computed(() => panels.week.data?.totals ?? null)

  const windows = computed(() => (panels.peaks.data?.windows ?? []).map(normalizeWindow))

  const resources = computed(() =>
    (panels.resources.data?.resources ?? []).map((row) =>
      normalizeResource(row, arabicFirst.value),
    ),
  )
  const resourceTotals = computed(() => panels.resources.data?.totals ?? null)

  const violations = computed(() =>
    (panels.compliance.data?.violations ?? []).map((row) =>
      normalizeViolation(row, arabicFirst.value),
    ),
  )
  const findings = computed(() => violationGroups(violations.value))
  const complianceTotals = computed(() => panels.compliance.data?.totals ?? null)

  /* ---- Fetching ----------------------------------------------------------- */

  /**
   * Reads one panel, unless the same term's answer is already in hand.
   *
   * @param {string} key
   * @param {boolean} [force] read again even if the answer is cached
   */
  async function loadPanel(key, force = false) {
    const slot = panels[key]
    if (!slot || !FETCHERS[key]) return
    if (!force && slot.data && slot.term === semesterId.value) return

    slot.loading = true
    slot.error = ''
    try {
      slot.data = await FETCHERS[key](semesterId.value)
      slot.term = semesterId.value
    } catch (error) {
      // Never the HTTP layer's own sentence: this page is read in Arabic.
      slot.error = reportErrorKey(error)
      slot.data = null
    } finally {
      slot.loading = false
    }
  }

  function select(key) {
    if (!tabs.value.some((tab) => tab.key === key)) return
    active.value = key
    // The chosen reading stays in the address, so a link to one is a link to it.
    router.replace({ name: 'management-reports', query: { ...route.query, focus: key } })
    loadPanel(key)
  }

  function selectSemester(id) {
    const next = `${id ?? ''}`.trim()
    if (!next || next === semesterId.value) return
    semesterId.value = next
  }

  function refresh() {
    if (active.value) loadPanel(active.value, true)
  }

  async function bootstrap() {
    bootstrapping.value = true
    bootError.value = false
    try {
      const rows = await managementReportsService.getSemesters()
      semesters.value = rows
      // The running term, not whichever one a list happened to start with.
      const running = rows.find((row) => row.is_active) ?? rows[0] ?? null
      semesterId.value = running?.id ? `${running.id}` : ''
    } catch {
      bootError.value = true
      semesters.value = []
    } finally {
      bootstrapping.value = false
    }

    const wanted = `${route.query.focus ?? ''}`.trim()
    const first = tabs.value[0]?.key ?? ''
    active.value = tabs.value.some((tab) => tab.key === wanted) ? wanted : first
    if (active.value) loadPanel(active.value)
  }

  // Changing the term invalidates nothing but forces the open reading to be
  // taken again; the others are read when they are opened.
  watch(semesterId, () => {
    for (const tab of REPORT_TABS) panels[tab.key].term = ''
    if (active.value) loadPanel(active.value, true)
  })

  onMounted(bootstrap)

  return {
    semesters,
    semesterId,
    semester,
    bootstrapping,
    bootError,
    tabs,
    forbidden,
    active,
    panel,
    state,
    published,
    rooms,
    roomTotals,
    labRooms,
    labTotals,
    misplaced,
    week,
    hourProfile,
    weekTotals,
    windows,
    resources,
    resourceTotals,
    violations,
    findings,
    complianceTotals,
    select,
    selectSemester,
    refresh,
  }
}
