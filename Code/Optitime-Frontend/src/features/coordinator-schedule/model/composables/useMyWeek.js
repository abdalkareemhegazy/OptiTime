import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useReading } from '@/api/useFresh'
import { academicCalendarService } from '@/features/academic-calendar/api/academicCalendar.service'
import {
  liveOf,
  minutesOf,
  pausesOf,
  sittingsOf,
  subjectsOf,
  usualMinutes,
  weekdayOf,
  weekOf,
} from '@/features/coordinator-schedule/lib/myWeek'
import { courseHue } from '@/features/coordinator-schedule/lib/scheduleBoard'
import { heldOn, normalizeWeeks } from '@/features/coordinator-schedule/lib/weekPattern'
import { useAuthStore } from '@/store/auth.store'
import { addDays, hoursOf, toYmd, weekStartOf } from '@/lib/clock'

/** Kept in step with the clock, so "now" and "next" stay true while the page is open. */
const TICK_MS = 30000

/**
 * The person's lectures laid on a week's dates without the calendar: as the
 * timetable has them, each on its weekday, in its own weeks.
 */
function laidFromTimetable(sessions, days, term) {
  const out = []
  for (const key of days) {
    const day = weekdayOf(key)
    for (const session of sessions) {
      if (session.day !== day || !heldOn(session.week_pattern, term, key)) continue
      out.push({
        id: `plan:${session.id}:${key}`,
        sessionId: `${session.id}`,
        session,
        date: key,
        day,
        start: session.start,
        end: session.end,
        code: session.course_code,
        name: session.course_name,
        kind: `${session.section_type}` === 'lab' ? 'lab' : 'theory',
        section: session.section_name,
        room: session.room_name,
        roomBefore: '',
        teacher: session.instructor_name,
        weeks: normalizeWeeks(session.week_pattern),
        hue: courseHue(session.course_code || session.course_id || session.id),
        cancelled: false,
        rescheduled: false,
        movedTo: null,
        movedIn: false,
        movedFrom: null,
        makeup: false,
        roomChanged: false,
        byCoordinator: false,
        roomProblem: false,
        held: true,
        minutes: minutesOf(session),
      })
    }
  }
  return out.sort((a, b) => a.date.localeCompare(b.date) || a.start.localeCompare(b.start))
}

/**
 * One person's week on its dates (their timetable page): the week shown,
 * this one unless they step to another within the term; its lectures as
 * the calendar holds them (called off, moved, a make-up, another room) or,
 * where the calendar cannot be read, as the timetable has them; the days
 * classes stop; what is on now and next; and their subjects with the hours
 * they actually have in each.
 *
 * @param {{ sessions: import('vue').Ref<Array<object>>, semester: import('vue').Ref<object|null>,
 *           studyDays: import('vue').Ref<Array<{ value: string }>>, enabled: import('vue').Ref<boolean> }} options
 */
export function useMyWeek({ sessions, semester, studyDays, enabled }) {
  const { locale } = useI18n()
  const authStore = useAuthStore()

  const now = ref(new Date())
  const anchor = ref(toYmd())
  let clock = null

  const canCalendar = computed(() => authStore.hasPermission('calendar.view'))
  const today = computed(() => toYmd(now.value))
  const week = computed(() => weekOf(anchor.value))
  const {
    data: calendar,
    loading,
    failed,
    reload,
  } = useReading(
    (get) =>
      academicCalendarService.getEvents(
        { from: week.value.start, to: week.value.end, lectures: true },
        get,
      ),
    { of: () => (enabled.value && canCalendar.value ? week.value.start : null) },
  )
  const events = computed(() => calendar.value?.events ?? [])

  /** The term's teaching weeks, as far as the term says. */
  const bounds = computed(() => {
    const term = semester.value ?? {}
    return {
      from: `${term.classes_start_date || term.start_date || ''}`.slice(0, 10),
      to: `${term.classes_end_date || term.end_date || ''}`.slice(0, 10),
    }
  })
  const canBack = computed(
    () => !bounds.value.from || week.value.start > weekStartOf(bounds.value.from),
  )
  const canForward = computed(() => !bounds.value.to || week.value.end < bounds.value.to)
  const isThisWeek = computed(() => week.value.start === weekStartOf(today.value))
  /** Where the week shown sits against the term: before its classes, after them, or in them. */
  const placeInTerm = computed(() => {
    if (bounds.value.from && week.value.end < bounds.value.from) return 'before'
    if (bounds.value.to && week.value.start > bounds.value.to) return 'after'
    return 'in'
  })

  /** The calendar's lectures, or the timetable's when the calendar cannot be read. */
  const fromCalendar = computed(() => canCalendar.value && !failed.value)
  const sessionsById = computed(() => new Map(sessions.value.map((s) => [`${s.id}`, s])))
  const sittings = computed(() =>
    fromCalendar.value
      ? sittingsOf(events.value, sessionsById.value, locale.value)
      : laidFromTimetable(sessions.value, week.value.days, semester.value),
  )
  const pauses = computed(() => pausesOf(events.value, week.value.days, locale.value))

  /** The study days, and any other day a lecture falls on this week (a make-up on a Saturday). */
  const days = computed(() => {
    const study = new Set(studyDays.value.map((day) => day.value))
    return week.value.days
      .filter((key) => study.has(weekdayOf(key)) || sittings.value.some((s) => s.date === key))
      .map((key) => {
        const own = sittings.value.filter((s) => s.date === key)
        const held = own.filter((s) => s.held)
        return {
          key,
          day: weekdayOf(key),
          isToday: key === today.value,
          isPast: key < today.value,
          pause: pauses.value[key] ?? null,
          sittings: own,
          held: held.length,
          minutes: held.reduce((sum, s) => sum + s.minutes, 0),
        }
      })
  })

  const live = computed(() => liveOf(sittings.value, now.value))

  /** The subjects with their usual hours, and what this week holds of each. */
  const subjects = computed(() => {
    const thisWeek = new Map()
    for (const sitting of sittings.value) {
      if (!sitting.held) continue
      const key = `${sitting.session?.course_id || sitting.code}`
      thisWeek.set(key, (thisWeek.get(key) ?? 0) + sitting.minutes)
    }
    return subjectsOf(sessions.value).map((subject) => {
      const minutes = thisWeek.get(subject.key) ?? thisWeek.get(subject.code) ?? 0
      return { ...subject, weekMinutes: minutes, weekHours: hoursOf(minutes) }
    })
  })

  const totals = computed(() => {
    const held = sittings.value.filter((s) => s.held)
    const usual = usualMinutes(sessions.value)
    const minutes = held.reduce((sum, s) => sum + s.minutes, 0)
    return {
      lectures: held.length,
      minutes,
      hours: hoursOf(minutes),
      usualMinutes: usual,
      usualHours: hoursOf(usual),
      calledOff: sittings.value.filter((s) => s.cancelled && !s.rescheduled).length,
      moved: sittings.value.filter((s) => s.rescheduled).length,
      makeups: sittings.value.filter((s) => s.makeup).length,
      days: days.value.filter((day) => day.held > 0).length,
    }
  })

  /** What is different this week from the usual one, to be said up front. */
  const changes = computed(() =>
    sittings.value.filter((s) => s.cancelled || s.makeup || s.movedIn || s.roomChanged),
  )

  function go(step) {
    if ((step < 0 && !canBack.value) || (step > 0 && !canForward.value)) return
    anchor.value = addDays(week.value.start, step * 7)
  }

  function goToday() {
    anchor.value = toYmd()
  }

  // Outside the term's teaching weeks, its nearest week is shown.
  watch(
    bounds,
    ({ from, to }) => {
      const key = toYmd()
      if (from && key < from) anchor.value = from
      else if (to && key > to) anchor.value = to
    },
    { immediate: true },
  )

  onMounted(() => {
    clock = setInterval(() => {
      now.value = new Date()
    }, TICK_MS)
  })
  onBeforeUnmount(() => {
    if (clock) clearInterval(clock)
  })

  return {
    now,
    today,
    week,
    days,
    sittings,
    pauses,
    live,
    subjects,
    totals,
    changes,
    loading,
    failed,
    fromCalendar,
    isThisWeek,
    placeInTerm,
    canBack,
    canForward,
    go,
    goToday,
    reload,
  }
}
