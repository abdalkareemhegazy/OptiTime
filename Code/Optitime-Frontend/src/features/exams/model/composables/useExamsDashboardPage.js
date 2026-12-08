import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import { examsService } from '@/features/exams/api/exams.service'
import {
  filterSessions,
  normalizeSession,
  sortSessions,
  summarize,
} from '@/features/exams/lib/examSessions'
import { useAuthStore } from '@/store/auth.store'

/**
 * The exams officer's work queue.
 *
 * The page this replaces printed truncated ids under headings called "section"
 * and "session", so the one thing it showed about a sitting was unreadable. It
 * could not say how far along any of them were, and a load that failed looked
 * like a term with nothing in it.
 */
export function useExamsDashboardPage() {
  const { t, locale } = useI18n()
  const router = useRouter()
  const authStore = useAuthStore()

  const loading = ref(true)
  const loadError = ref(false)
  const state = ref('')

  const semesters = ref([])
  const semesterId = ref('')
  const rawSessions = ref([])
  const filters = ref({ status: 'all', search: '' })

  const can = {
    view: computed(() => authStore.hasPermission('exam_sessions.view')),
    grade: computed(() => authStore.hasPermission('exam_grades.update')),
    close: computed(() => authStore.hasPermission('exam_sessions.update')),
  }

  const semester = computed(
    () => semesters.value.find((row) => row.id === semesterId.value) ?? null,
  )

  const allSessions = computed(() =>
    rawSessions.value.map((row) => normalizeSession(row, locale.value === 'ar')),
  )
  const sessions = computed(() => sortSessions(filterSessions(allSessions.value, filters.value)))
  const summary = computed(() => summarize(allSessions.value))

  const isFiltered = computed(
    () => filters.value.status !== 'all' || filters.value.search.trim() !== '',
  )

  /** What the page should be showing, decided once rather than at each branch. */
  const view = computed(() => {
    if (!can.view.value) return 'forbidden'
    if (loading.value) return 'loading'
    if (loadError.value) return 'error'
    if (!semesters.value.length) return 'no-terms'
    if (state.value === 'not_published') return 'not-published'
    if (!allSessions.value.length) return 'empty'
    if (!sessions.value.length) return 'filtered-empty'
    return 'list'
  })

  async function loadSessions() {
    if (!semesterId.value) {
      rawSessions.value = []
      return
    }
    const result = await examsService.getSessions(semesterId.value)
    state.value = result.state
    rawSessions.value = result.sessions
  }

  async function load() {
    loading.value = true
    loadError.value = false
    try {
      const terms = await examsService.getSemesters()
      semesters.value = terms.map((row) => ({ ...row, id: `${row.id}` }))
      if (!semesterId.value || !semesters.value.some((row) => row.id === semesterId.value)) {
        semesterId.value =
          semesters.value.find((row) => row.is_active)?.id ?? semesters.value[0]?.id ?? ''
      }
      await loadSessions()
      return true
    } catch {
      // A term that could not be fetched is not a term with no exams in it.
      loadError.value = true
      semesters.value = []
      rawSessions.value = []
      state.value = ''
      return false
    } finally {
      loading.value = false
    }
  }

  onMounted(() => {
    if (can.view.value) load()
    else loading.value = false
  })

  async function selectSemester(id) {
    const next = `${id || ''}`.trim()
    if (!next || next === semesterId.value) return
    semesterId.value = next
    loading.value = true
    loadError.value = false
    try {
      await loadSessions()
    } catch {
      loadError.value = true
      rawSessions.value = []
    } finally {
      loading.value = false
    }
  }

  function setFilter(name, value) {
    filters.value = { ...filters.value, [name]: value }
  }

  function clearFilters() {
    filters.value = { status: 'all', search: '' }
  }

  /** The sheet is a page of its own, opened on the sitting being worked. */
  function openSheet(session) {
    if (!session?.sessionId) return
    router.push({ name: 'exams-session-grades', query: { session: session.sessionId } })
  }

  function dayLabel(day) {
    const value = `${day || ''}`.trim().toLowerCase()
    return value ? t(`common.days.${value}`) : ''
  }

  return {
    loading,
    loadError,
    state,
    view,
    semesters,
    semesterId,
    semester,
    sessions,
    allSessions,
    summary,
    filters,
    isFiltered,
    can,
    selectSemester,
    setFilter,
    clearFilters,
    openSheet,
    dayLabel,
    retry: load,
  }
}
