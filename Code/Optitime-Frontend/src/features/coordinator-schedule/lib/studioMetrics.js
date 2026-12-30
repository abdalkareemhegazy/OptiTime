/**
 * The figures the timetable studio reads a week by: how much of it is placed,
 * how clean it is, how well its rooms fit, how compact its teachers' days
 * are, how evenly it spreads over the week — joined into one quality score —
 * and the grids and lists the analytics draw. Pure functions over the
 * board's sessions, free of Vue.
 */

import { sessionMinutes, sessionSpan } from '@/features/coordinator-schedule/lib/scheduleBoard'
import { normalizeWeeks } from '@/features/coordinator-schedule/lib/weekPattern'
import { toMinutes } from '@/lib/clock'

/** Minutes a lecture counts in an average week: one held every other week counts half. */
export function weeklyMinutes(session) {
  const minutes = sessionMinutes(session)
  return normalizeWeeks(session?.week_pattern) === 'every' ? minutes : minutes / 2
}

/**
 * The minutes each study day is open: the grid's steps that are not breaks,
 * inside the day's own open stretches when it has any.
 *
 * @param {Array<{start: string, end: string, blocked?: boolean}>} slots
 * @param {Record<string, Array<{start: number, end: number}>>} dayWindows
 * @param {Array<{value: string}>} days
 * @returns {Map<string, number>}
 */
export function openMinutesByDay(slots, dayWindows, days) {
  const out = new Map()
  for (const day of days ?? []) {
    const windows = dayWindows?.[day.value] ?? []
    let total = 0
    for (const slot of slots ?? []) {
      if (slot.blocked) continue
      const from = toMinutes(slot.start)
      const to = toMinutes(slot.end)
      if (!Number.isFinite(from) || !Number.isFinite(to) || to <= from) continue
      if (!windows.length) {
        total += to - from
        continue
      }
      for (const window of windows) {
        total += Math.max(0, Math.min(to, window.end) - Math.max(from, window.start))
      }
    }
    out.set(day.value, total)
  }
  return out
}

/**
 * Lecture-hours running in each hour of each day: how many lectures are on
 * at once, on average over the hour. The heat the analytics draw.
 *
 * @returns {{ hours: number[], cells: Array<{ day: string, hour: number, value: number }>, max: number }}
 */
export function heatGrid(sessions, days, axis) {
  const first = Math.floor(axis.start / 60)
  const last = Math.ceil(axis.end / 60)
  const hours = []
  for (let hour = first; hour < last; hour += 1) hours.push(hour)
  const cells = []
  let max = 0
  for (const day of days ?? []) {
    const today = (sessions ?? []).filter((session) => session.day === day.value)
    for (const hour of hours) {
      const from = hour * 60
      const to = from + 60
      let minutes = 0
      for (const session of today) {
        const span = sessionSpan(session)
        const share = normalizeWeeks(session.week_pattern) === 'every' ? 1 : 0.5
        minutes += Math.max(0, Math.min(to, span.end) - Math.max(from, span.start)) * share
      }
      const value = Math.round((minutes / 60) * 10) / 10
      max = Math.max(max, value)
      cells.push({ day: day.value, hour, value })
    }
  }
  return { hours, cells, max }
}

/**
 * Each teacher's week: hours, lectures, the days taught, and the contract's
 * ceiling where one is known.
 *
 * @param {Map<string, {max_work_hours_per_week?: number}>} instructorById
 */
export function teacherLoads(sessions, instructorById = new Map()) {
  const byTeacher = new Map()
  for (const session of sessions ?? []) {
    const id = `${session.instructor_id || ''}`
    if (!id) continue
    const entry = byTeacher.get(id) ?? {
      id,
      name: session.instructor_name || '—',
      minutes: 0,
      lectures: 0,
      days: new Set(),
    }
    entry.minutes += weeklyMinutes(session)
    entry.lectures += 1
    entry.days.add(session.day)
    byTeacher.set(id, entry)
  }
  return [...byTeacher.values()]
    .map((entry) => {
      const max = Number(instructorById.get(entry.id)?.max_work_hours_per_week) || null
      return {
        ...entry,
        hours: Math.round((entry.minutes / 60) * 10) / 10,
        days: entry.days.size,
        max,
        over: Boolean(max) && entry.minutes > max * 60,
      }
    })
    .sort((a, b) => b.minutes - a.minutes || a.name.localeCompare(b.name))
}

/**
 * How much of its open week each room is used, the rooms of the week first.
 *
 * @param {Array<object>} rooms every room that could take a lecture
 * @param {number} openWeekMinutes the week's open minutes
 * @param {(room: object) => string} nameOf
 */
export function roomUsage(sessions, rooms, openWeekMinutes, nameOf = (room) => room?.name || '') {
  const used = new Map()
  for (const session of sessions ?? []) {
    const id = `${session.room_id || ''}`
    if (!id) continue
    used.set(id, (used.get(id) ?? 0) + weeklyMinutes(session))
  }
  const rows = (rooms ?? []).map((room) => {
    const minutes = used.get(`${room.id}`) ?? 0
    return {
      id: `${room.id}`,
      name: nameOf(room) || room.code || '—',
      capacity: Number(room.capacity) || 0,
      minutes,
      share: openWeekMinutes > 0 ? Math.min(1, minutes / openWeekMinutes) : 0,
    }
  })
  return rows.sort((a, b) => b.share - a.share || a.name.localeCompare(b.name))
}

/** Lectures and hours on each day of the week. */
export function dayLoads(sessions, days) {
  return (days ?? []).map((day) => {
    const today = (sessions ?? []).filter((session) => session.day === day.value)
    const minutes = today.reduce((sum, session) => sum + weeklyMinutes(session), 0)
    return {
      day: day.value,
      label: day.label,
      lectures: today.length,
      hours: Math.round((minutes / 60) * 10) / 10,
    }
  })
}

/**
 * The idle stretches in teachers' days: between the first lecture and the
 * last, the minutes they are not teaching.
 *
 * @returns {{ gap: number, span: number }} minutes, summed over every teacher's day
 */
function teacherGaps(sessions) {
  const byDay = new Map()
  for (const session of sessions ?? []) {
    const id = `${session.instructor_id || ''}`
    if (!id) continue
    const key = `${id}|${session.day}`
    byDay.set(key, [...(byDay.get(key) ?? []), sessionSpan(session)])
  }
  let gap = 0
  let span = 0
  for (const spans of byDay.values()) {
    const sorted = spans.filter((s) => Number.isFinite(s.start)).sort((a, b) => a.start - b.start)
    if (sorted.length < 2) continue
    const first = sorted[0].start
    const last = Math.max(...sorted.map((s) => s.end))
    let covered = 0
    let reach = first
    for (const s of sorted) {
      const from = Math.max(reach, s.start)
      if (s.end > from) covered += s.end - from
      reach = Math.max(reach, s.end)
    }
    span += last - first
    gap += Math.max(0, last - first - covered)
  }
  return { gap, span }
}

const clamp = (value) => Math.max(0, Math.min(1, value))

/**
 * One number for how good the week is, and what it is made of — each factor
 * between 0 and 1, so the reader sees which one holds the score down.
 *
 *  - placed: the share of the lectures the term asks for that are on the week;
 *  - clean: the share of lectures in no clash;
 *  - fit: how well rooms fit their groups (seats taken of seats offered; a
 *    group bigger than its room counts nothing);
 *  - compact: how little of teachers' days is idle between lectures;
 *  - spread: how evenly the lectures spread over the days.
 *
 * @param {object} input
 * @param {Array<object>} input.sessions
 * @param {number} input.missing lectures the term asks for that are not placed
 * @param {Set<string>} input.conflictIds
 * @param {(session: object) => {room?: object, section?: object}} input.resolve
 * @param {Array<{value: string}>} input.days
 */
export function qualityScore({ sessions, missing = 0, conflictIds = new Set(), resolve, days }) {
  const list = sessions ?? []
  const placed = list.length
  if (!placed) {
    return { score: 0, factors: [], placed, required: missing }
  }

  const required = placed + Math.max(0, missing)
  const conflicted = list.filter((session) => conflictIds.has(session.id)).length

  let fitSum = 0
  let fitCount = 0
  for (const session of list) {
    const { room, section } = resolve ? resolve(session) : {}
    const seats = Number(section?.capacity) || 0
    const capacity = Number(room?.capacity) || 0
    if (!seats || !capacity) continue
    fitCount += 1
    fitSum += seats > capacity ? 0 : seats / capacity
  }

  const { gap, span } = teacherGaps(list)
  const perDay = (days ?? []).map(
    (day) => list.filter((session) => session.day === day.value).length,
  )
  const mean = perDay.length ? perDay.reduce((a, b) => a + b, 0) / perDay.length : 0
  const deviation = perDay.length
    ? Math.sqrt(perDay.reduce((sum, n) => sum + (n - mean) ** 2, 0) / perDay.length)
    : 0

  const factors = [
    { key: 'placed', weight: 0.35, value: clamp(placed / required) },
    { key: 'clean', weight: 0.3, value: clamp(1 - conflicted / placed) },
    { key: 'fit', weight: 0.1, value: fitCount ? clamp(fitSum / fitCount) : 1 },
    { key: 'compact', weight: 0.15, value: span > 0 ? clamp(1 - gap / span) : 1 },
    { key: 'spread', weight: 0.1, value: mean > 0 ? clamp(1 - deviation / mean) : 1 },
  ]
  const score = Math.round(
    factors.reduce((sum, factor) => sum + factor.weight * factor.value, 0) * 100,
  )
  return { score, factors, placed, required, conflicted }
}

/** A score's word: how a reader should take it. */
export function scoreTone(score) {
  if (score >= 85) return 'good'
  if (score >= 65) return 'warning'
  return 'critical'
}
