import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { queryOf } from '@/api/queryOf'
import { useFresh } from '@/api/useFresh'
import { countKey } from '@/lib/countKey'
import { lecturesOf } from '@/features/coordinator-schedule/api/weekAnswers'
import { deriveWeeklyBoardGrid } from '@/features/coordinator-schedule/api/weeklyScheduleMappers'
import { courseHue } from '@/features/coordinator-schedule/lib/scheduleBoard'
import { splitByStudyDays } from '@/features/coordinator-schedule/lib/selfWeek'
import { nameSessionsFor } from '@/features/coordinator-schedule/lib/sessionNames'
import {
  openMinutesByDay,
  roomUsage,
  teacherLoads,
  weeklyMinutes,
} from '@/features/coordinator-schedule/lib/studioMetrics'
import { useTimetableExport } from '@/features/coordinator-schedule/model/composables/useTimetableExport'
import { collatorFor, numberFormat } from '@/lib/formats'
import { localName } from '@/lib/names'

const KEY = 'pages.unitTimetable'
const LEVELS = 'pages.timetableStudio.explorer.levels'
/** A part of the week by its value's first letter: a cohort, a teacher, a room. */
const KINDS = { c: 'cohorts', t: 'teachers', r: 'rooms' }

/**
 * The published week of a faculty or a department, to read: for a dean, a
 * head of department, or anyone whose view of timetables reaches further.
 * The server decides what they may see; the page offers only those units.
 *
 * The week reads whole, or narrowed to one part of it: a year of a
 * department (its students' week), a teacher, or a room. Each part, or a page
 * for each part of a kind, goes out as a PDF, to the printer, to Excel or to
 * a calendar. The unit and the part stay in the address, so a view can be
 * shared or come back to.
 */
export function useUnitTimetablePage() {
  const { t, te, locale } = useI18n()
  const route = useRoute()
  const router = useRouter()

  /** The unit asked for, `faculty:<id>` or `department:<id>`; else the widest the person reaches. */
  const asked = ref(typeof route.query.unit === 'string' ? route.query.unit : '')
  const { data, loading, turning, failed, error, reload } = useFresh(
    () => {
      const [type, id] = asked.value.split(':')
      return `/timetables/unit${queryOf({
        faculty_id: type === 'faculty' ? id : '',
        department_id: type === 'department' ? id : '',
      })}`
    },
    // Each lecture with what the week is read and taken out by: the course's year and
    // department, the teacher's department and limit, the room's seats and building.
    { map: (answer) => ({ ...answer, lectures: lecturesOf(answer) }), hold: true },
  )
  const forbidden = computed(() => failed.value && error.value?.status === 403)
  const loadError = computed(() => failed.value && !forbidden.value)
  /** 'no_semester' | 'not_published' | 'empty' | 'published' */
  const state = computed(() => data.value?.state ?? '')
  const semester = computed(() => data.value?.semester ?? null)
  const units = computed(() => data.value?.units ?? [])
  /** The unit shown: { type: 'all'|'faculty'|'department'|'none', id } */
  const unit = computed(() => data.value?.unit ?? { type: 'none', id: null })
  const totals = computed(
    () => data.value?.totals ?? { lectures: 0, courses: 0, teachers: 0, rooms: 0, hours: 0 },
  )

  /** The part the week is narrowed to: 'c:<department>|<year>', 't:<teacher>', 'r:<room>', or ''. */
  const focus = ref(typeof route.query.focus === 'string' ? route.query.focus : '')
  /** The part pointed at in the explorer, lit on the board. */
  const hover = ref('')

  const sessions = computed(() => nameSessionsFor(data.value?.lectures ?? [], locale.value))
  const grid = computed(() => deriveWeeklyBoardGrid(data.value?.board ?? null))
  const slots = computed(() => grid.value.timeSlots)
  const days = computed(() =>
    grid.value.enabledStudyDayValues.map((value) => ({ value, label: t(`common.days.${value}`) })),
  )

  // The table asks "is this one a lab?" of a set.
  const labIds = computed(
    () =>
      new Set(
        sessions.value
          .filter((session) => session.section_type === 'lab')
          .map((session) => session.id),
      ),
  )

  function nameOf(entity) {
    if (!entity) return ''
    return (
      (locale.value === 'ar' ? entity.name_ar : entity.name_en) ||
      entity.name_ar ||
      entity.name_en ||
      ''
    )
  }

  /** What the picker offers: the whole institution when reached, each faculty, each department. */
  const canSeeAll = computed(() => Boolean(data.value?.global))
  const choiceValue = computed(() =>
    unit.value.type === 'all' || unit.value.type === 'none'
      ? unit.value.type
      : `${unit.value.type}:${unit.value.id}`,
  )

  const unitName = computed(() => {
    if (unit.value.type === 'all') return t(`${KEY}.allUnits`)
    for (const faculty of units.value) {
      if (unit.value.type === 'faculty' && faculty.id === unit.value.id) return nameOf(faculty)
      const department = faculty.departments.find((d) => d.id === unit.value.id)
      if (department) return `${nameOf(department)} · ${nameOf(faculty)}`
    }
    return ''
  })

  const termName = computed(() => (semester.value ? localName(semester.value) : ''))

  /* ---- The unit, in the address -------------------------------------------------------- */

  function keepInAddress() {
    const query = { ...route.query }
    const value = choiceValue.value
    if (value && value !== 'none') query.unit = value
    else delete query.unit
    if (focus.value) query.focus = focus.value
    else delete query.focus
    if (query.unit === route.query.unit && query.focus === route.query.focus) return
    router.replace({ query }).catch(() => {})
  }

  function choose(value) {
    asked.value = value === 'all' ? '' : value
  }

  // One they no longer reach falls back to the widest, rather than a closed door.
  watch(forbidden, (shut) => {
    if (!shut || !asked.value) return
    asked.value = ''
    focus.value = ''
  })

  /* ---- The week's parts: its cohorts, teachers and rooms -------------------------------- */

  const departmentIndex = computed(() => {
    const map = new Map()
    for (const faculty of units.value) {
      for (const department of faculty.departments ?? []) {
        map.set(`${department.id}`, { ...department, faculty })
      }
    }
    return map
  })
  const facultyIndex = computed(
    () => new Map(units.value.map((faculty) => [`${faculty.id}`, faculty])),
  )

  /** A lecture's cohort: its course's department and year. */
  function cohortKeyOf(session) {
    if (!session.department_id) return ''
    return `c:${session.department_id}|${session.course_level || ''}`
  }

  function matches(session, value) {
    const id = `${value}`.slice(2)
    switch (`${value}`.slice(0, 1)) {
      case 't':
        return `${session.instructor_id}` === id
      case 'r':
        return `${session.room_id}` === id
      case 'c':
        return cohortKeyOf(session) === value
      default:
        return true
    }
  }

  const hoursOf = (minutes) => Math.round((minutes / 60) * 10) / 10
  const number = (value) => numberFormat(locale.value).format(value)
  const lecturesText = (count) =>
    t(countKey('pages.timetableStudio.lectures', count, { zero: true }), { count })
  const hoursText = (minutes) =>
    t('pages.timetableStudio.explorer.hours', { count: number(hoursOf(minutes)) })

  function yearName(level) {
    if (!level) return ''
    return te(`${LEVELS}.${level}`)
      ? t(`${LEVELS}.${level}`)
      : t('pages.timetableStudio.explorer.levelN', { level })
  }

  /** The minutes the week is open for teaching, breaks and closed stretches left out. */
  const openWeekMinutes = computed(() =>
    [...openMinutesByDay(slots.value, grid.value.dayWindows, days.value).values()].reduce(
      (sum, minutes) => sum + minutes,
      0,
    ),
  )

  const groups = computed(() => {
    const maps = { cohorts: new Map(), teachers: new Map(), rooms: new Map() }
    const add = (group, value, seed, session) => {
      const entry = maps[group].get(value) ?? { ...seed, value, count: 0, conflicts: 0, minutes: 0 }
      entry.count += 1
      entry.minutes += weeklyMinutes(session)
      maps[group].set(value, entry)
    }
    for (const session of sessions.value) {
      const cohort = cohortKeyOf(session)
      if (cohort) {
        add(
          'cohorts',
          cohort,
          { department: session.department, level: session.course_level },
          session,
        )
      }
      if (session.instructor_id) {
        add(
          'teachers',
          `t:${session.instructor_id}`,
          {
            id: `${session.instructor_id}`,
            label: session.instructor_name || '—',
            department: session.instructor_department,
            max: session.instructor_max_hours,
          },
          session,
        )
      }
      if (session.room_id) {
        add(
          'rooms',
          `r:${session.room_id}`,
          {
            id: `${session.room_id}`,
            label: session.room_name || '—',
            building: session.building,
            capacity: session.room_capacity,
          },
          session,
        )
      }
    }
    const collator = collatorFor(locale.value)

    const cohorts = [...maps.cohorts.values()]
      .map((entry) => {
        const id = `${entry.department?.id || ''}`
        const department = departmentIndex.value.get(id) ?? entry.department
        const faculty =
          departmentIndex.value.get(id)?.faculty ??
          facultyIndex.value.get(`${entry.department?.faculty_id || ''}`)
        const name = nameOf(department) || entry.department?.code || '—'
        return {
          ...entry,
          label: [name, yearName(entry.level)].filter(Boolean).join(' · '),
          // The heading it falls under: its faculty.
          section: nameOf(faculty),
          sub: `${lecturesText(entry.count)} · ${hoursText(entry.minutes)}`,
          hue: courseHue(id),
          order: name,
        }
      })
      .sort((a, b) => collator.compare(a.order, b.order) || a.level - b.level)

    const teachers = [...maps.teachers.values()]
      .map((entry) => {
        const max = Number(entry.max) || 0
        return {
          ...entry,
          // Under their department.
          section: nameOf(entry.department),
          sub: max
            ? t('pages.timetableStudio.explorer.hoursOf', {
                count: number(hoursOf(entry.minutes)),
                max: number(max),
              })
            : `${lecturesText(entry.count)} · ${hoursText(entry.minutes)}`,
          meter: max ? entry.minutes / (max * 60) : undefined,
          over: max > 0 && entry.minutes > max * 60,
        }
      })
      .sort((a, b) => collator.compare(a.label, b.label))

    const rooms = [...maps.rooms.values()]
      .map((entry) => {
        const seats = Number(entry.capacity) || 0
        const share = openWeekMinutes.value ? Math.min(1, entry.minutes / openWeekMinutes.value) : 0
        const used = t('pages.timetableStudio.explorer.used', { percent: Math.round(share * 100) })
        return {
          ...entry,
          // Under its building.
          section: nameOf(entry.building) || entry.building?.code || '',
          sub: seats
            ? `${t(countKey('pages.coordinatorWeeklySchedule.grid.seats', seats, { hundred: true }), { count: seats })} · ${used}`
            : used,
          meter: share,
        }
      })
      .sort((a, b) => collator.compare(a.label, b.label))

    return { cohorts, teachers, rooms }
  })

  function itemOf(value) {
    const kind = KINDS[`${value}`.slice(0, 1)]
    return kind ? (groups.value[kind].find((item) => item.value === value) ?? null) : null
  }

  const focusItem = computed(() => (focus.value ? itemOf(focus.value) : null))
  const focusKind = computed(() => KINDS[focus.value.slice(0, 1)] || '')

  // A part the week no longer has (another unit, another term) stops being the one shown.
  watch(groups, () => {
    if (focus.value && state.value && !focusItem.value) focus.value = ''
  })

  watch([focus, choiceValue], keepInAddress)

  function setFocus(value) {
    focus.value = value && itemOf(value) ? value : ''
    hover.value = ''
  }

  /** The week on the board: whole, or the part chosen. */
  const shownSessions = computed(() =>
    focus.value
      ? sessions.value.filter((session) => matches(session, focus.value))
      : sessions.value,
  )
  const placement = computed(() => splitByStudyDays(shownSessions.value, days.value))

  /** The lectures of the part pointed at, lit while the rest dims. */
  const hoverIds = computed(() => {
    if (!hover.value || hover.value === focus.value) return null
    return new Set(
      shownSessions.value
        .filter((session) => matches(session, hover.value))
        .map((session) => session.id),
    )
  })

  /** What the week shown holds, said above the board. */
  const shownSummary = computed(() => {
    const list = shownSessions.value
    const minutes = list.reduce((sum, session) => sum + weeklyMinutes(session), 0)
    const courses = new Set(list.map((session) => session.course_id)).size
    return {
      lectures: list.length,
      minutes,
      courses,
      text: [
        lecturesText(list.length),
        hoursText(minutes),
        t(countKey(`${KEY}.focus.courses`, courses, { hundred: true }), { count: courses }),
      ].join(' · '),
    }
  })

  /* ---- Taking it out -------------------------------------------------------------------- */

  const exportLists = computed(() =>
    Object.fromEntries(
      Object.entries(groups.value).map(([kind, list]) => [
        kind,
        list.map((item) => ({ value: item.value, label: item.label, section: item.section })),
      ]),
    ),
  )

  const teacherLimits = computed(() => {
    const map = new Map()
    for (const session of sessions.value) {
      if (session.instructor_id && session.instructor_max_hours) {
        map.set(`${session.instructor_id}`, {
          max_work_hours_per_week: session.instructor_max_hours,
        })
      }
    }
    return map
  })

  /** The rooms a set of lectures uses, with their seats. */
  function roomsOf(list) {
    const map = new Map()
    for (const session of list) {
      if (!session.room_id || map.has(`${session.room_id}`)) continue
      map.set(`${session.room_id}`, {
        id: `${session.room_id}`,
        name: session.room_name,
        capacity: session.room_capacity,
      })
    }
    return [...map.values()]
  }

  const exporter = useTimetableExport({
    sessions,
    days,
    slots,
    term: semester,
    title: computed(() => unitName.value || t(`${KEY}.title`)),
    subtitle: computed(() =>
      [termName.value, t(`${KEY}.print.published`)].filter(Boolean).join(' · '),
    ),
    lists: exportLists,
    matches,
    focus,
    extras: (list) => ({
      teachers: teacherLoads(list, teacherLimits.value),
      rooms: roomUsage(list, roomsOf(list), openWeekMinutes.value, (room) => room.name).filter(
        (room) => room.minutes > 0,
      ),
    }),
  })

  return {
    loading,
    turning,
    loadError,
    forbidden,
    state,
    semester,
    termName,
    units,
    unit,
    unitName,
    totals,
    sessions,
    days,
    slots,
    placement,
    labIds,
    canSeeAll,
    choiceValue,
    nameOf,
    choose,
    retry: reload,
    // The parts
    groups,
    focus,
    focusItem,
    focusKind,
    setFocus,
    hover,
    hoverIds,
    shownSessions,
    shownSummary,
    // Taking it out
    exporter,
  }
}
