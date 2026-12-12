import { computed, onMounted, ref } from 'vue'
import { buildTerm } from '@/features/dashboard/api/coordinatorDashboard.service'
import { managementReportsService } from '@/features/management-reports/api/managementReports.service'
import {
  fillWeek,
  normalizeOverview,
  peakOf,
} from '@/features/management-reports/lib/managementWeek'

/**
 * Senior management's home screen.
 *
 * The role holds none of `audit_logs.view`, `schedules.view`, `instructor.*`,
 * `student.*` or `exam_sessions.view`, so it fell past every branch of the
 * dashboard and was shown a greeting and a row of shortcuts — the fifth role in
 * a row to be structurally incapable of being shown anything.
 *
 * What management opens a home screen for is not a list of chores: it is how
 * hard the institution's rooms and staff are being worked this week, where the
 * week is tightest, and what in the published timetable contradicts itself. All
 * of that is one reading, so it is fetched once rather than as six panels that
 * can half-arrive and disagree.
 */
export function useManagementDashboard() {
  const isLoading = ref(true)
  const hasError = ref(false)
  const raw = ref(null)

  const view = computed(() => normalizeOverview(raw.value))

  /** The hero shows how far through the term we are, as it does for every role. */
  const term = computed(() => buildTerm(view.value.semester))

  const published = computed(() => view.value.state === 'published')

  /** A published week with nothing in it — not the same as a term with no plan. */
  const isEmpty = computed(
    () =>
      !isLoading.value && !hasError.value && published.value && view.value.totals.sessions === 0,
  )

  /** Every open day present, so a quiet Wednesday reads as quiet, not absent. */
  const week = computed(() => fillWeek(view.value.week, view.value.frame.days))

  const weekPeak = computed(() => peakOf(week.value, 'hours'))

  /**
   * Findings, worst first: what the timetable breaks, then what sits unused.
   *
   * These are machine keys the reader's own language resolves — the old page
   * printed the server's English straight into an Arabic screen.
   */
  const findings = computed(() => {
    const rows = []
    const byType = view.value.compliance.byType ?? {}
    for (const [type, count] of Object.entries(byType)) {
      if (Number(count) > 0) rows.push({ kind: 'violation', code: type, count: Number(count) })
    }
    rows.sort((a, b) => b.count - a.count)
    for (const alert of view.value.alerts) {
      if (alert.code === 'conflicts') continue // already itemised above
      rows.push({ kind: 'alert', code: alert.code, count: alert.count, tone: alert.tone })
    }
    return rows
  })

  /** Whether the week is worth reading at all, which decides what is drawn. */
  const stateNote = computed(() => {
    if (view.value.state === 'no_semester') return 'noTerm'
    if (view.value.state === 'not_published') return 'notPublished'
    if (view.value.totals.sessions === 0) return 'emptyPlan'
    return ''
  })

  async function load() {
    isLoading.value = true
    hasError.value = false
    try {
      raw.value = await managementReportsService.getOverview()
    } catch {
      // A reading that could not be fetched is not an institution at rest.
      hasError.value = true
      raw.value = null
    } finally {
      isLoading.value = false
    }
  }

  onMounted(load)

  return {
    isLoading,
    hasError,
    isEmpty,
    published,
    stateNote,
    view,
    term,
    week,
    weekPeak,
    findings,
    reload: load,
  }
}
