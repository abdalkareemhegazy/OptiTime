import { isLabRoom, isUsableRoom } from '@/features/rooms/lib/roomDirectory'
import { weeksOverlap } from '@/features/coordinator-schedule/lib/weekPattern'
import { toMinutes, toTime } from '@/lib/clock'

/**
 * Repairing a week of lectures.
 *
 * The repair never deletes a lecture: every fix is a move to another slot,
 * another room, or both, which keeps it undoable on the board. A locked
 * lecture is never moved (Phase 6, step 6): the others move around it.
 */

/** Problems no move can fix, because the lecture itself no longer adds up. */
const DEAD_CODES = {
  MISSING: 'missing-relations',
  COURSE: 'course-inactive',
  SECTION: 'section-missing',
  TEACHER_SECTION: 'section-instructor-mismatch',
  TEACHER_OFF: 'instructor-unavailable',
}

const NO_ROOM = 'no-room'
const NO_SLOT = 'no-free-slot'

const text = (value) => `${value ?? ''}`.trim()

const overlaps = (aFrom, aTo, bFrom, bTo) => aFrom < bTo && bFrom < aTo

/** In service on its own account, and in a building that is open. */
// In service, in an open building, and on the weekly timetable.
const isAvailable = isUsableRoom

/**
 * Why this lecture cannot be placed anywhere, or '' when only its position is
 * wrong. A dead lecture needs a person: a course withdrawn from the semester, a
 * section that no longer exists, a teacher taken off it or switched off.
 */
function deadReason(session, { sectionById, instructorById, activeCourseIds }) {
  const courseId = text(session?.course_id)
  const sectionId = text(session?.section_id)
  const instructorId = text(session?.instructor_id)
  if (!courseId || !sectionId || !instructorId) return DEAD_CODES.MISSING
  if (activeCourseIds && !activeCourseIds.has(courseId)) return DEAD_CODES.COURSE

  const section = sectionById.get(sectionId)
  if (!section) return DEAD_CODES.SECTION
  const teachers = Array.isArray(section.instructor_ids) ? section.instructor_ids : []
  if (!teachers.includes(instructorId)) return DEAD_CODES.TEACHER_SECTION

  const instructor = instructorById.get(instructorId)
  if (!instructor || instructor.is_active === false) return DEAD_CODES.TEACHER_OFF
  return ''
}

/** Rooms a section could use, best fit first: the smallest one that still seats it. */
export function roomsForSection(section, rooms) {
  const wantsLab = section?.section_type === 'lab'
  const seats = Number(section?.capacity) || 0
  return (rooms ?? [])
    .filter((room) => isAvailable(room) && (wantsLab ? isLabRoom(room) : true))
    .map((room) => ({
      room,
      fits: (Number(room.capacity) || 0) >= seats,
      // Labs are scarce, so a classroom lecture takes one only as a last resort.
      scarce: wantsLab ? 0 : isLabRoom(room) ? 1 : 0,
      capacity: Number(room.capacity) || 0,
    }))
    .sort(
      (a, b) =>
        Number(b.fits) - Number(a.fits) ||
        a.scarce - b.scarce ||
        (a.fits ? a.capacity - b.capacity : b.capacity - a.capacity) ||
        text(a.room.id).localeCompare(text(b.room.id)),
    )
    .map((entry) => entry.room)
}

/**
 * What is busy, and when.
 *
 * A lecture is a stretch of time rather than a cell of a grid: one may run
 * from 08:00 to 10:00 and the next begin at 10:00. So a room or a teacher is
 * booked over an interval, and two bookings clash when they overlap at all — not only when they begin together — in a week both are
 * held (an odd-week lab and an even-week lab share an hour: Phase 6, step 6).
 */
function makeBoard() {
  return { rooms: new Map(), teachers: new Map() }
}

function busy(ledger, key, from, to, weeks) {
  const booked = ledger.get(key)
  return (
    Boolean(booked) &&
    booked.some(([start, end, held]) => overlaps(from, to, start, end) && weeksOverlap(weeks, held))
  )
}

function book(ledger, key, from, to, weeks) {
  const booked = ledger.get(key)
  if (booked) booked.push([from, to, weeks])
  else ledger.set(key, [[from, to, weeks]])
}

function teacherFree(board, day, from, to, session) {
  const key = `${day}|${text(session.instructor_id)}`
  return !busy(board.teachers, key, from, to, session.week_pattern)
}

function isFree(board, placement, session) {
  const from = toMinutes(placement.start)
  const to = toMinutes(placement.end)
  if (!Number.isFinite(from) || !Number.isFinite(to) || to <= from) return false
  if (busy(board.rooms, `${placement.day}|${placement.room_id}`, from, to, session.week_pattern)) {
    return false
  }
  return teacherFree(board, placement.day, from, to, session)
}

function take(board, placement, session) {
  const from = toMinutes(placement.start)
  const to = toMinutes(placement.end)
  const weeks = session.week_pattern
  book(board.rooms, `${placement.day}|${placement.room_id}`, from, to, weeks)
  book(board.teachers, `${placement.day}|${text(session.instructor_id)}`, from, to, weeks)
}

/**
 * Plans the moves that would clear every clash the board itself can clear.
 *
 * Lectures already sitting somewhere valid and free keep their place; the ones
 * left over are given the nearest free spot, preferring the same slot in
 * another room, then the same day, then anywhere in the week.
 *
 * @returns {{ moves: Array<{id: string, from: object, to: object}>,
 *            unresolved: Array<{id: string, code: string}> }}
 */
export function planRepair({
  sessions = [],
  days = [],
  slots = [],
  rooms = [],
  sectionById = new Map(),
  instructorById = new Map(),
  activeCourseIds = null,
}) {
  const openSlots = slots.filter((slot) => !slot.blocked)
  const daySet = new Set(days)
  const slotByStart = new Map(openSlots.map((slot) => [slot.start, slot]))
  const roomById = new Map(rooms.map((room) => [room.id, room]))

  // The day's edges and its breaks, as stretches of time.
  const breaks = slots
    .filter((slot) => slot.blocked)
    .map((slot) => [toMinutes(slot.start), toMinutes(slot.end)])
  const dayEnds = slots.map((slot) => toMinutes(slot.end)).filter(Number.isFinite)
  const lastMinute = dayEnds.length ? Math.max(...dayEnds) : NaN

  /** A lecture's own length; the grid's step is only the fallback. */
  const minutesOf = (session) => {
    const span = toMinutes(session?.end) - toMinutes(session?.start)
    if (Number.isFinite(span) && span > 0) return span
    const first = openSlots[0]
    const step = first ? toMinutes(first.end) - toMinutes(first.start) : 60
    return step > 0 ? step : 60
  }

  /** Whether a lecture of this length may run from here. */
  const fits = (from, minutes) => {
    const to = from + minutes
    if (!Number.isFinite(from) || Number.isFinite(lastMinute) === false) return false
    if (to > lastMinute) return false
    return !breaks.some(([start, end]) => overlaps(from, to, start, end))
  }

  const board = makeBoard()
  const moves = []
  const unresolved = []
  const pending = []

  // A lecture that cannot be placed at all is named rather than moved.
  const placeable = []
  for (const session of [...sessions].sort((a, b) => text(a.id).localeCompare(text(b.id)))) {
    const reason = deadReason(session, { sectionById, instructorById, activeCourseIds })
    if (reason) unresolved.push({ id: session.id, code: reason })
    else placeable.push(session)
  }

  // A locked lecture stays where it is, whatever: the others are placed around it.
  for (const session of placeable.filter((item) => item.is_locked)) {
    take(
      board,
      {
        day: text(session.day),
        start: text(session.start),
        end: text(session.end),
        room_id: text(session.room_id),
      },
      session,
    )
  }

  // Whatever is already valid and free stays put, so a repair moves as little
  // as it can: the coordinator's own placements survive.
  for (const session of placeable.filter((item) => !item.is_locked)) {
    const section = sectionById.get(text(session.section_id))
    const room = roomById.get(text(session.room_id))
    const placement = {
      day: text(session.day),
      start: text(session.start),
      end: text(session.end),
      room_id: text(session.room_id),
    }
    const slot = slotByStart.get(placement.start)
    const roomUsable =
      isAvailable(room) && (section?.section_type === 'lab' ? isLabRoom(room) : true)
    // It only has to begin on one of the grid's start times and end before the
    // day does, clear of the breaks; its length is its own.
    const valid =
      daySet.has(placement.day) &&
      Boolean(slot) &&
      roomUsable &&
      fits(toMinutes(placement.start), minutesOf(session))

    if (valid && isFree(board, placement, session)) {
      take(board, placement, session)
      continue
    }
    pending.push(session)
  }

  for (const session of pending) {
    const section = sectionById.get(text(session.section_id))
    const choices = roomsForSection(section, rooms)
    if (!choices.length) {
      unresolved.push({ id: session.id, code: NO_ROOM })
      continue
    }

    const here = { day: text(session.day), start: text(session.start) }
    const minutes = minutesOf(session)
    const cells = []
    for (const day of days) {
      for (const slot of openSlots) {
        const rank = day === here.day && slot.start === here.start ? 0 : day === here.day ? 1 : 2
        cells.push({ day, slot, rank })
      }
    }
    cells.sort((a, b) => a.rank - b.rank)

    let placed = null
    for (const cell of cells) {
      const from = toMinutes(cell.slot.start)
      // The lecture keeps its length, so the whole of it has to fit here.
      if (!fits(from, minutes)) continue
      const to = from + minutes
      if (!teacherFree(board, cell.day, from, to, session)) continue

      for (const room of choices) {
        if (busy(board.rooms, `${cell.day}|${room.id}`, from, to, session.week_pattern)) continue
        placed = { day: cell.day, start: cell.slot.start, end: toTime(to), room_id: room.id }
        break
      }
      if (placed) break
    }

    if (!placed) {
      unresolved.push({ id: session.id, code: NO_SLOT })
      continue
    }

    take(board, placed, session)
    moves.push({
      id: session.id,
      from: {
        day: text(session.day),
        start: text(session.start),
        end: text(session.end),
        room_id: text(session.room_id),
      },
      to: placed,
    })
  }

  return { moves, unresolved }
}
