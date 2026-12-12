import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { buildTerm } from '@/features/dashboard/api/coordinatorDashboard.service'
import { examsService } from '@/features/exams/api/exams.service'
import { normalizeSession, summarize } from '@/features/exams/lib/examSessions'

/**
 * The exams officer's home screen.
 *
 * This role holds none of audit_logs.view, schedules.view, instructor.* or
 * student.*, so it fell past every branch of the dashboard and was shown a
 * greeting and a row of shortcuts — the same way a coordinator, an instructor
 * and a student each were before them.
 *
 * What an officer opens a home screen for is narrow: how much of the term is
 * marked, and which sittings are worth picking up next. It is built from the
 * same two endpoints the exams queue uses, so the two can never disagree.
 */
export function useExamsOfficeDashboard() {
  const { locale } = useI18n()

  const isLoading = ref(true)
  const hasError = ref(false)
  const state = ref('')
  const semester = ref(null)
  const rawSessions = ref([])

  const sessions = computed(() =>
    rawSessions.value.map((row) => normalizeSession(row, locale.value === 'ar')),
  )

  const summary = computed(() => summarize(sessions.value))

  /** The hero shows how far through the term we are, as it does for every role. */
  const term = computed(() => buildTerm(semester.value))

  /**
   * Sittings where every seat is marked and nobody has closed them.
   *
   * This is the most actionable thing an officer has and nothing showed it:
   * the work is finished, only the closing is outstanding.
   */
  const readyToClose = computed(() =>
    sessions.value.filter((row) => !row.isDone && row.students > 0 && row.remaining === 0),
  )

  /** Part-way through, the ones closest to finished first. */
  const inProgress = computed(() =>
    sessions.value
      .filter((row) => !row.isDone && row.remaining > 0)
      .sort((a, b) => a.remaining - b.remaining),
  )

  /** A short, ordered list of what to pick up next. */
  const queue = computed(() => [...readyToClose.value, ...inProgress.value].slice(0, 5))

  const published = computed(() => state.value === 'published')

  const isEmpty = computed(() => !isLoading.value && !hasError.value && sessions.value.length === 0)

  /** What is worth saying, if anything — each one a fact, not a chore. */
  const prompts = computed(() => {
    const list = []
    if (state.value === 'not_published') list.push('notPublished')
    if (readyToClose.value.length) list.push('readyToClose')
    if (summary.value.sessions > 0 && summary.value.remaining === 0 && !readyToClose.value.length) {
      list.push('allDone')
    }
    return list
  })

  async function load() {
    isLoading.value = true
    hasError.value = false
    try {
      const terms = await examsService.getSemesters()
      const active = terms.find((row) => row.is_active) ?? terms[0] ?? null
      semester.value = active
      if (!active?.id) {
        state.value = 'no_semester'
        rawSessions.value = []
        return
      }
      const result = await examsService.getSessions(`${active.id}`)
      state.value = result.state
      rawSessions.value = result.sessions
    } catch {
      // A term that could not be fetched is not a term with no exams in it.
      hasError.value = true
      semester.value = null
      rawSessions.value = []
      state.value = ''
    } finally {
      isLoading.value = false
    }
  }

  onMounted(load)

  return {
    isLoading,
    hasError,
    isEmpty,
    state,
    published,
    semester,
    term,
    sessions,
    summary,
    readyToClose,
    inProgress,
    queue,
    prompts,
    reload: load,
  }
}
