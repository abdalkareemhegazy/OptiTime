/**
 * Smart placement: every place one lecture could move to, ranked.
 *
 * For each room that suits its group (a lab for a lab, seats enough), the
 * board's own drop check says, for every start of every day, whether the
 * lecture fits there; each place that does is weighed:
 *
 *  - a room the size of the group, not one that leaves half its seats empty;
 *  - the room it already has (a move people need not be told twice about);
 *  - a lighter day for its teacher;
 *  - a day its group has no other lecture on, so the week spreads;
 *  - close to where it is now, and not late in the day.
 *
 * A time its own group is already in another lecture is no place at all.
 * Lower is better. Each place keeps its reasons, so the board can say why.
 */

import {
  cellKey,
  predictDrops,
  sessionMinutes,
  sessionSpan,
  sessionsMeet,
} from '@/features/coordinator-schedule/lib/scheduleBoard'
import { roomsForSection } from '@/features/coordinator-schedule/lib/scheduleRepair'
import { toMinutes, toTime } from '@/lib/clock'

/**
 * @param {object} session the lecture to place
 * @param {object} context
 * @param {Array<object>} context.sessions every lecture on the board
 * @param {Array<{value: string}>} context.days
 * @param {Array<{start: string, end: string, blocked?: boolean}>} context.slots
 * @param {Record<string, Array<object>>} context.dayWindows
 * @param {object} context.availability the board's closed and elsewhere windows
 * @param {Array<object>} context.rooms every room
 * @param {object|null} context.section the lecture's group
 * @param {(room: object) => string} context.nameOf
 * @param {number} [limit]
 * @returns {{ places: Array<{ day: string, start: string, end: string, roomId: string, roomName: string, score: number, reasons: string[], rooms: number }>, open: number }}
 */
export function rankPlaces(session, context, limit = 6) {
  const { sessions, days, slots, dayWindows, availability, rooms, section, nameOf } = context
  if (!session || session.is_locked || !slots?.length) return { places: [], open: 0 }

  const minutes = sessionMinutes(session)
  const seats = Number(section?.capacity) || 0
  const suitable = roomsForSection(section ?? { section_type: 'room' }, rooms ?? []).filter(
    (room) => !seats || (Number(room.capacity) || 0) >= seats,
  )
  if (!suitable.length) return { places: [], open: 0 }
  // The smallest rooms that fit come first and are the best; past a couple of
  // dozen the rest only cost time. Its own room is always weighed.
  const pool = suitable.slice(0, 24)
  const own = suitable.find((room) => room.id === session.room_id)
  if (own && !pool.includes(own)) pool.push(own)

  // The week read once: its group's other lectures (it cannot sit two at
  // once, whatever the room or the teacher), how full each of the teacher's
  // days is, which days the group meets on, and the only lectures a move can
  // clash with — its teacher's, and those in the rooms weighed.
  const weighed = new Set(pool.map((room) => room.id))
  const groupMates = []
  const inTheWay = []
  const teacherDay = new Map()
  const groupDay = new Map()
  for (const other of sessions ?? []) {
    if (other.id === session.id) continue
    const sameTeacher = session.instructor_id && other.instructor_id === session.instructor_id
    if (sameTeacher) teacherDay.set(other.day, (teacherDay.get(other.day) ?? 0) + 1)
    if (session.section_id && other.section_id === session.section_id) {
      groupMates.push(other)
      groupDay.set(other.day, (groupDay.get(other.day) ?? 0) + 1)
    }
    if (sameTeacher || weighed.has(other.room_id)) inTheWay.push(other)
  }
  const here = sessionSpan(session)

  const byTime = new Map()
  for (const room of pool) {
    const probe = { ...session, room_id: room.id, day: '__' }
    const verdicts = predictDrops(probe, inTheWay, days, slots, dayWindows, availability)
    const capacity = Number(room.capacity) || 0
    const waste = seats && capacity ? Math.max(0, (capacity - seats) / capacity) : 0.5
    for (const day of days) {
      for (const slot of slots) {
        if (verdicts.get(cellKey(day.value, slot.start)) !== 'ok') continue
        const start = toMinutes(slot.start)
        if (room.id === session.room_id && day.value === session.day && start === here.start)
          continue
        const moved = {
          ...session,
          day: day.value,
          start: slot.start,
          end: toTime(start + minutes),
        }
        if (groupMates.some((other) => sessionsMeet(moved, other))) continue

        const reasons = []
        let score = waste * 4
        if (waste <= 0.25) reasons.push('snug')
        if (room.id === session.room_id) {
          score -= 2
          reasons.push('same_room')
        }
        const teacherLoad = teacherDay.get(day.value) ?? 0
        score += teacherLoad * 1.5
        if (!teacherLoad) reasons.push('free_day')
        const groupLoad = groupDay.get(day.value) ?? 0
        score += groupLoad * 3
        if (!groupLoad) reasons.push('spread')
        if (day.value === session.day) {
          const shift = Math.abs(start - here.start) / 60
          score += shift * 0.3 - 0.5
          if (shift <= 1) reasons.push('near')
        } else {
          score += 1
        }
        if (start >= 15 * 60) score += 1

        const key = cellKey(day.value, slot.start)
        const best = byTime.get(key)
        const place = {
          day: day.value,
          start: slot.start,
          end: toTime(start + minutes),
          roomId: room.id,
          roomName: nameOf ? nameOf(room) : room.name || '',
          score: Math.round(score * 100) / 100,
          reasons,
          rooms: (best?.rooms ?? 0) + 1,
        }
        if (!best || place.score < best.score) byTime.set(key, place)
        else best.rooms += 1
      }
    }
  }

  // The best room for each time, the best times first — never two that
  // overlap on one day, and two a day until the other days have no more to
  // give, so the list offers real alternatives.
  const ranked = [...byTime.values()].sort((a, b) => a.score - b.score)
  const places = []
  const perDay = new Map()
  const overlapsChosen = (place) =>
    places.some(
      (other) =>
        other.day === place.day &&
        toMinutes(other.start) < toMinutes(place.end) &&
        toMinutes(place.start) < toMinutes(other.end),
    )
  for (const cap of [2, Infinity]) {
    for (const place of ranked) {
      if (places.length >= limit) break
      if (places.includes(place) || overlapsChosen(place)) continue
      if ((perDay.get(place.day) ?? 0) >= cap) continue
      places.push(place)
      perDay.set(place.day, (perDay.get(place.day) ?? 0) + 1)
    }
  }
  places.sort((a, b) => a.score - b.score)
  // Open counts the times it could go, whatever the room.
  return { places, open: byTime.size }
}
