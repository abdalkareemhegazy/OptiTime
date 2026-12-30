/**
 * Pure helpers for the coordinator's weekly board: colours, day names,
 * conflict prediction and issue summaries. Kept free of Vue so they are easy
 * to reason about and test.
 */

import { normalizeWeeks, weeksOverlap } from '@/features/coordinator-schedule/lib/weekPattern'
import { dateFormat } from '@/lib/formats'
import { toMinutes } from '@/lib/clock'

/* ---- Course colours ----------------------------------------------------------- */

// A curated wheel rather than random hues, so every course reads well on white.
const HUES = [248, 272, 296, 326, 350, 16, 34, 142, 160, 176, 192, 210, 228]

/** Stable hue for a course, derived from its code (or id). */
export function courseHue(key) {
  const text = `${key || ''}`
  let hash = 0
  for (let index = 0; index < text.length; index += 1) {
    hash = (hash * 31 + text.charCodeAt(index)) >>> 0
  }
  return HUES[hash % HUES.length]
}

/* ---- Days ----------------------------------------------------------------------- */

const DAY_VALUES = ['sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat']

/** Localized weekday name for a board day value such as "sun". */
export function dayName(value, locale, style = 'long') {
  const index = DAY_VALUES.indexOf(`${value || ''}`.slice(0, 3).toLowerCase())
  if (index < 0) return `${value || ''}`
  // 7 January 2024 was a Sunday, so adding the index lands on the right weekday.
  const format = dateFormat(locale, { weekday: style, timeZone: 'UTC' })
  return format.format(new Date(Date.UTC(2024, 0, 7 + index)))
}

export function todayValue(date = new Date()) {
  return DAY_VALUES[date.getDay()]
}

/**
 * Whether a day is open for this stretch of time.
 *
 * A day nobody has shaped is open throughout: shaping Thursday must not
 * quietly close Sunday. A shaped day is open only inside its stretches, and a
 * lecture may not straddle the gap between two of them.
 *
 * @param {Record<string, Array<{start: number, end: number}>>} windowsByDay
 */
export function dayIsOpen(windowsByDay, day, startMinutes, endMinutes) {
  const windows = windowsByDay?.[day] ?? []
  if (!windows.length) return true

  return windows.some((window) => startMinutes >= window.start && endMinutes <= window.end)
}

/** A lecture's length in words: "1 h 30 min", in the reader's language. */
export function durationLabel(minutes, t) {
  const total = Math.max(0, Math.round(Number(minutes) || 0))
  const hours = Math.floor(total / 60)
  const rest = total % 60
  if (hours && rest)
    return t('pages.coordinatorWeeklySchedule.board.durationHm', { h: hours, m: rest })
  if (hours) return t('pages.coordinatorWeeklySchedule.board.durationH', { h: hours })
  return t('pages.coordinatorWeeklySchedule.board.durationM', { m: rest })
}

/* ---- Cells and conflicts ------------------------------------------------------ */

export function cellKey(day, start) {
  return `${day}|${start}`
}

/* ---- Lectures as stretches of time ---------------------------------------------- */

/** When a session starts and ends, in minutes from midnight. */
export function sessionSpan(session) {
  const start = toMinutes(session?.start)
  const end = toMinutes(session?.end)
  return {
    start,
    end: Number.isFinite(end) && end > start ? end : start,
  }
}

/** How long a session lasts, in minutes. */
export function sessionMinutes(session) {
  const { start, end } = sessionSpan(session)
  return Number.isFinite(start) && Number.isFinite(end) ? Math.max(0, end - start) : 0
}

/** Whether two sessions run at the same time on the same day. */
function sessionsOverlap(a, b) {
  if (!a || !b || a.day !== b.day) return false
  const left = sessionSpan(a)
  const right = sessionSpan(b)
  return left.start < right.end && right.start < left.end
}

/**
 * Whether two sessions ever meet: at the same time, in a week both are held
 * (Phase 6, step 6). An odd-week lab and an even-week lab at one hour never do.
 */
export function sessionsMeet(a, b) {
  return sessionsOverlap(a, b) && weeksOverlap(a?.week_pattern, b?.week_pattern)
}

/**
 * Whether a teacher, a room or anything else is busy for a stretch: one of
 * its busy windows on that day overlaps it, in a week both are held.
 *
 * @param {Array<{day: string, start: string, end: string, weeks?: string}>} windows
 */
export function windowsHold(windows, day, startMinutes, endMinutes, weeks = 'every') {
  return (windows ?? []).some(
    (window) =>
      window.day === day &&
      toMinutes(window.start) < endMinutes &&
      startMinutes < toMinutes(window.end) &&
      weeksOverlap(window.weeks, weeks),
  )
}

/**
 * Side-by-side lanes for one day: lectures that run at the same time share the
 * width of the column, in the order they start, the way a calendar draws them.
 *
 * @returns {Map<string, {lane: number, lanes: number}>} by session id
 */
export function laneLayout(sessionsOfOneDay) {
  const placed = new Map()
  const sorted = (sessionsOfOneDay ?? [])
    .map((session) => ({ session, ...sessionSpan(session) }))
    .sort((a, b) => a.start - b.start || b.end - a.end)

  // A run of lectures that touch each other is laid out together, so their
  // widths line up; a gap starts a fresh run.
  let run = []
  let runIndex = 0
  let runEnd = -1
  /** When each lane of the run is free again: its last lecture is the one that ends last. */
  let freeAt = []

  const closeRun = () => {
    for (const { session, lane } of run) {
      placed.set(session.id, {
        lane,
        lanes: freeAt.length,
        // Which run this belongs to, so a board that cannot draw them all side
        // by side knows which ones to fold away together.
        cluster: runIndex,
        clusterStart: run[0].start,
        clusterEnd: runEnd,
      })
    }
    if (run.length) runIndex += 1
    run = []
    runEnd = -1
    freeAt = []
  }

  for (const { session, start, end } of sorted) {
    if (run.length && start >= runEnd) closeRun()
    const free = freeAt.findIndex((minutes) => minutes <= start)
    const lane = free < 0 ? freeAt.length : free
    freeAt[lane] = end
    run.push({ session, start, lane })
    runEnd = Math.max(runEnd, end)
  }
  closeRun()

  return placed
}

/**
 * Sessions that share this session's room or instructor while it is running.
 * Two lectures clash when they overlap at all, not only when they start
 * together: 08:00–10:00 and 09:00–10:00 are in each other's way.
 */
export function clashesFor(session, sessions) {
  if (!session) return []
  const all = sessions instanceof Map ? [...sessions.values()].flat() : (sessions ?? [])
  const clashes = []
  for (const other of all) {
    if (other.id === session.id || !sessionsMeet(session, other)) continue
    if (session.room_id && other.room_id === session.room_id) clashes.push({ type: 'room', other })
    if (session.instructor_id && other.instructor_id === session.instructor_id) {
      clashes.push({ type: 'instructor', other })
    }
  }
  return clashes
}

/**
 * While a session is dragged, predicts what dropping it in each cell would do:
 * "blocked" (break or not a study slot), "clash" (room or instructor already
 * taken there, on the board or by another faculty's timetable in force),
 * "closed" (a time its teacher closed for the term) or "ok". The session's own
 * cell is "self". Lectures held in alternate weeks do not meet (Phase 6, step 6).
 *
 * @param {{ closed?: Map<string, object[]>, teachersElsewhere?: Map<string, object[]>, roomsElsewhere?: Map<string, object[]> }} [around]
 *   the teachers' closed hours and what other faculties' timetables hold, by id
 */
export function predictDrops(session, sessions, days, slots, windowsByDay = {}, around = {}) {
  const hints = new Map()
  if (!session) return hints
  const all = sessions instanceof Map ? [...sessions.values()].flat() : (sessions ?? [])
  const minutes = sessionMinutes(session) || 0
  const lastEnd = slots.length ? toMinutes(slots[slots.length - 1].end) : NaN
  const breaks = slots
    .filter((slot) => slot.blocked)
    .map((slot) => ({ start: toMinutes(slot.start), end: toMinutes(slot.end) }))
  const rivals = rivalsByDay(session, all)

  for (const day of days) {
    const sameDay = rivals.get(day.value) ?? []
    for (const slot of slots) {
      const key = cellKey(day.value, slot.start)
      const start = toMinutes(slot.start)
      const end = start + minutes
      if (day.value === session.day && slot.start === session.start) {
        hints.set(key, 'self')
        continue
      }
      // The lecture keeps its length when it moves, so what matters is whether
      // the whole of it fits here: past the end of the day, or across a break,
      // it does not.
      const runsPastDay = Number.isFinite(lastEnd) && end > lastEnd
      const hitsBreak = breaks.some((other) => other.start < end && start < other.end)
      const dayShut = !dayIsOpen(windowsByDay, day.value, start, end)
      if (runsPastDay || hitsBreak || dayShut) {
        hints.set(key, 'blocked')
        continue
      }
      // A zero-length lecture meets only what runs across its moment.
      const until = end > start ? end : start
      const weeks = session.week_pattern
      const taken =
        sameDay.some(
          (other) => other.start < until && start < other.end && weeksOverlap(other.weeks, weeks),
        ) ||
        windowsHold(around.roomsElsewhere?.get(session.room_id), day.value, start, end, weeks) ||
        windowsHold(
          around.teachersElsewhere?.get(session.instructor_id),
          day.value,
          start,
          end,
          weeks,
        )
      const closed = windowsHold(
        around.closed?.get(session.instructor_id),
        day.value,
        start,
        end,
        weeks,
      )
      hints.set(key, taken ? 'clash' : closed ? 'closed' : 'ok')
    }
  }
  return hints
}

/**
 * What can stand in a lecture's way when it moves, by day: only a lecture in
 * its room or with its teacher can, so those are picked out of the week once,
 * their times read once, rather than the whole week weighed at every cell of
 * every day — a week of a whole university holds thousands of lectures.
 */
function rivalsByDay(session, sessions) {
  const byDay = new Map()
  for (const other of sessions) {
    if (other.id === session.id) continue
    const sameRoom = session.room_id && other.room_id === session.room_id
    const sameTeacher = session.instructor_id && other.instructor_id === session.instructor_id
    if (!sameRoom && !sameTeacher) continue
    const { start, end } = sessionSpan(other)
    const list = byDay.get(other.day) ?? []
    list.push({ start, end, weeks: normalizeWeeks(other.week_pattern) })
    byDay.set(other.day, list)
  }
  return byDay
}

/* ---- Comparing a generated plan with the current one ------------------------------ */

function placementKey(session) {
  return [
    session.section_instructor_id || session.section_id,
    session.day,
    session.start,
    session.end,
    session.room_id,
  ].join('|')
}

/** Ids of generated sessions whose placement does not exist in the current plan. */
export function changedPlacements(generated, current) {
  const existing = new Map()
  for (const session of current ?? []) {
    const key = placementKey(session)
    existing.set(key, (existing.get(key) ?? 0) + 1)
  }
  const changed = new Set()
  for (const session of generated ?? []) {
    const key = placementKey(session)
    const left = existing.get(key) ?? 0
    if (left > 0) existing.set(key, left - 1)
    else changed.add(session.id)
  }
  return changed
}

export function initials(name) {
  const parts = `${name || ''}`.trim().split(/\s+/).filter(Boolean)
  if (!parts.length) return '?'
  const first = parts[0].charAt(0)
  const last = parts.length > 1 ? parts[parts.length - 1].charAt(0) : ''
  return `${first}${last}`.toUpperCase()
}
