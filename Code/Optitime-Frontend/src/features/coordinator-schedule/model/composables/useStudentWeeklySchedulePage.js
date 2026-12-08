import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { nameSessionsFor } from '@/features/coordinator-schedule/lib/sessionNames'
import { studentWeeklyScheduleService } from '@/features/coordinator-schedule/api/studentWeeklySchedule.service'
import {
  deriveWeeklyBoardGrid,
  mapWeeklyApiItemToBoardSession,
} from '@/features/coordinator-schedule/api/weeklyScheduleMappers'
import {
  buildLoad,
  buildWeek,
  splitByStudyDays,
} from '@/features/coordinator-schedule/lib/selfWeek'
import { buildTerm } from '@/features/dashboard/api/coordinatorDashboard.service'
import { useAuthStore } from '@/store/auth.store'

/** Kept in step with the clock so "now" and "next" stay true while the page is open. */
const TICK_MS = 60000

/**
 * A student's own week.
 *
 * The page this replaces drew whatever came back on a fixed table and threw
 * every failure away, so three different silences — no term is running, no
 * timetable has been published, none of it is mine — all looked like an empty
 * grid, and a load that failed looked like all three.
 *
 * It reads the week through the same shared parts the teacher's timetable does,
 * so a lecture is placed, spanned and laned identically for both.
 */
export function useStudentWeeklySchedulePage() {
  const { t, locale } = useI18n()
  const authStore = useAuthStore()

  const loading = ref(true)
  const loadError = ref(false)
  const exporting = ref(false)
  const now = ref(new Date())
  let clock = null

  /** 'no_semester' | 'not_published' | 'published' */
  const state = ref('')
  const semester = ref(null)
  const rawSessions = ref([])
  // Named where they are rendered, so switching language re-reads them.
  const sessions = computed(() => nameSessionsFor(rawSessions.value, locale.value))
  const board = ref(null)

  const can = {
    view: computed(() => authStore.hasPermission('student.schedule.view')),
    export: computed(() => authStore.hasPermission('student.schedule.export')),
  }

  const grid = computed(() => deriveWeeklyBoardGrid(board.value))

  /** Day names come from the shared block, so every screen spells them alike. */
  const days = computed(() =>
    grid.value.enabledStudyDayValues.map((value) => ({
      value,
      label: t(`common.days.${value}`),
    })),
  )

  const slots = computed(() => grid.value.timeSlots)
  const term = computed(() => buildTerm(semester.value))
  const week = computed(() => buildWeek(sessions.value, { now: now.value }))
  /** A student has no agreed range of hours, so nothing is measured against one. */
  const load = computed(() => buildLoad(sessions.value, null))
  // Every lecture on a study day has a row of its own time on the table.
  const placement = computed(() => splitByStudyDays(sessions.value, days.value))

  /** How many different people teach this week, which is a student's own view. */
  const instructors = computed(
    () => new Set(sessions.value.map((item) => item.instructor_name).filter(Boolean)).size,
  )

  /** What the page should be showing, decided once rather than at each branch. */
  const view = computed(() => {
    if (!can.view.value) return 'forbidden'
    if (loading.value) return 'loading'
    if (loadError.value) return 'error'
    if (state.value === 'no_semester') return 'no-semester'
    if (state.value === 'not_published') return 'not-published'
    if (!sessions.value.length) return 'no-lectures'
    if (!days.value.length || !slots.value.length) return 'no-week'
    return 'week'
  })

  async function load_() {
    loading.value = true
    loadError.value = false
    try {
      const data = await studentWeeklyScheduleService.getWeeklySchedule()
      const sem = data?.semester && typeof data.semester === 'object' ? data.semester : null
      semester.value = sem?.id ? { ...sem, id: `${sem.id}` } : null
      rawSessions.value = (Array.isArray(data?.items) ? data.items : []).map(
        mapWeeklyApiItemToBoardSession,
      )
      board.value = data?.board && typeof data.board === 'object' ? { ...data.board } : null
      // Older servers say nothing about which silence this is; the payload still
      // tells us enough to work it out.
      state.value =
        `${data?.state || ''}`.trim() ||
        (!sem?.id ? 'no_semester' : data?.schedule ? 'published' : 'not_published')
      return true
    } catch {
      // A week that could not be fetched is not an empty week, and the page must
      // not invite anyone to conclude their timetable is blank.
      loadError.value = true
      rawSessions.value = []
      board.value = null
      semester.value = null
      state.value = ''
      return false
    } finally {
      loading.value = false
    }
  }

  onMounted(() => {
    if (can.view.value) load_()
    clock = setInterval(() => {
      now.value = new Date()
    }, TICK_MS)
  })

  onBeforeUnmount(() => {
    if (clock) clearInterval(clock)
    clock = null
  })

  async function exportPdf() {
    if (!can.export.value || exporting.value || state.value !== 'published') return false
    exporting.value = true
    try {
      const blob = await studentWeeklyScheduleService.downloadWeeklyPdf(semester.value?.id)
      const url = URL.createObjectURL(blob)
      const anchor = document.createElement('a')
      anchor.href = url
      anchor.download = `weekly-schedule-${semester.value?.id ?? 'current'}.pdf`
      // The anchor has to be in the document for Firefox to act on the click, and
      // the object URL has to outlive the click or the download is dropped.
      document.body.appendChild(anchor)
      anchor.click()
      anchor.remove()
      setTimeout(() => URL.revokeObjectURL(url), 30000)
      return true
    } catch {
      return false
    } finally {
      exporting.value = false
    }
  }

  return {
    loading,
    loadError,
    exporting,
    now,
    state,
    view,
    semester,
    term,
    days,
    slots,
    sessions,
    week,
    load,
    instructors,
    placement,
    can,
    exportPdf,
    retry: load_,
  }
}
