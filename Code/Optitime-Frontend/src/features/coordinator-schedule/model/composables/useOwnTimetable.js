import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useFresh } from '@/api/useFresh'
import {
  deriveWeeklyBoardGrid,
  mapWeeklyApiItemToBoardSession,
} from '@/features/coordinator-schedule/api/weeklyScheduleMappers'
import { buildWeek, splitByStudyDays } from '@/features/coordinator-schedule/lib/selfWeek'
import { nameSessionsFor } from '@/features/coordinator-schedule/lib/sessionNames'
import { termProgress } from '@/lib/semesters'

/** Kept in step with the clock so "now" and "next" stay true while the page is open. */
const TICK_MS = 60000

/**
 * Somebody's own lectures in the running term, a teacher's or a student's,
 * with the days and hours of its week. An empty week says which silence it is:
 * no term, no timetable published yet, or none of it theirs; one that could
 * not be read is neither.
 *
 * @param {string} path
 * @param {import('vue').Ref<boolean>} allowed
 */
export function useOwnTimetable(path, allowed) {
  const { t, locale } = useI18n()
  const { data, loading, failed, reload, onceShown } = useFresh(() => (allowed.value ? path : ''), {
    map: (answer) => ({ ...answer, items: answer.items.map(mapWeeklyApiItemToBoardSession) }),
  })
  const now = ref(new Date())
  let clock = 0
  onMounted(() => (clock = window.setInterval(() => (now.value = new Date()), TICK_MS)))
  onBeforeUnmount(() => window.clearInterval(clock))

  const state = computed(() => data.value?.state ?? '')
  const semester = computed(() => data.value?.semester ?? null)
  // Named where they are rendered, so switching language re-reads them.
  const sessions = computed(() => nameSessionsFor(data.value?.items ?? [], locale.value))
  const grid = computed(() => deriveWeeklyBoardGrid(data.value?.board ?? null))
  const days = computed(() =>
    grid.value.enabledStudyDayValues.map((value) => ({ value, label: t(`common.days.${value}`) })),
  )
  const slots = computed(() => grid.value.timeSlots)

  /** What the page should be showing, decided once rather than at each branch. */
  const view = computed(() => {
    if (!allowed.value) return 'forbidden'
    if (loading.value) return 'loading'
    if (failed.value) return 'error'
    if (state.value === 'no_semester') return 'no-semester'
    if (state.value === 'not_published') return 'not-published'
    if (!sessions.value.length) return 'no-lectures'
    if (!days.value.length || !slots.value.length) return 'no-week'
    return 'week'
  })

  return {
    loading,
    now,
    state,
    view,
    semester,
    term: computed(() => termProgress(semester.value)),
    days,
    slots,
    /** When each day is open, for proposing a make-up at a time the day allows. */
    dayWindows: computed(() => grid.value.dayWindows ?? {}),
    sessions,
    week: computed(() => buildWeek(sessions.value, { now: now.value })),
    // Every lecture on a study day has a row of its own time on the table.
    placement: computed(() => splitByStudyDays(sessions.value, days.value)),
    retry: reload,
    onceShown,
  }
}
