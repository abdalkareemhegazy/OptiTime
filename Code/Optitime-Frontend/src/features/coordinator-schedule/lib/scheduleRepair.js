/**
 * Repairing a week of lectures, and reading seat shortfalls.
 *
 * Two different things used to be called "conflicts": lectures that clash on
 * the board, and courses whose sections cannot seat every student who could
 * take them. Only the first is about the timetable; the second is a fact about
 * the courses that holds whether or not a single lecture has been placed, so
 * the two are worked out separately here.
 *
 * The repair never deletes a lecture: every fix is a move to another slot,
 * another room, or both, which keeps it undoable on the board.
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

function toMinutes(time) {
  const match = /^(\d{1,2}):(\d{2})/.exec(text(time))
  return match ? Number(match[1]) * 60 + Number(match[2]) : NaN
}

function toTime(minutes) {
  const safe = Math.max(0, Math.round(Number(minutes) || 0))
  return `${String(Math.floor(safe / 60)).padStart(2, '0')}:${String(safe % 60).padStart(2, '0')}`
}

const overlaps = (aFrom, aTo, bFrom, bTo) => aFrom < bTo && bFrom < aTo

function isAvailable(room) {
  return Boolean(room) && (room.status || 'available') === 'available'
}

function isSet(value) {
  return value !== null && value !== undefined && `${value}` !== ''
}

/**
 * Why this lecture cannot be placed anywhere, or '' when only its position is
 * wrong. A dead lecture needs a person: a course withdrawn from the semester, a
 * section that no longer exists, a teacher taken off it or switched off.
 */
export function deadReason(session, { sectionById, instructorById, activeCourseIds }) {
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
    .filter((room) => isAvailable(room) && (wantsLab ? room.type === 'lab' : true))
    .map((room) => ({
      room,
      fits: (Number(room.capacity) || 0) >= seats,
      // Labs are scarce, so a classroom lecture takes one only as a last resort.
      scarce: wantsLab ? 0 : room.type === 'lab' ? 1 : 0,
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
 * from 08:00 to 10:00 and the next begin at 10:00. So a room, a teacher or a
 * student is booked over an interval, and two bookings clash when they
 * overlap at all — not only when they begin together.
 */
function makeBoard() {
  return { rooms: new Map(), teachers: new Map(), students: new Map() }
}

function busy(ledger, key, from, to) {
  const booked = ledger.get(key)
  return Boolean(booked) && booked.some(([start, end]) => overlaps(from, to, start, end))
}

function book(ledger, key, from, to) {
  const booked = ledger.get(key)
  if (booked) booked.push([from, to])
  else ledger.set(key, [[from, to]])
}

/** Whether the teacher, and everyone enrolled, is free for this stretch. */
function peopleFree(board, day, from, to, session, students) {
  if (busy(board.teachers, `${day}|${text(session.instructor_id)}`, from, to)) return false
  return !students.some((studentId) => busy(board.students, `${day}|${studentId}`, from, to))
}

function isFree(board, placement, session, students) {
  const from = toMinutes(placement.start)
  const to = toMinutes(placement.end)
  if (!Number.isFinite(from) || !Number.isFinite(to) || to <= from) return false
  if (busy(board.rooms, `${placement.day}|${placement.room_id}`, from, to)) return false
  return peopleFree(board, placement.day, from, to, session, students)
}

function take(board, placement, session, students) {
  const from = toMinutes(placement.start)
  const to = toMinutes(placement.end)
  book(board.rooms, `${placement.day}|${placement.room_id}`, from, to)
  book(board.teachers, `${placement.day}|${text(session.instructor_id)}`, from, to)
  for (const studentId of students) book(board.students, `${placement.day}|${studentId}`, from, to)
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
  studentsBySection = new Map(),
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

  const studentsOf = (session) => {
    const list = studentsBySection.get(text(session.section_id))
    return Array.isArray(list) ? list : []
  }

  // A lecture that cannot be placed at all is named rather than moved.
  const placeable = []
  for (const session of [...sessions].sort((a, b) => text(a.id).localeCompare(text(b.id)))) {
    const reason = deadReason(session, { sectionById, instructorById, activeCourseIds })
    if (reason) unresolved.push({ id: session.id, code: reason })
    else placeable.push(session)
  }

  // Whatever is already valid and free stays put, so a repair moves as little
  // as it can: the coordinator's own placements survive.
  for (const session of placeable) {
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
      isAvailable(room) && (section?.section_type === 'lab' ? room.type === 'lab' : true)
    // It only has to begin on one of the grid's start times and end before the
    // day does, clear of the breaks; its length is its own.
    const valid =
      daySet.has(placement.day) &&
      Boolean(slot) &&
      roomUsable &&
      fits(toMinutes(placement.start), minutesOf(session))

    if (valid && isFree(board, placement, session, studentsOf(session))) {
      take(board, placement, session, studentsOf(session))
      continue
    }
    pending.push(session)
  }

  for (const session of pending) {
    const section = sectionById.get(text(session.section_id))
    const students = studentsOf(session)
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
      if (!peopleFree(board, cell.day, from, to, session, students)) continue

      for (const room of choices) {
        if (busy(board.rooms, `${cell.day}|${room.id}`, from, to)) continue
        placed = { day: cell.day, start: cell.slot.start, end: toTime(to), room_id: room.id }
        break
      }
      if (placed) break
    }

    if (!placed) {
      unresolved.push({ id: session.id, code: NO_SLOT })
      continue
    }

    take(board, placed, session, students)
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

/**
 * Courses whose sections cannot seat everyone who could take them.
 *
 * This is not a timetable conflict: students beyond the seats are simply never
 * assigned to a lecture. A course open to every year of its department counts
 * the whole department, which is usually why the number looks alarming.
 */
export function summarizeSeatShortfalls(plans, courseById) {
  const rows = []
  for (const plan of plans ?? []) {
    if (!plan || Number(plan.overflow_count) <= 0) continue
    const course = courseById.get(plan.course_id)
    const seats = (plan.sections ?? []).reduce(
      (sum, section) => sum + (Number(section.capacity) || 0),
      0,
    )
    rows.push({
      courseId: plan.course_id,
      code: text(course?.code),
      seats,
      sections: (plan.sections ?? []).length,
      eligible: Number(plan.total_eligible) || 0,
      shortfall: Number(plan.overflow_count) || 0,
      // With no year range, every student of the department counts as eligible.
      openToEveryYear:
        !isSet(course?.min_student_year_level) && !isSet(course?.max_student_year_level),
    })
  }
  return rows.sort((a, b) => b.shortfall - a.shortfall || a.code.localeCompare(b.code))
}
