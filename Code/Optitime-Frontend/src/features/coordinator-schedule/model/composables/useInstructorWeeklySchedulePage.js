import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useReading } from '@/api/useFresh'
import { buildLoad } from '@/features/coordinator-schedule/lib/selfWeek'
import { useOwnTimetable } from '@/features/coordinator-schedule/model/composables/useOwnTimetable'
import { roomReportsService } from '@/features/coordinator-schedule/api/roomReports.service'
import { decorateRequest } from '@/features/resource-requests/lib/resourceRequests'
import { useMyResourceRequestsStore } from '@/features/resource-requests/model/stores/myResourceRequests.store'
import { useLectureRequestsStore } from '@/features/lecture-requests/model/stores/lectureRequests.store'
import { useNotificationsStore } from '@/features/notifications/model/stores/notifications.store'
import { useAuthStore } from '@/store/auth.store'
import { toYmd } from '@/lib/clock'

const KEY = 'pages.instructorWeeklySchedule'

/**
 * A teacher's own week, and what they can do about a lecture of it: ask to
 * miss or repeat it, report its room, ask for equipment; with what they have
 * already asked about it.
 */
export function useInstructorWeeklySchedulePage() {
  const { t, locale } = useI18n()
  const authStore = useAuthStore()
  const lectureRequestsStore = useLectureRequestsStore()

  const submitting = ref(false)

  const can = {
    view: computed(() => authStore.hasPermission('instructor.schedule.view')),
    export: computed(() => authStore.hasPermission('instructor.schedule.export')),
    request: computed(() => authStore.hasPermission('instructor.requests.create')),
    reportRoom: computed(() => authStore.hasPermission('instructor.room_reports.create')),
    requestResource: computed(() => authStore.hasPermission('instructor.resource_requests.create')),
    seeResourceRequests: computed(() =>
      authStore.hasPermission('instructor.resource_requests.view'),
    ),
    seeRoomReports: computed(() => authStore.hasPermission('instructor.room_reports.view')),
  }

  const own = useOwnTimetable('/instructor/weekly-schedule', can.view)

  // Their own requests, so a lecture's details say what has already been asked
  // about it before offering to ask again; a list that fails shows nothing.
  if (can.request.value) lectureRequestsStore.loadInstructorRequests()

  /** What has been asked about one lecture, the newest first. */
  function requestsFor(sessionId) {
    if (!sessionId) return []
    return lectureRequestsStore.instructorRequests
      .filter((row) => `${row.schedule_session_id}` === `${sessionId}`)
      .sort((a, b) => `${b.requested_date}`.localeCompare(`${a.requested_date}`))
  }

  /* ---- Problems with a lecture's room --------------------------------------- */

  const { data: reports, reload: readReports } = useReading((get) => roomReportsService.list(get), {
    of: () => can.seeRoomReports.value || null,
  })

  /** One lecture's reports, the coming and newest first. */
  function roomReportsFor(sessionId) {
    if (!sessionId) return []
    return (reports.value ?? [])
      .filter((row) => row.schedule_session_id === `${sessionId}`)
      .sort(
        (a, b) =>
          b.session_date.localeCompare(a.session_date) ||
          `${b.created_at}`.localeCompare(`${a.created_at}`),
      )
  }

  /** The server's refusal, in the page's words. */
  function roomRefusal(error) {
    const data = error?.data && typeof error.data === 'object' ? error.data : {}
    if (!error?.status) return t(`${KEY}.roomProblem.errors.network`)
    if (data.code === 'RES_ROOM_REPORT_EXISTS') {
      return t(`${KEY}.roomProblem.errors.duplicate`, { reference: data.details?.reference || '' })
    }
    const reason = data.errors?.session_date?.[0] || data.errors?.schedule_session_id?.[0] || ''
    const known = [
      'past',
      'day_mismatch',
      'ended',
      'outside_teaching',
      'on_holiday',
      'during_exams',
      'called_off',
      'not_published',
      'no_room',
      // A week the lecture is not held in (Phase 6, step 6).
      'off_week',
    ]
    if (known.includes(reason)) return t(`${KEY}.roomProblem.errors.${reason}`)
    return t(`${KEY}.roomProblem.errors.failed`)
  }

  /**
   * @param {{ session_date: string, category: string, title: string, description: string|null, cannot_teach: boolean }} form
   * @param {Record<string, unknown>|null} lecture
   * @returns {Promise<{ ok: boolean, message: string, urgent?: boolean }>}
   */
  async function submitRoomReport(form, lecture) {
    if (!can.reportRoom.value || !lecture?.id) {
      return { ok: false, message: t(`${KEY}.roomProblem.errors.failed`) }
    }
    submitting.value = true
    try {
      const created = await roomReportsService.create({
        schedule_session_id: lecture.id,
        ...form,
      })
      readReports()
      return {
        ok: true,
        urgent: form.cannot_teach,
        message: t(`${KEY}.roomProblem.toasts.${form.cannot_teach ? 'urgent' : 'sent'}`, {
          reference: created.reference,
        }),
      }
    } catch (error) {
      return { ok: false, message: roomRefusal(error) }
    } finally {
      submitting.value = false
    }
  }

  // The coordinator's answer arrives as a notification: read the reports
  // again so the lecture says what was decided.
  const notificationsStore = useNotificationsStore()
  const newestAnswer = computed(
    () =>
      notificationsStore.notifications.find((item) => item.type === 'room_problem_answered')?.id ??
      '',
  )
  watch(newestAnswer, (id, before) => {
    if (id && id !== before) readReports()
  })

  /* ---- Resources asked for a lecture ------------------------------------------ */

  const resourceRequestsStore = useMyResourceRequestsStore()

  /** One lecture's resource requests, the coming first; a list that fails shows none. */
  function resourceRequestsFor(sessionId) {
    if (!sessionId) return []
    const today = toYmd()
    return resourceRequestsStore.rows
      .filter((row) => `${row.lecture?.session_id || ''}` === `${sessionId}`)
      .map((row) => decorateRequest(row, { t, locale: locale.value, today }))
      .sort((a, b) => (b.next || b.lastDate).localeCompare(a.next || a.lastDate))
  }

  if (can.seeResourceRequests.value) resourceRequestsStore.ensureInitialized()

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
    if (code === 'outside_teaching') {
      return t(`${KEY}.requests.errors.outsideTeaching`, {
        start: `${data.start_date || ''}`,
        end: `${data.end_date || ''}`,
      })
    }
    if (code === 'on_holiday') {
      const holiday = data.holiday && typeof data.holiday === 'object' ? data.holiday : {}
      return t(`${KEY}.requests.errors.onHoliday`, {
        name: `${(locale.value === 'ar' ? holiday.name_ar : holiday.name_en) || ''}`,
      })
    }
    if (code === 'during_exams') {
      const period =
        data.exam_period && typeof data.exam_period === 'object' ? data.exam_period : {}
      return t(`${KEY}.requests.errors.duringExams`, {
        name: `${(locale.value === 'ar' ? period.name_ar : period.name_en) || ''}`,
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
    // A week the lecture is not held in (Phase 6, step 6).
    if (code === 'off_week') return t(`${KEY}.requests.errors.offWeek`)
    // Called off or moved by the coordinator already (Phase 6, step 9).
    if (code === 'called_off') return t(`${KEY}.requests.errors.calledOff`)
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
    ...own,
    load: computed(() => buildLoad(own.sessions.value, authStore.user?.instructor)),
    submitting,
    can,
    submitRequest,
    getLectureStudents,
    requestsFor,
    roomReportsFor,
    submitRoomReport,
    resourceRequestsFor,
  }
}
