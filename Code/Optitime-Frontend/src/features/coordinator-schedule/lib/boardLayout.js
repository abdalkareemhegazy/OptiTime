/**
 * The geometry of the timetable board: where on the day's ruler a lecture
 * sits, how lectures running together share a day's width, what the breaks
 * and closed hours cover, and how a week is read room by room or teacher by
 * teacher. Pure functions, free of Vue, so they are easy to reason about.
 */

import { compareCodes } from '@/lib/formats'
import { isLabRoom } from '@/features/rooms/lib/roomDirectory'
import {
  laneLayout,
  sessionSpan,
  sessionsMeet,
} from '@/features/coordinator-schedule/lib/scheduleBoard'
import { toMinutes, toTime } from '@/lib/clock'

/* ---- The day's ruler ----------------------------------------------------------- */

/**
 * The minutes the board's ruler runs over: from the day's first step to its
 * last, widened to any lecture that starts earlier or ends later, and
 * rounded out to whole hours so the hour lines fall on the ruler's ends.
 *
 * @param {Array<{start: string, end: string}>} slots the grid's steps
 * @param {Array<{start: string, end: string}>} sessions
 * @returns {{ start: number, end: number }}
 */
export function axisOf(slots, sessions = []) {
  let start = Infinity
  let end = -Infinity
  for (const slot of slots ?? []) {
    const from = toMinutes(slot.start)
    const to = toMinutes(slot.end)
    if (Number.isFinite(from)) start = Math.min(start, from)
    if (Number.isFinite(to)) end = Math.max(end, to)
  }
  for (const session of sessions ?? []) {
    const span = sessionSpan(session)
    if (Number.isFinite(span.start)) start = Math.min(start, span.start)
    if (Number.isFinite(span.end)) end = Math.max(end, span.end)
  }
  if (!Number.isFinite(start) || !Number.isFinite(end) || end <= start) {
    return { start: 8 * 60, end: 16 * 60 }
  }
  return { start: Math.floor(start / 60) * 60, end: Math.ceil(end / 60) * 60 }
}

/** The whole hours on the ruler, each with its label. */
export function hoursOf(axis) {
  const out = []
  for (let minute = axis.start; minute <= axis.end; minute += 60) {
    out.push({ minute, label: toTime(minute) })
  }
  return out
}

/**
 * The stretches the grid's steps mark as breaks, joined: a break of an hour
 * on a half-hour grid is one band, not two.
 *
 * @returns {Array<{ start: number, end: number }>}
 */
export function breaksOf(slots) {
  const bands = []
  for (const slot of slots ?? []) {
    if (!slot.blocked) continue
    const from = toMinutes(slot.start)
    const to = toMinutes(slot.end)
    const last = bands[bands.length - 1]
    if (last && from <= last.end) last.end = Math.max(last.end, to)
    else bands.push({ start: from, end: to })
  }
  return bands
}

/**
 * The parts of the ruler a shaped day is closed in: before its first open
 * stretch, between two, after its last. A day nobody shaped is open all day.
 *
 * @param {Record<string, Array<{start: number, end: number}>>} windowsByDay
 */
export function closedOf(windowsByDay, day, axis) {
  const windows = [...(windowsByDay?.[day] ?? [])].sort((a, b) => a.start - b.start)
  if (!windows.length) return []
  const out = []
  let cursor = axis.start
  for (const window of windows) {
    if (window.start > cursor) out.push({ start: cursor, end: Math.min(window.start, axis.end) })
    cursor = Math.max(cursor, window.end)
  }
  if (cursor < axis.end) out.push({ start: cursor, end: axis.end })
  return out.filter((band) => band.end > band.start)
}

/**
 * A pointer's place on the ruler as a start a lecture may have: on the grid's
 * step, inside the ruler, and leaving room for the lecture's own length.
 */
export function snapStart(minute, axis, step, minutes = 0) {
  const grain = Math.max(5, Number(step) || 30)
  const latest = Math.max(axis.start, axis.end - Math.max(grain, minutes))
  const snapped = axis.start + Math.round((minute - axis.start) / grain) * grain
  return Math.min(latest, Math.max(axis.start, snapped))
}

/* ---- Lectures sharing a day's width ----------------------------------------------- */

/**
 * Where each lecture of one day sits across the day's width.
 *
 * Lectures running at the same time share the width, each in its lane. A
 * run of them wider than `maxLanes` keeps its first lanes and gathers the
 * rest into one stack, in the last lane, over the whole run: the stack
 * names how many it holds and opens on them.
 *
 * @param {Array<object>} sessions one day's lectures
 * @param {number} maxLanes how many lanes the day's width can show
 * @returns {{ placed: Map<string, {lane: number, lanes: number}>, stacks: Array<{ key: string, start: number, end: number, lane: number, lanes: number, ids: string[] }> }}
 */
export function layoutDay(sessions, maxLanes) {
  const lanesOf = laneLayout(sessions)
  const cap = Math.max(1, Math.floor(maxLanes) || 1)
  const placed = new Map()
  const stacks = new Map()
  for (const session of sessions ?? []) {
    const entry = lanesOf.get(session.id)
    if (!entry) continue
    if (entry.lanes <= cap) {
      placed.set(session.id, { lane: entry.lane, lanes: entry.lanes })
      continue
    }
    if (entry.lane < cap - 1) {
      placed.set(session.id, { lane: entry.lane, lanes: cap })
      continue
    }
    const key = `cluster-${entry.cluster}`
    const stack = stacks.get(key) ?? {
      key,
      start: entry.clusterStart,
      end: entry.clusterEnd,
      lane: cap - 1,
      lanes: cap,
      ids: [],
    }
    stack.ids.push(session.id)
    stacks.set(key, stack)
  }
  return { placed, stacks: [...stacks.values()] }
}

/**
 * How many lectures run at each step of one day, for the heat behind it.
 *
 * @returns {Array<{ start: number, end: number, count: number }>}
 */
export function heatOf(sessions, axis, step) {
  const grain = Math.max(5, Number(step) || 30)
  const out = []
  for (let minute = axis.start; minute < axis.end; minute += grain) {
    let count = 0
    for (const session of sessions ?? []) {
      const span = sessionSpan(session)
      if (span.start < minute + grain && minute < span.end) count += 1
    }
    if (count) out.push({ start: minute, end: minute + grain, count })
  }
  return out
}

/* ---- The week, room by room or teacher by teacher --------------------------------- */

/** Whether two of a day's lectures are in each other's way: at once, in a week both are held. */
function anyMeet(sessions) {
  for (let i = 0; i < sessions.length; i += 1) {
    for (let j = i + 1; j < sessions.length; j += 1) {
      if (sessionsMeet(sessions[i], sessions[j])) return true
    }
  }
  return false
}

/**
 * The rows of the week read by room or by teacher: every room (or teacher)
 * of the week in a stable order, each with its lectures on the days shown,
 * laid out day by day. A row takes a second line only where two of its
 * lectures overlap, and is marked as a clash only when two of them really
 * meet — an odd week's lecture beside an even week's shares the time, not
 * the room.
 *
 * @param {Array<object>} weekSessions the week shown, every day
 * @param {string[]} days the days read (one, or the whole week)
 * @param {'room'|'teacher'} by
 * @param {object} [options]
 * @param {Map<string, object>} [options.roomById] for a room's name, seats and kind
 * @param {(entity: object) => string} [options.nameOf] the reading language's name
 * @param {Array<object>} [options.idleRooms] rooms to show although nothing is in them
 */
export function timelineRows(weekSessions, days, by, options = {}) {
  const { roomById = new Map(), nameOf = () => '', idleRooms = [] } = options
  const shown = new Set(days ?? [])
  const rows = new Map()
  const keyOf = (session) =>
    by === 'room' ? `${session.room_id || ''}` : `${session.instructor_id || ''}`
  const rowFor = (key, session, room) => ({
    id: key,
    label:
      by === 'room' ? nameOf(room) || session?.room_name || '—' : session?.instructor_name || '—',
    code: `${room?.code || ''}`,
    capacity: room ? Number(room.capacity) || 0 : 0,
    building: `${room?.building_id || ''}`,
    lab: Boolean(room) && isLabRoom(room),
    idle: !session,
    sessions: [],
    byDay: new Map(),
    placed: new Map(),
    lanes: 1,
    clash: false,
    minutes: 0,
  })
  for (const session of weekSessions ?? []) {
    const key = keyOf(session)
    if (!key || rows.has(key)) continue
    rows.set(key, rowFor(key, session, by === 'room' ? roomById.get(key) : null))
  }
  if (by === 'room') {
    for (const room of idleRooms ?? []) {
      const key = `${room?.id || ''}`
      if (key && !rows.has(key)) rows.set(key, rowFor(key, null, room))
    }
  }
  for (const session of weekSessions ?? []) {
    if (!shown.has(session.day)) continue
    const row = rows.get(keyOf(session))
    if (!row) continue
    row.sessions.push(session)
    row.byDay.set(session.day, [...(row.byDay.get(session.day) ?? []), session])
  }
  for (const row of rows.values()) {
    for (const list of row.byDay.values()) {
      for (const [id, entry] of laneLayout(list)) {
        row.placed.set(id, entry)
        row.lanes = Math.max(row.lanes, entry.lanes)
      }
      if (!row.clash && anyMeet(list)) row.clash = true
    }
    row.minutes = row.sessions.reduce((sum, session) => {
      const span = sessionSpan(session)
      return sum + Math.max(0, span.end - span.start)
    }, 0)
  }
  // A stable order, the same on every day: by building, then by code or name.
  return [...rows.values()].sort(
    (a, b) =>
      `${a.building}`.localeCompare(`${b.building}`) ||
      compareCodes(`${a.code || a.label}`, `${b.code || b.label}`),
  )
}
