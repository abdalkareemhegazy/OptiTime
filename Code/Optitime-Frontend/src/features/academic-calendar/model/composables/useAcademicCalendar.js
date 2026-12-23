import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue'
import { useReading } from '@/api/useFresh'
import { academicCalendarService } from '@/features/academic-calendar/api/academicCalendar.service'
import { useAuthStore } from '@/store/auth.store'
import {
  FILTERS,
  daysFrom,
  eventsOn,
  layoutWeek,
  monthGrid,
  monthKey,
  shiftMonth,
  teachingWeek,
} from '@/features/academic-calendar/lib/calendarEvents'
import { addDays, toYmd } from '@/lib/clock'

/** Whose work each window opens, as on the server (App\Enums\WindowType::audiences). */
const WINDOW_AUDIENCES = {
  availability: ['teachers'],
  advising: ['students', 'teachers'],
  grade_entry: ['exams_office'],
  evaluation: ['students', 'teachers'],
}

const PREFS_KEY = 'optitime.calendar'
const PHONE = '(max-width: 640px)'

function readPrefs() {
  try {
    return JSON.parse(localStorage.getItem(PREFS_KEY) || '{}') || {}
  } catch {
    return {}
  }
}

function writePrefs(prefs) {
  try {
    localStorage.setItem(PREFS_KEY, JSON.stringify(prefs))
  } catch {
    // A private window keeps no preferences; the calendar works the same.
  }
}

/**
 * State for the academic calendar page: the month on show, as a grid or a
 * list, what is switched on, and the event or day open beside it.
 *
 * Each month is read whole (the grid's six weeks). The reader's choices — what is shown,
 * their own lectures, grid or list — are remembered on this device. On a
 * phone the list is the default: a month of bars does not fit a hand.
 */
export function useAcademicCalendar() {
  const auth = useAuthStore()
  const prefs = readPrefs()
  const today = ref(toYmd())
  const cursor = ref(monthKey(today.value))
  const phone = ref(false)
  const chosenView = ref(prefs.view === 'month' || prefs.view === 'agenda' ? prefs.view : '')
  // A filter added since the choice was saved starts switched on; `known`
  // lists the filters there were then (before it was kept, all but bookings).
  const known = Array.isArray(prefs.known) ? prefs.known : FILTERS.filter((f) => f !== 'bookings')
  const filters = ref(
    new Set(
      Array.isArray(prefs.filters)
        ? FILTERS.filter((f) => prefs.filters.includes(f) || !known.includes(f))
        : FILTERS,
    ),
  )
  const lectures = ref(prefs.lectures !== false)

  const selected = ref(null)
  const selectedDay = ref('')

  const view = computed(() => chosenView.value || (phone.value ? 'agenda' : 'month'))
  const grid = computed(() => monthGrid(cursor.value, today.value))
  const range = computed(() => ({
    from: grid.value[0][0].key,
    to: grid.value[5][6].key,
  }))
  const {
    data,
    loading,
    turning,
    failed,
    reload: readMonth,
  } = useReading(
    (get) => academicCalendarService.getEvents({ ...range.value, lectures: lectures.value }, get),
    { of: () => `${range.value.from} ${lectures.value}`, hold: true },
  )
  /** The next two months from today, for the side list, without lectures. */
  const { data: ahead, reload: readAhead } = useReading(
    (get) =>
      academicCalendarService.getEvents({ from: today.value, to: addDays(today.value, 60) }, get),
    { of: () => today.value },
  )
  const coming = computed(() =>
    (ahead.value?.events ?? [])
      .filter((event) => event.last >= today.value)
      .sort((a, b) => a.first.localeCompare(b.first)),
  )

  /**
   * The server answers for every role a person holds; the screens act in the
   * one they have switched to. Someone who is a teacher and a head of
   * department, acting as a teacher, sees a teacher's calendar: their own
   * windows, not every window and every registration turn.
   */
  const viewer = computed(() => {
    const server = data.value?.viewer ?? {
      keeper: false,
      audiences: [],
      hasLectures: false,
      hasBookings: false,
      can: {},
    }
    const has = (code) => auth.hasPermission(code) === true
    const keeper = server.keeper && has('semesters.view')
    const audiences = (server.audiences ?? []).filter((audience) =>
      audience === 'students'
        ? has('student.schedule.view')
        : audience === 'teachers'
          ? has('instructor.schedule.view') || has('instructor_availability.view')
          : has('exam_grades.update'),
    )
    return {
      keeper,
      audiences,
      hasLectures: server.hasLectures,
      hasBookings: server.hasBookings === true,
      can: {
        semesters: keeper && has('semesters.update'),
        windows: keeper && has('semester_windows.update'),
        holidays: keeper && has('holidays.update'),
        turns: keeper && has('priority_groups.update'),
      },
    }
  })

  /** Terms still being planned: the keeper's alone. */
  const planning = computed(
    () =>
      new Set(
        (data.value?.terms ?? [])
          .filter((term) => term.status === 'planning')
          .map((term) => term.id),
      ),
  )

  /** What the role being acted in may see of what the server sent. */
  function visible(event) {
    if (viewer.value.keeper) return true
    if (event.semester && planning.value.has(event.semester.id)) return false
    if (event.kind === 'registration_turn') return event.type === 'mine'
    if (event.kind === 'window') {
      const whose = WINDOW_AUDIENCES[event.type] ?? ['students']
      return whose.some((audience) => viewer.value.audiences.includes(audience))
    }
    return true
  }
  /** The filters worth offering: lectures only to someone who has some, turns and windows where there are any. */
  const offered = computed(() =>
    FILTERS.filter((filter) =>
      filter === 'lectures'
        ? viewer.value.hasLectures
        : filter === 'bookings'
          ? viewer.value.hasBookings
          : true,
    ),
  )

  const allowed = computed(() => (data.value?.events ?? []).filter(visible))
  /** The next eight things coming, once it is known which of them this role sees. */
  const upcoming = computed(() => (data.value ? coming.value.filter(visible).slice(0, 8) : []))

  // Lectures follow their own switch, which also decides whether they are read at all.
  const events = computed(() =>
    allowed.value.filter((event) =>
      event.kind === 'lecture' ? lectures.value : filters.value.has(event.filter),
    ),
  )
  const terms = computed(() =>
    (data.value?.terms ?? []).filter((term) => viewer.value.keeper || !planning.value.has(term.id)),
  )

  const weeks = computed(() =>
    grid.value.map((days) => ({
      days,
      ...layoutWeek(days, events.value, phone.value ? 0 : 3),
    })),
  )

  /**
   * The month as a list of days. An event spanning several days is listed
   * once, on its first day in the month, with its whole span; one that began
   * in an earlier month opens the list, marked as going on.
   */
  const agenda = computed(() => {
    const first = cursor.value
    const last = addDays(shiftMonth(first, 1), -1)
    const byDay = new Map()
    for (const event of events.value) {
      if (event.last < first || event.first > last) continue
      const key = event.first < first ? first : event.first
      if (!byDay.has(key)) byDay.set(key, [])
      byDay.get(key).push({ ...event, ongoing: event.first < first })
    }
    return [...byDay.keys()].sort().map((key) => ({
      key,
      isToday: key === today.value,
      events: byDay
        .get(key)
        .sort(
          (a, b) =>
            Number(a.kind === 'lecture') - Number(b.kind === 'lecture') ||
            String(a.from ?? '').localeCompare(String(b.from ?? '')),
        ),
    }))
  })

  const counts = computed(() => {
    const out = Object.fromEntries(FILTERS.map((filter) => [filter, 0]))
    const month = cursor.value.slice(0, 7)
    for (const event of allowed.value) {
      if (event.first.slice(0, 7) <= month && event.last.slice(0, 7) >= month)
        out[event.filter] += 1
    }
    return out
  })

  /** Where today stands: its term, the teaching week, what is open and what comes next. */
  const now = computed(() => {
    const term =
      terms.value.find((row) => row.start_date <= today.value && row.end_date >= today.value) ??
      null
    const todays = eventsOn(today.value, allowed.value)
    return {
      term,
      week: term ? teachingWeek(today.value, term) : null,
      open: todays.filter((event) => event.kind === 'window'),
      exams: todays.filter((event) => event.kind === 'exam_period'),
      holiday: todays.find((event) => event.kind === 'holiday') ?? null,
      next: upcoming.value.find((event) => event.first > today.value) ?? null,
    }
  })

  function remember() {
    writePrefs({
      view: chosenView.value,
      filters: [...filters.value],
      known: FILTERS,
      lectures: lectures.value,
    })
  }

  function prev() {
    cursor.value = shiftMonth(cursor.value, -1)
  }

  function next() {
    cursor.value = shiftMonth(cursor.value, 1)
  }

  function goToday() {
    today.value = toYmd()
    cursor.value = monthKey(today.value)
  }

  function goTo(key) {
    if (key) cursor.value = monthKey(key)
  }

  function setView(value) {
    chosenView.value = value
    remember()
  }

  function toggleFilter(filter) {
    if (filter === 'lectures') {
      setLectures(!lectures.value)
      return
    }
    const next = new Set(filters.value)
    next.has(filter) ? next.delete(filter) : next.add(filter)
    filters.value = next
    remember()
  }

  function setLectures(value) {
    lectures.value = Boolean(value)
    remember()
  }

  function openEvent(event) {
    selectedDay.value = ''
    selected.value = event
  }

  function openDay(key) {
    selected.value = null
    selectedDay.value = key
  }

  function closeDetails() {
    selected.value = null
    selectedDay.value = ''
  }

  const dayEvents = computed(() =>
    selectedDay.value ? eventsOn(selectedDay.value, events.value) : [],
  )

  let media = null
  const onMedia = () => (phone.value = Boolean(media?.matches))
  onMounted(() => {
    media = window.matchMedia?.(PHONE) ?? null
    onMedia()
    media?.addEventListener?.('change', onMedia)
  })
  onBeforeUnmount(() => media?.removeEventListener?.('change', onMedia))

  return reactive({
    today,
    cursor,
    phone,
    view,
    filters,
    offered,
    lectures,
    loading: computed(() => loading.value || turning.value),
    failed,
    data,
    viewer,
    terms,
    events,
    grid,
    weeks,
    agenda,
    counts,
    now,
    upcoming,
    selected,
    selectedDay,
    dayEvents,
    reload: () => Promise.all([readMonth(), readAhead()]),
    prev,
    next,
    goToday,
    goTo,
    setView,
    toggleFilter,
    setLectures,
    openEvent,
    openDay,
    closeDetails,
    daysUntil: (key) => daysFrom(today.value, key),
  })
}
