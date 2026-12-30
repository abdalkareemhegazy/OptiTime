/**
 * Every problem in a week, one by one, grouped by kind: two lectures in one
 * room, a teacher or a group in two places, a lecture in a time its teacher
 * closed or that another faculty's timetable holds, a room too small or not
 * a lab, and whatever else the server's check found. Each names the lectures
 * involved and the one to move — the later of a pair, never a locked one —
 * so the conflict center can say what is wrong and offer to mend it.
 */

import {
  sessionSpan,
  sessionsMeet,
  windowsHold,
} from '@/features/coordinator-schedule/lib/scheduleBoard'

/** The kinds, in the order the center lists them. */
const CONFLICT_KINDS = [
  'room',
  'teacher',
  'section',
  'closed',
  'elsewhere',
  'seats',
  'lab',
  'rules',
]

/** Pairs of lectures sharing a key (a room, a teacher, a group) that meet. */
function pairsBy(sessions, keyOf) {
  const groups = new Map()
  for (const session of sessions) {
    const key = keyOf(session)
    if (!key) continue
    groups.set(`${key}|${session.day}`, [...(groups.get(`${key}|${session.day}`) ?? []), session])
  }
  const pairs = []
  for (const list of groups.values()) {
    if (list.length < 2) continue
    const sorted = [...list].sort((a, b) => sessionSpan(a).start - sessionSpan(b).start)
    for (let i = 0; i < sorted.length; i += 1) {
      for (let j = i + 1; j < sorted.length; j += 1) {
        if (sessionSpan(sorted[j]).start >= sessionSpan(sorted[i]).end) break
        if (sessionsMeet(sorted[i], sorted[j])) pairs.push([sorted[i], sorted[j]])
      }
    }
  }
  return pairs
}

/** The lecture of a pair to move: not a locked one, else the later one. */
function toMove(a, b) {
  if (a.is_locked && !b.is_locked) return b
  if (b.is_locked && !a.is_locked) return a
  return sessionSpan(b).start >= sessionSpan(a).start ? b : a
}

function item(kind, sessions, primary, extra = {}) {
  const ids = sessions.map((session) => session.id)
  return {
    key: `${kind}:${[...ids].sort().join('+')}`,
    kind,
    ids,
    primary: primary?.id ?? ids[0],
    day: (primary ?? sessions[0])?.day ?? '',
    start: (primary ?? sessions[0])?.start ?? '',
    sessions,
    ...extra,
  }
}

/**
 * @param {Array<object>} sessions the week on the board
 * @param {object} context
 * @param {(session: object) => object|null} context.roomOf
 * @param {(session: object) => object|null} context.sectionOf
 * @param {Set<string>} context.labIds lectures of lab groups
 * @param {(room: object) => boolean} context.isLab
 * @param {{ closed: Map, teachersElsewhere: Map, roomsElsewhere: Map }} context.availability
 * @param {Record<string, string[]>} context.serverRules what the server found, by lecture
 * @returns {Array<{ kind: string, items: Array<object> }>}
 */
export function conflictGroups(sessions, context) {
  const list = (sessions ?? []).filter((session) => session?.id)
  const { roomOf, sectionOf, labIds, isLab, availability, serverRules } = context
  const groups = new Map(CONFLICT_KINDS.map((kind) => [kind, []]))
  const seen = new Set()

  for (const [a, b] of pairsBy(list, (s) => s.room_id)) {
    groups.get('room').push(item('room', [a, b], toMove(a, b), { room: a.room_name }))
  }
  for (const [a, b] of pairsBy(list, (s) => s.instructor_id)) {
    groups
      .get('teacher')
      .push(item('teacher', [a, b], toMove(a, b), { teacher: a.instructor_name }))
  }
  for (const [a, b] of pairsBy(list, (s) => s.section_id)) {
    groups.get('section').push(item('section', [a, b], toMove(a, b), { section: a.section_name }))
  }

  for (const session of list) {
    const span = sessionSpan(session)
    const weeks = session.week_pattern || 'every'
    if (!Number.isFinite(span.start)) continue
    if (
      windowsHold(
        availability?.closed?.get(`${session.instructor_id}`),
        session.day,
        span.start,
        span.end,
        weeks,
      )
    ) {
      groups
        .get('closed')
        .push(item('closed', [session], session, { teacher: session.instructor_name }))
    }
    const teacherAway = windowsHold(
      availability?.teachersElsewhere?.get(`${session.instructor_id}`),
      session.day,
      span.start,
      span.end,
      weeks,
    )
    const roomAway = windowsHold(
      availability?.roomsElsewhere?.get(`${session.room_id}`),
      session.day,
      span.start,
      span.end,
      weeks,
    )
    if (teacherAway || roomAway) {
      groups.get('elsewhere').push(
        item('elsewhere', [session], session, {
          what: teacherAway ? 'teacher' : 'room',
          teacher: session.instructor_name,
          room: session.room_name,
        }),
      )
    }

    const room = roomOf?.(session)
    const section = sectionOf?.(session)
    const seats = Number(section?.capacity) || 0
    const capacity = Number(room?.capacity) || 0
    if (room && seats && capacity && seats > capacity) {
      groups
        .get('seats')
        .push(item('seats', [session], session, { seats, capacity, room: session.room_name }))
    }
    if (room && labIds?.has(session.id) && isLab && !isLab(room)) {
      groups.get('lab').push(item('lab', [session], session, { room: session.room_name }))
    }
  }

  for (const items of groups.values()) {
    for (const entry of items) for (const id of entry.ids) seen.add(id)
  }

  // What the server found that the board does not see for itself: a section's
  // whole team, a teacher's daily limit, a room's turnaround, the scoped rules.
  const byId = new Map(list.map((session) => [session.id, session]))
  for (const [id, codes] of Object.entries(serverRules ?? {})) {
    const session = byId.get(id)
    if (!session || !Array.isArray(codes) || !codes.length) continue
    if (seen.has(id) && codes.every((code) => KNOWN_TO_BOARD.has(code))) continue
    groups.get('rules').push(item('rules', [session], session, { codes }))
  }

  return CONFLICT_KINDS.map((kind) => ({ kind, items: groups.get(kind) })).filter(
    (group) => group.items.length,
  )
}

/** Server rules the board's own groups already say. */
const KNOWN_TO_BOARD = new Set([
  'no_room_overlap',
  'no_instructor_overlap',
  'no_section_overlap',
  'instructor_availability',
  'room_capacity',
  'lab_for_lab',
  'room_taken_elsewhere',
])

/** How many problems, all kinds together. */
export function conflictCount(groups) {
  return (groups ?? []).reduce((sum, group) => sum + group.items.length, 0)
}
