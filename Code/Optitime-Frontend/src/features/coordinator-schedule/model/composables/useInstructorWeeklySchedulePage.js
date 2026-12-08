import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { nameSessionsFor } from '@/features/coordinator-schedule/lib/sessionNames'
import { instructorWeeklyScheduleService } from '@/features/coordinator-schedule/api/instructorWeeklySchedule.service'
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
import { useLectureRequestsStore } from '@/features/lecture-requests/model/stores/lectureRequests.store'
import { useAuthStore } from '@/store/auth.store'

const KEY = 'pages.instructorWeeklySchedule'

/** Kept in step with the clock so "now" and "next" stay true while the page is open. */
const TICK_MS = 60000

/**
 * A teacher's own week.
 *
 * The page this replaces asked for the week, threw away every failure, and drew
 * whatever came back on a fixed grid. That left three different silences — no
 * term is running, no timetable has been published, none of it is mine — all
 * looking like an empty table, and a load that failed looking like all three.
 * Each of those is now a state with its own name.
 */
export function useInstructorWeeklySchedulePage() {
  const { t, locale } = useI18n()
  const authStore = useAuthStore()
  const lectureRequestsStore = useLectureRequestsStore()

  const loading = ref(true)
  const loadError = ref(false)
  const exporting = ref(false)
  const submitting = ref(false)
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
    view: computed(() => authStore.hasPermission('instructor.schedule.view')),
    export: computed(() => authStore.hasPermission('instructor.schedule.export')),
    request: computed(() => authStore.hasPermission('instructor.requests.create')),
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
  /** When each day is open, for proposing a make-up at a time the day allows. */
  const dayWindows = computed(() => grid.value.dayWindows ?? {})
  const term = computed(() => buildTerm(semester.value))
  const week = computed(() => buildWeek(sessions.value, { now: now.value }))
  const load = computed(() => buildLoad(sessions.value, authStore.user?.instructor))
  // Every lecture on a study day has a row of its own time on the table.
  const placement = computed(() => splitByStudyDays(sessions.value, days.value))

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
      const data = await instructorWeeklyScheduleService.getWeeklySchedule()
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
      // A week that could not be fetched is not an empty week, and the page
      // must not invite anyone to conclude their timetable is blank.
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

  /**
   * The teacher's own requests, so a lecture's details can say what has
   * already been asked about it before offering to ask again. A list that
   * fails to load only means the details show nothing there.
   */
  function loadRequests() {
    if (!can.request.value) return
    lectureRequestsStore.loadInstructorRequests().catch(() => false)
  }

  /** What has been asked about one lecture, the newest first. */
  function requestsFor(sessionId) {
    if (!sessionId) return []
    return lectureRequestsStore.instructorRequests
      .filter((row) => `${row.schedule_session_id}` === `${sessionId}`)
      .sort((a, b) => `${b.requested_date}`.localeCompare(`${a.requested_date}`))
  }

  onMounted(() => {
    if (can.view.value) load_()
    loadRequests()
    clock = setInterval(() => {
      now.value = new Date()
    }, TICK_MS)
  })

  onBeforeUnmount(() => {
    if (clock) clearInterval(clock)
    clock = null
  })

  /* ---- The sheet ---------------------------------------------------------- */

  async function exportPdf() {
    if (!can.export.value || exporting.value || state.value !== 'published') return false
    exporting.value = true
    try {
      const blob = await instructorWeeklyScheduleService.downloadWeeklyPdf(semester.value?.id)
      const url = URL.createObjectURL(blob)
      const anchor = document.createElement('a')
      anchor.href = url
      anchor.download = `weekly-schedule-${semester.value?.id ?? 'current'}.pdf`
      // The anchor has to be in the document for Firefox to act on the click,
      // and the object URL has to outlive the click or the download is dropped.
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

  /* ---- Asking to miss or repeat a lecture --------------------------------- */

  /**
   * Turns the server's refusal into this page's own words.
   *
   * Every one of these rules also lives in the dialog, so reaching one here
   * means something the form could not see — a date that went stale while the
   * dialog was open, or the same request already waiting.
   */
  function refusalMessage(error) {
    const data = error?.data && typeof error.data === 'object' ? error.data : {}
    const code = `${data.code || ''}`.trim()
    if (code === 'requested_date_not_future') return t(`${KEY}.requests.errors.requestedDateFuture`)
    if (code === 'duplicate') return t(`${KEY}.requests.errors.duplicate`)
    if (code === 'outside_semester') {
      return t(`${KEY}.requests.errors.outsideSemester`, {
        start: `${data.start_date || ''}`,
        end: `${data.end_date || ''}`,
      })
    }
    if (code === 'makeup_not_teachable') {
      const day = `${data.day || ''}`.trim()
      return t(`${KEY}.requests.errors.makeupNotTeachable`, {
        day: day ? t(`common.days.${day}`) : '-',
      })
    }
    if (code === 'makeup_clashes_own_lecture') {
      return t(`${KEY}.requests.errors.makeupClashesOwn`, {
        course: `${data.course || ''}`,
        start: `${data.start || ''}`,
        end: `${data.end || ''}`,
      })
    }
    if (code === 'makeup_room_busy') {
      return t(`${KEY}.requests.errors.makeupRoomBusy`, {
        start: `${data.start || ''}`,
        end: `${data.end || ''}`,
      })
    }
    if (code === 'makeup_room_unavailable') return t(`${KEY}.requests.errors.makeupRoomUnavailable`)
    if (code === 'day_mismatch') {
      const day = `${data.day || ''}`.trim()
      return t(`${KEY}.requests.errors.requestedDateDayMismatch`, {
        day: day ? t(`common.days.${day}`) : '-',
      })
    }
    return t(`${KEY}.requests.toasts.createFailed`)
  }

  /**
   * @param {'apology'|'makeup'} type
   * @param {{ requested_date: string, note: string, reason_code?: string, requested_start?: string, requested_end?: string, requested_room_id?: string }} form
   * @param {Record<string, unknown>|null} lecture
   * @returns {Promise<{ ok: boolean, message: string }>}
   */
  async function submitRequest(type, form, lecture) {
    if (!can.request.value || !lecture?.id) {
      return { ok: false, message: t(`${KEY}.requests.toasts.createFailed`) }
    }
    submitting.value = true
    try {
      const { ok, error } = await lectureRequestsStore.createInstructorRequest({
        request_type: type,
        schedule_session_id: lecture.id,
        instructor_id: lecture.instructor_id ?? null,
        requested_date: form.requested_date,
        requested_start: form.requested_start,
        requested_end: form.requested_end,
        requested_room_id: form.requested_room_id,
        reason_code: form.reason_code,
        note: form.note,
      })
      if (ok) {
        return {
          ok: true,
          message: t(
            `${KEY}.requests.toasts.${type === 'makeup' ? 'makeupSubmitted' : 'apologySubmitted'}`,
          ),
        }
      }
      return { ok: false, message: refusalMessage(error) }
    } finally {
      submitting.value = false
    }
  }

  function getLectureStudents(session) {
    return Array.isArray(session?.students) ? session.students : []
  }

  return {
    loading,
    loadError,
    exporting,
    submitting,
    now,
    state,
    view,
    semester,
    term,
    days,
    slots,
    dayWindows,
    sessions,
    week,
    load,
    placement,
    can,
    exportPdf,
    submitRequest,
    getLectureStudents,
    requestsFor,
    retry: load_,
  }
}
