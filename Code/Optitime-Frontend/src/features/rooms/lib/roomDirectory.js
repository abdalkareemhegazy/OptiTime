/**
 * What a room is, as every screen that shows one reasons about it: ten kinds
 * in four families (the family is what the timetable reasons with), the
 * statuses, an icon for each kind, the limits of seats, floors and seat
 * maps, and the code the server would give one. The rules for a code, a
 * floor and the exam seats mirror the server's
 * (`App\Support\Resources\RoomCodes`), so a file can suggest what the
 * server would choose.
 */
import { westernDigits } from '@/lib/digits'
import { text } from '@/lib/names'

/** Each kind, with its family: the family is what the timetable reasons with. */
const ROOM_FAMILIES = {
  classroom: 'class',
  lecture_hall: 'hall',
  auditorium: 'hall',
  computer_lab: 'lab',
  science_lab: 'lab',
  engineering_lab: 'lab',
  workshop: 'lab',
  exam_hall: 'other',
  study_room: 'other',
  meeting_room: 'other',
}
export const ROOM_TYPES = Object.keys(ROOM_FAMILIES)
export const FAMILY_ORDER = ['class', 'hall', 'lab', 'other']
export const ROOM_STATUSES = ['available', 'maintenance', 'unavailable']
export const MAX_CAPACITY = 5000
export const MIN_FLOOR = -5
export const MAX_FLOOR = 150
export const MAX_SEAT_LINES = 100
const CODE_MAX = 20
/** Capitals and digits, dashes inside; no dash first or last. */
export const CODE_PATTERN = /^[A-Z0-9](?:[A-Z0-9-]{0,18}[A-Z0-9])?$/

const TYPE_ICONS = {
  classroom: 'bi bi-easel2',
  lecture_hall: 'bi bi-building',
  auditorium: 'bi bi-megaphone',
  computer_lab: 'bi bi-pc-display-horizontal',
  science_lab: 'bi bi-droplet-half',
  engineering_lab: 'bi bi-gear-wide-connected',
  workshop: 'bi bi-tools',
  exam_hall: 'bi bi-pencil-square',
  study_room: 'bi bi-book',
  meeting_room: 'bi bi-people',
}

/** The kinds people book for an event, a meeting or quiet study. */
const BOOKABLE_BY_DEFAULT = ['auditorium', 'study_room', 'meeting_room']

const LETTERS = { class: 'C', hall: 'H', lab: 'L', other: 'X' }

export function familyOf(type) {
  return ROOM_FAMILIES[text(type)] ?? 'class'
}

export function typesOf(family) {
  return ROOM_TYPES.filter((type) => ROOM_FAMILIES[type] === family)
}

/** A lab of any kind: where a practical section may go. */
export function isLabRoom(room) {
  if (!room) return false
  if (typeof room.is_lab === 'boolean') return room.is_lab
  return familyOf(room.type) === 'lab'
}

/** In service, in an open building, and on the weekly timetable. */
export function isUsableRoom(room) {
  return (
    Boolean(room) &&
    (room.status || 'available') === 'available' &&
    room.in_service !== false &&
    room.is_schedulable !== false
  )
}

export function iconForType(type) {
  return TYPE_ICONS[text(type)] ?? 'bi bi-door-closed'
}

/** Whether a new room of this kind joins the timetable and can be booked. */
export function roomDefaults(type) {
  return {
    is_schedulable: familyOf(type) !== 'other',
    is_bookable: BOOKABLE_BY_DEFAULT.includes(type),
  }
}

/** Seats at an exam: a whole exam hall, anywhere else every other seat. */
export function defaultExamCapacity(type, capacity) {
  const seats = Math.max(0, Number.parseInt(capacity, 10) || 0)
  return type === 'exam_hall' ? seats : Math.floor(seats / 2)
}

/** A code as it is kept: capitals, Western digits, one dash where spaces, dots or slashes were. */
export function normalizeCode(code) {
  return westernDigits(code)
    .trim()
    .toUpperCase()
    .replace(/[\s._/\\]+/g, '-')
    .replace(/-+/g, '-')
    .replace(/^-|-$/g, '')
}

/** The room number a name carries: "Room 101", "قاعة ٢٠٤" → "101", "204". Three or four digits. */
function numberIn(...names) {
  for (const name of names) {
    const found = westernDigits(name).match(/(?<!\d)(\d{3,4})(?!\d)/)
    if (found) return found[1]
  }
  return null
}

/** The floor a room number gives: 204 is on floor 2, 1105 on floor 11. */
export function floorFromName(...names) {
  const number = numberIn(...names)
  return number === null ? null : Math.floor(Number(number) / 100)
}

/**
 * The code the server would give: the building's code and the room's number
 * ("ENG-101"), else a letter for its kind and the next free count ("ENG-L2"),
 * "RM-" when in no building.
 *
 * @param {Set<string>} taken the codes already in use, in capitals
 */
export function suggestCode({ buildingCode, nameEn, nameAr, type }, taken) {
  const prefix = normalizeCode(buildingCode).slice(0, 10) || 'RM'
  const number = numberIn(nameEn, nameAr)
  if (number !== null) {
    const code = `${prefix}-${number}`.slice(0, CODE_MAX)
    if (!taken.has(code)) return code
    for (let n = 2; ; n += 1) {
      const suffix = `-${n}`
      const candidate = code.slice(0, CODE_MAX - suffix.length) + suffix
      if (!taken.has(candidate)) return candidate
    }
  }
  const letter = LETTERS[familyOf(type)]
  for (let n = 1; ; n += 1) {
    const candidate = `${prefix}-${letter}${n}`
    if (!taken.has(candidate)) return candidate
  }
}
