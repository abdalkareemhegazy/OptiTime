/**
 * Pure helpers for the coordinator's weekly board: colours, day names,
 * conflict prediction and issue summaries. Kept free of Vue so they are easy
 * to reason about and test.
 */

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

function intlLocale(locale) {
  return locale === 'ar' ? 'ar-EG-u-nu-latn' : 'en-GB'
}

/** Localized weekday name for a board day value such as "sun". */
export function dayName(value, locale, style = 'long') {
  const index = DAY_VALUES.indexOf(`${value || ''}`.slice(0, 3).toLowerCase())
  if (index < 0) return `${value || ''}`
  // 7 January 2024 was a Sunday, so adding the index lands on the right weekday.
  return new Intl.DateTimeFormat(intlLocale(locale), { weekday: style, timeZone: 'UTC' }).format(
    new Date(Date.UTC(2024, 0, 7 + index)),
  )
}

export function todayValue(date = new Date()) {
  return DAY_VALUES[date.getDay()]
}

export function toMinutes(time) {
  const match = /^(\d{1,2}):(\d{2})/.exec(`${time || ''}`)
  return match ? Number(match[1]) * 60 + Number(match[2]) : NaN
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

/** Minutes from midnight back to "HH:MM". */
export function toTime(minutes) {
  const safe = Math.max(0, Math.round(Number(minutes) || 0))
  return `${String(Math.floor(safe / 60)).padStart(2, '0')}:${String(safe % 60).padStart(2, '0')}`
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
export function sessionsOverlap(a, b) {
  if (!a || !b || a.day !== b.day) return false
  const left = sessionSpan(a)
  const right = sessionSpan(b)
  return left.start < right.end && right.start < left.end
}

/** Sessions grouped by day, in start order: the shape a timetable is read in. */
export function groupByDay(sessions) {
  const byDay = new Map()
  for (const session of sessions ?? []) {
    const list = byDay.get(session.day) ?? []
    list.push(session)
    byDay.set(session.day, list)
  }
  for (const list of byDay.values()) {
    list.sort(
      (a, b) =>
        sessionSpan(a).start - sessionSpan(b).start ||
        `${a.course_code}`.localeCompare(`${b.course_code}`),
    )
  }
  return byDay
}

/**
 * Side-by-side lanes for one day: lectures that run at the same time share the
 * width of the column, in the order they start, the way a calendar draws them.
 *
 * @returns {Map<string, {lane: number, lanes: number}>} by session id
 */
export function laneLayout(sessionsOfOneDay) {
  const placed = new Map()
  const sorted = [...(sessionsOfOneDay ?? [])].sort(
    (a, b) => sessionSpan(a).start - sessionSpan(b).start || sessionMinutes(b) - sessionMinutes(a),
  )

  let cluster = []
  let clusterEnd = -1
  let clusterIndex = 0
  let clusterStart = Infinity

  const closeCluster = () => {
    if (cluster.length) {
      const lanes = cluster.reduce((max, entry) => Math.max(max, entry.lane + 1), 0)
      for (const entry of cluster) {
        placed.set(entry.session.id, {
          lane: entry.lane,
          lanes,
          // Which run of touching lectures this belongs to, so a board that
          // cannot draw them all side by side knows which ones to fold away
          // together.
          cluster: clusterIndex,
          clusterStart,
          clusterEnd,
        })
      }
      clusterIndex += 1
    }
    cluster = []
    clusterEnd = -1
    clusterStart = Infinity
  }

  for (const session of sorted) {
    const { start, end } = sessionSpan(session)
    // A run of lectures that touch each other is laid out together, so their
    // widths line up; a gap starts a fresh run.
    if (cluster.length && start >= clusterEnd) closeCluster()

    const taken = new Set(
      cluster.filter((entry) => sessionsOverlap(entry.session, session)).map((entry) => entry.lane),
    )
    let lane = 0
    while (taken.has(lane)) lane += 1
    cluster.push({ session, lane })
    clusterStart = Math.min(clusterStart, start)
    clusterEnd = Math.max(clusterEnd, end)
  }
  closeCluster()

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
    if (other.id === session.id || !sessionsOverlap(session, other)) continue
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
 * taken there) or "ok". The session's own cell is "self".
 */
export function predictDrops(session, sessions, days, slots, windowsByDay = {}) {
  const hints = new Map()
  if (!session) return hints
  const all = sessions instanceof Map ? [...sessions.values()].flat() : (sessions ?? [])
  const minutes = sessionMinutes(session) || 0
  const lastEnd = slots.length ? toMinutes(slots[slots.length - 1].end) : NaN

  for (const day of days) {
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
      const hitsBreak = slots.some(
        (other) => other.blocked && toMinutes(other.start) < end && start < toMinutes(other.end),
      )
      const dayShut = !dayIsOpen(windowsByDay, day.value, start, end)
      if (runsPastDay || hitsBreak || dayShut) {
        hints.set(key, 'blocked')
        continue
      }
      const moved = { ...session, day: day.value, start: slot.start, end: toTime(end) }
      const taken = all.some(
        (other) =>
          other.id !== session.id &&
          sessionsOverlap(moved, other) &&
          ((session.room_id && other.room_id === session.room_id) ||
            (session.instructor_id && other.instructor_id === session.instructor_id)),
      )
      hints.set(key, taken ? 'clash' : 'ok')
    }
  }
  return hints
}

/* ---- Issues --------------------------------------------------------------------- */

const ISSUE_META = {
  'room-overlap': 'bi bi-door-closed',
  'instructor-overlap': 'bi bi-person-exclamation',
  'student-overlap': 'bi bi-people',
  capacity: 'bi bi-box-arrow-in-down',
  'invalid-slot': 'bi bi-grid-3x3-gap',
  'invalid-day': 'bi bi-calendar-x',
  'invalid-time-range': 'bi bi-clock-history',
  'missing-relations': 'bi bi-link-45deg',
  'room-unavailable': 'bi bi-slash-circle',
  'instructor-unavailable': 'bi bi-person-slash',
  'course-inactive': 'bi bi-journal-x',
  'section-missing': 'bi bi-question-circle',
  'section-instructor-mismatch': 'bi bi-person-x',
  'room-type-mismatch': 'bi bi-pc-display',
  other: 'bi bi-exclamation-circle',
}

/** Groups the store's validation codes into countable, translatable issues. */
export function summarizeIssues(codes) {
  const counts = new Map()
  for (const raw of codes ?? []) {
    const code = `${raw}`.startsWith('capacity-exceeded')
      ? 'capacity'
      : ISSUE_META[raw]
        ? `${raw}`
        : 'other'
    counts.set(code, (counts.get(code) ?? 0) + 1)
  }
  return [...counts.entries()]
    .map(([code, count]) => ({ code, count, icon: ISSUE_META[code] }))
    .sort((a, b) => b.count - a.count)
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
