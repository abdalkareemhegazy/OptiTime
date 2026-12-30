/**
 * One person's own teaching week.
 *
 * The instructor dashboard already worked this out — what is on today, what is
 * next, how heavy the week is against the hours that were agreed — but it kept
 * the answers to itself, so the timetable page had no way to say any of it.
 * That reading lives here now, and the dashboard takes it from the same place.
 *
 * `placeWeek` is the part the old board was missing altogether: it decides
 * where a lecture sits on the grid and how many slots it covers, and it names
 * the lectures that fit nowhere instead of dropping them.
 */
import { todayValue } from '@/features/coordinator-schedule/lib/scheduleBoard'
import { weeklyShare } from '@/features/coordinator-schedule/lib/weekPattern'
import { toMinutes } from '@/lib/clock'

const DAYS = Object.freeze(['sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat'])

/**
 * The lectures of one week, grouped the way a teacher reads them: today first,
 * then what is coming.
 */
export function buildWeek(sessions, { now = new Date() } = {}) {
  const today = todayValue(now)
  const nowMinutes = now.getHours() * 60 + now.getMinutes()

  const byDay = new Map(DAYS.map((day) => [day, []]))
  for (const session of sessions) {
    if (byDay.has(session.day)) byDay.get(session.day).push(session)
  }
  for (const list of byDay.values()) {
    list.sort((a, b) => toMinutes(a.start) - toMinutes(b.start))
  }

  const todaysLectures = byDay.get(today) ?? []
  const remainingToday = todaysLectures.filter((item) => toMinutes(item.end) > nowMinutes)

  // The next lecture is the next one today, else the first on the next day
  // that has any, looking a week ahead at most.
  let next = remainingToday[0] ?? null
  let nextIsToday = Boolean(next)
  if (!next) {
    const start = DAYS.indexOf(today)
    for (let step = 1; step <= 7 && !next; step += 1) {
      const day = DAYS[(start + step) % 7]
      const list = byDay.get(day) ?? []
      if (list.length) next = list[0]
    }
    nextIsToday = false
  }

  /** The lecture happening right now, if one is. */
  const current =
    todaysLectures.find(
      (item) => toMinutes(item.start) <= nowMinutes && toMinutes(item.end) > nowMinutes,
    ) ?? null

  return {
    today,
    todaysLectures,
    remainingToday,
    current,
    next,
    nextIsToday,
    perDay: DAYS.map((day) => ({ day, count: (byDay.get(day) ?? []).length })).filter(
      (row) => row.count > 0,
    ),
  }
}

/**
 * What the week adds up to, and how it sits against what was agreed: each of
 * the person's own lectures as long as it runs, one held every other week
 * counting half a week (never a course's credit hours).
 */
export function buildLoad(sessions, instructor) {
  const minutes = sessions.reduce((total, session) => {
    const span = toMinutes(session.end) - toMinutes(session.start)
    return (
      total + (Number.isFinite(span) && span > 0 ? span * weeklyShare(session.week_pattern) : 0)
    )
  }, 0)

  const hours = Math.round((minutes / 60) * 10) / 10
  const min = Number(instructor?.min_work_hours_per_week)
  const max = Number(instructor?.max_work_hours_per_week)
  const hasRange = Number.isFinite(min) && Number.isFinite(max) && max > 0

  const courses = new Set()
  const rooms = new Set()
  const students = new Set()
  for (const session of sessions) {
    if (session.course_id) courses.add(session.course_id)
    if (session.room_name) rooms.add(session.room_name)
    for (const student of session.students ?? []) {
      if (student.id) students.add(student.id)
    }
  }

  return {
    lectures: sessions.length,
    minutes,
    hours,
    courses: courses.size,
    rooms: rooms.size,
    students: students.size,
    range: hasRange ? { min, max } : null,
    // Only meaningful against an agreed range; below it there is room for more,
    // above it the timetable is asking for more than was agreed.
    under: hasRange && hours < min,
    over: hasRange && hours > max,
    fill: hasRange ? Math.max(0, Math.min(100, Math.round((hours / max) * 100))) : 0,
  }
}

/**
 * Which of a person's lectures their timetable can show.
 *
 * The table gives every lecture a row of its own time, so the only lecture it
 * cannot show is one on a day that is not a study day any more, or one whose
 * times do not make sense. Those are named on the page rather than dropped.
 *
 * @param {Array<Record<string, unknown>>} sessions
 * @param {Array<string|{value: string}>} days
 * @returns {{ shown: Array<Record<string, unknown>>, unplaced: Array<Record<string, unknown>> }}
 */
export function splitByStudyDays(sessions, days = []) {
  const taught = new Set(days.map((day) => (typeof day === 'string' ? day : day?.value)))
  const shown = []
  const unplaced = []
  for (const session of sessions) {
    const start = toMinutes(session.start)
    const end = toMinutes(session.end)
    const sound = Number.isFinite(start) && Number.isFinite(end) && end > start
    if (sound && taught.has(session.day)) shown.push(session)
    else unplaced.push(session)
  }
  return { shown, unplaced }
}
