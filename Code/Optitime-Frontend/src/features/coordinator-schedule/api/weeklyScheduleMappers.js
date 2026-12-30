import { normalizeWeeks } from '@/features/coordinator-schedule/lib/weekPattern'
import { toMinutes, toTime } from '@/lib/clock'

/** @param {string|undefined|null} t */
function substrTime(t) {
  if (t == null) return ''
  const s = String(t)
  return s.length >= 5 ? s.slice(0, 5) : s
}

const LONG_DAY_TO_SHORT = {
  sunday: 'sun',
  monday: 'mon',
  tuesday: 'tue',
  wednesday: 'wed',
  thursday: 'thu',
  friday: 'fri',
  saturday: 'sat',
}

/**
 * Weekly API item (instructor/student) → board session shape.
 * @param {Record<string, unknown>} item
 */
export function mapWeeklyApiItemToBoardSession(item) {
  const section = item.section && typeof item.section === 'object' ? item.section : {}
  const course = section.course && typeof section.course === 'object' ? section.course : {}
  const room = item.room && typeof item.room === 'object' ? item.room : {}
  const longDay = `${item.day_of_week || ''}`.trim().toLowerCase()
  const shortDay = LONG_DAY_TO_SHORT[longDay] || longDay
  const rawStudents = Array.isArray(item.students) ? item.students : []

  // Both names are carried and the one shown leads with Arabic, because that is
  // the language the app opens in; `name` alone resolves to English server-side,
  // so an Arabic screen had nothing else to show.
  const nameAr = `${course.name_ar || course.name || ''}`.trim()
  const nameEn = `${course.name_en || course.name || ''}`.trim()

  return {
    id: item.id,
    day: shortDay,
    start: substrTime(item.start_time),
    end: substrTime(item.end_time),
    course_id: `${item.course_id || course.id || ''}`.trim(),
    section_id: `${item.section_id || section.id || ''}`.trim(),
    instructor_id: `${item.instructor_id || ''}`.trim(),
    course_offering_id: `${item.course_offering_id || ''}`.trim(),
    section_instructor_id: `${item.section_instructor_id || ''}`.trim(),
    room_id: `${item.room_id || ''}`.trim(),
    // Every week, or every other week (Phase 6, step 6).
    week_pattern: normalizeWeeks(item.week_pattern),
    course_code: `${course.code || ''}`.trim(),
    course_name: nameAr || nameEn,
    course_name_ar: nameAr,
    course_name_en: nameEn,
    // The section has a name; screens were falling back to printing its id.
    section_name: `${section.section_name || section.section_number || ''}`.trim(),
    section_type: `${section.section_type || ''}`.trim(),
    // The part of the course it is, for the cards and the sheets taken out:
    // theory, lab or tutorial when the answer says, else a lab by its room.
    section_component: `${section.component || ''}`.trim(),
    is_lab: section.section_type === 'lab',
    // Arabic first, for the same reason as the course: `name` is an accessor
    // that resolves to English, so leading with it shows an Arabic screen the
    // English room whenever a room has both.
    room_name: `${room.name_ar || room.name_en || room.name || ''}`.trim(),
    room_name_ar: `${room.name_ar || room.name || ''}`.trim(),
    room_name_en: `${room.name_en || room.name || ''}`.trim(),
    instructor_name: `${item.instructor_name || ''}`.trim(),
    students_count: Number(item.students_count ?? rawStudents.length) || 0,
    students: rawStudents.map((s) => ({
      id: `${s?.id || ''}`.trim(),
      name: `${s?.name || ''}`.trim(),
      university_number: `${s?.university_number || ''}`.trim(),
      year_level: s?.year_level,
      study_status: `${s?.study_status || ''}`.trim(),
    })),
  }
}

/** A lecture the server has saved; the board's own, not yet saved, have other ids. */
export const SAVED_ID = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i

/**
 * Board sessions → PUT /schedules/{id}/sessions body rows. A lecture already
 * saved carries its id, so it is changed in place rather than made again.
 * @param {Array<Record<string, unknown>>} sessions
 */
export function boardSessionsToSyncPayload(sessions) {
  return (Array.isArray(sessions) ? sessions : []).map((s) => ({
    ...(SAVED_ID.test(`${s.id || ''}`) ? { id: `${s.id}` } : {}),
    room_id: `${s.room_id || ''}`.trim(),
    section_instructor_id: `${s.section_instructor_id || ''}`.trim(),
    course_offering_id: `${s.course_offering_id || ''}`.trim(),
    day: `${s.day || ''}`.trim(),
    start: `${s.start || ''}`.trim(),
    end: `${s.end || ''}`.trim(),
    week_pattern: normalizeWeeks(s.week_pattern),
    is_locked: Boolean(s.is_locked),
  }))
}

/**
 * Board sessions → the body of POST /schedules/{id}/check (Phase 6, step 6):
 * every lecture with the board's own id, saved or not, so the answer can be
 * read back lecture by lecture.
 * @param {Array<Record<string, unknown>>} sessions
 */
export function boardSessionsToCheckPayload(sessions) {
  return (Array.isArray(sessions) ? sessions : [])
    .filter((s) => s?.id && s.room_id && s.section_instructor_id && s.course_offering_id)
    .map((s) => ({
      id: `${s.id}`,
      room_id: `${s.room_id}`.trim(),
      section_instructor_id: `${s.section_instructor_id}`.trim(),
      course_offering_id: `${s.course_offering_id}`.trim(),
      day: `${s.day || ''}`.trim(),
      start: `${s.start || ''}`.trim(),
      end: `${s.end || ''}`.trim(),
      week_pattern: normalizeWeeks(s.week_pattern),
    }))
}

/**
 * The lectures locked on the board, as a generation keeps them (Phase 6, step 6).
 * @param {Array<Record<string, unknown>>} sessions
 */
export function boardSessionsToLockedPayload(sessions) {
  return (Array.isArray(sessions) ? sessions : [])
    .filter(
      (s) => s?.is_locked && s.room_id && s.section_instructor_id && s.day && s.start && s.end,
    )
    .map((s) => ({
      id: `${s.id || ''}`.slice(0, 64),
      section_instructor_id: `${s.section_instructor_id}`.trim(),
      room_id: `${s.room_id}`.trim(),
      day: `${s.day}`.trim(),
      start: `${s.start}`.trim(),
      end: `${s.end}`.trim(),
      week_pattern: normalizeWeeks(s.week_pattern),
    }))
}

/**
 * Board sessions → the lectures a run keeps where they are for itself alone
 * (Phase 6, step 7): what is not to be built again when only the missing
 * lectures, or only those caught in a clash, are. Locked ones go as locked.
 *
 * @param {Array<Record<string, unknown>>} sessions
 */
export function boardSessionsToKeptPayload(sessions) {
  return (Array.isArray(sessions) ? sessions : [])
    .filter(
      (s) => !s?.is_locked && s?.room_id && s.section_instructor_id && s.day && s.start && s.end,
    )
    .map((s) => ({
      id: `${s.id || ''}`.slice(0, 64),
      section_instructor_id: `${s.section_instructor_id}`.trim(),
      room_id: `${s.room_id}`.trim(),
      day: `${s.day}`.trim(),
      start: `${s.start}`.trim(),
      end: `${s.end}`.trim(),
      week_pattern: normalizeWeeks(s.week_pattern),
    }))
}

const BOARD_VALID_DAYS = ['sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat']
const WEEK_ORDER = ['sat', 'sun', 'mon', 'tue', 'wed', 'thu', 'fri']

function boardOverlaps(startA, endA, startB, endB) {
  return startA < endB && endA > startB
}

/**
 * Build weekly board columns/rows from API `board` payload (same shape as instructor availability grid context).
 * @param {Record<string, unknown>|null|undefined} board
 * @returns {{ enabledStudyDayValues: string[], timeSlots: Array<{ start: string, end: string, blocked: boolean }>, blockedSlotStarts: string[] }}
 */
export function deriveWeeklyBoardGrid(board) {
  const settings = board && typeof board === 'object' ? board : {}
  const studyDays = Array.isArray(settings.study_days) ? settings.study_days : []
  let enabledStudyDayValues = studyDays
    .filter((item) => item && item.enabled)
    .map((item) => `${item.value || ''}`.trim())
    .filter((item) => BOARD_VALID_DAYS.includes(item))

  if (enabledStudyDayValues.length === 0) {
    enabledStudyDayValues = ['sun', 'mon', 'tue', 'wed', 'thu']
  }
  // Calendar order, Saturday first: the columns of a week are the week.
  enabledStudyDayValues = [...enabledStudyDayValues].sort(
    (a, b) => WEEK_ORDER.indexOf(a) - WEEK_ORDER.indexOf(b),
  )

  const dayStartMinutes = toMinutes(`${settings.day_start || '08:00'}`.slice(0, 5))
  const dayEndMinutes = toMinutes(`${settings.day_end || '16:00'}`.slice(0, 5))
  // The day is measured in steps: a lecture may start on any of them and lasts
  // as long as it lasts, so the one after it starts the moment it ends.
  const stepMinutes = Math.max(5, Number(settings.step_minutes) || 30)
  // What a lecture added by hand starts out as, before its own length is set.
  // Nothing in the rules fixes a lecture's length any more, so this is only
  // the dialog's opening number, not a shape the week is cut into.
  const defaultMeetingMinutes = 60
  const breaks = (Array.isArray(settings.break_times) ? settings.break_times : []).filter(
    (item) => item?.enabled,
  )

  const timeSlots = []
  if (
    Number.isFinite(dayStartMinutes) &&
    Number.isFinite(dayEndMinutes) &&
    dayEndMinutes > dayStartMinutes
  ) {
    for (let start = dayStartMinutes; start + stepMinutes <= dayEndMinutes; start += stepMinutes) {
      const end = start + stepMinutes
      const blocked = breaks.some((item) =>
        boardOverlaps(
          start,
          end,
          toMinutes(`${item.start}`.slice(0, 5)),
          toMinutes(`${item.end}`.slice(0, 5)),
        ),
      )
      timeSlots.push({
        start: toTime(start),
        end: toTime(end),
        blocked,
        startMinutes: start,
        endMinutes: end,
        // A step that begins a whole hour carries the hour's label.
        onTheHour: start % 60 === 0,
      })
    }
  }

  const blockedSlotStarts = timeSlots.filter((item) => item.blocked).map((item) => item.start)

  // When each day is open. A day with no stretches is open throughout, which
  // is what a week without shapes has always meant.
  const dayWindows = {}
  for (const row of Array.isArray(settings.day_windows) ? settings.day_windows : []) {
    const day = `${row?.day ?? ''}`.slice(0, 3)
    const from = toMinutes(`${row?.start ?? ''}`.slice(0, 5))
    const to = toMinutes(`${row?.end ?? ''}`.slice(0, 5))
    if (!day || !Number.isFinite(from) || !Number.isFinite(to) || to <= from) continue
    dayWindows[day] = [
      ...(dayWindows[day] ?? []),
      { start: from, end: to, kind: `${row.kind ?? ''}` },
    ]
  }
  for (const list of Object.values(dayWindows)) list.sort((a, b) => a.start - b.start)

  return {
    enabledStudyDayValues,
    timeSlots,
    blockedSlotStarts,
    stepMinutes,
    defaultMeetingMinutes,
    dayStartMinutes,
    dayEndMinutes,
    dayWindows,
  }
}
