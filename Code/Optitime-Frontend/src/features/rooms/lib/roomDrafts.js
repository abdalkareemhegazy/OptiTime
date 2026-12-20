/**
 * A room as its file edits it: what a new one starts as, what follows what
 * as it is described (its code, its floor, its exam seats, whether its kind
 * joins the week), what is wrong with it, and what is sent. The server checks
 * all of it again.
 */
import {
  CODE_PATTERN,
  defaultExamCapacity,
  floorFromName,
  MAX_CAPACITY,
  MAX_FLOOR,
  MAX_SEAT_LINES,
  MIN_FLOOR,
  normalizeCode,
  roomDefaults,
  suggestCode,
} from '@/features/rooms/lib/roomDirectory'
import { text } from '@/lib/names'

export const ROOM_NAME_MAX = 190
export const ROOM_CODE_MAX = 20
export const SPOT_MAX = 190
/** How many of one feature a room may hold, as the server has it. */
const MOST_OF_ONE = 5000
const SEATS = 30

const blank = (value) => (value === null || value === undefined ? '' : value)

/** A new room, or one as it is saved; `like` fills a new one from another, its names and code left to be written. */
export function roomDraft(row = {}) {
  return {
    code: row.code ?? '',
    name_ar: row.name_ar ?? '',
    name_en: row.name_en ?? '',
    type: row.type ?? 'classroom',
    faculty_id: row.faculty_id ?? '',
    department_id: row.department_id ?? '',
    capacity: row.capacity ?? SEATS,
    exam_capacity: blank(row.exam_capacity ?? defaultExamCapacity(row.type, row.capacity ?? SEATS)),
    seat_rows: blank(row.seat_rows),
    seat_columns: blank(row.seat_columns),
    building_id: row.building_id ?? '',
    floor: blank(row.floor),
    location_ar: row.location_ar ?? '',
    location_en: row.location_en ?? '',
    notes_ar: row.notes_ar ?? '',
    notes_en: row.notes_en ?? '',
    status: row.status ?? 'available',
    is_schedulable: row.is_schedulable ?? roomDefaults(row.type ?? 'classroom').is_schedulable,
    is_bookable: row.is_bookable ?? roomDefaults(row.type ?? 'classroom').is_bookable,
    is_accessible: row.is_accessible ?? true,
    features: (row.features ?? []).map(({ id, feature_id: held, quantity }) => ({
      feature_id: held ?? id,
      quantity: quantity ?? 1,
    })),
  }
}

/** The number a name ends in, one up: "Room 101" gives "Room 102". */
const nextName = (name) =>
  text(name).replace(/(\d+)(?!.*\d)/, (digits) =>
    String(Number(digits) + 1).padStart(digits.length, '0'),
  )

/** A new room like another: the same kind, place, seats and features, the next number in its names. */
export function roomLike(row) {
  return {
    ...roomDraft(row),
    code: '',
    name_ar: nextName(row.name_ar),
    name_en: nextName(row.name_en),
    status: 'available',
    notes_ar: '',
    notes_en: '',
  }
}

/**
 * What follows what, until the person sets it: the code the server would
 * make, the floor the room's number gives, the exam seats, and whether its
 * kind joins the week and is booked.
 *
 * @param {{ code: boolean, floor: boolean, exam: boolean, flags: boolean }} own what was set by hand
 */
export function follow(draft, own, { buildingCode, taken }) {
  if (!own.code) {
    draft.code = suggestCode(
      { buildingCode, nameEn: draft.name_en, nameAr: draft.name_ar, type: draft.type },
      taken,
    )
  }
  if (!own.floor) draft.floor = blank(floorFromName(draft.name_en, draft.name_ar))
  if (!own.exam) draft.exam_capacity = defaultExamCapacity(draft.type, draft.capacity)
  if (!own.flags) Object.assign(draft, roomDefaults(draft.type))
}

/** Whether a room's exam seats are what its kind and seats give: nobody wrote others. */
export const examFollows = (draft) =>
  draft.exam_capacity === defaultExamCapacity(draft.type, draft.capacity)

const whole = (value, least, most) =>
  value === '' || (Number.isInteger(value) && value >= least && value <= most)

/** What is wrong with a room, by field, as `[i18n key, values]`. */
export function roomProblems(draft, { taken }) {
  const code = normalizeCode(draft.code)
  const seats = draft.capacity
  const lines = [draft.seat_rows, draft.seat_columns]
  const map = lines.every(Number.isInteger) ? draft.seat_rows * draft.seat_columns : 0
  return {
    code:
      (code && !CODE_PATTERN.test(code) && ['codeFormat']) || (taken.has(code) && ['codeTaken']),
    capacity: (!Number.isInteger(seats) || seats < 1 || seats > MAX_CAPACITY) && [
      'seatsRange',
      { max: MAX_CAPACITY },
    ],
    exam_capacity:
      (!whole(draft.exam_capacity, 0, MAX_CAPACITY) && ['examRange']) ||
      (Number.isInteger(seats) && draft.exam_capacity > seats && ['examOver']),
    floor: !whole(draft.floor, MIN_FLOOR, MAX_FLOOR) && [
      'floorRange',
      { least: MIN_FLOOR, most: MAX_FLOOR },
    ],
    seat_rows:
      (!lines.every((line) => whole(line, 1, MAX_SEAT_LINES)) && [
        'linesRange',
        { max: MAX_SEAT_LINES },
      ]) ||
      (lines.filter((line) => line === '').length === 1 && ['linesBoth']) ||
      (map && map < draft.exam_capacity && ['mapSmall', { count: map }]),
    features: draft.features.some(
      ({ quantity }) => !Number.isInteger(quantity) || quantity < 1 || quantity > MOST_OF_ONE,
    ) && ['quantityRange', { max: MOST_OF_ONE }],
  }
}

/** What is sent: words trimmed, a choice or a number left empty sent as none. */
export function roomBody(draft) {
  const none = (value) => (value === '' ? null : value)
  return {
    ...draft,
    code: normalizeCode(draft.code) || null,
    ...Object.fromEntries(
      ['name_ar', 'name_en', 'location_ar', 'location_en', 'notes_ar', 'notes_en'].map((field) => [
        field,
        text(draft[field]),
      ]),
    ),
    ...Object.fromEntries(
      [
        'faculty_id',
        'department_id',
        'building_id',
        'floor',
        'exam_capacity',
        'seat_rows',
        'seat_columns',
      ].map((field) => [field, none(draft[field])]),
    ),
  }
}
