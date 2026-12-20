/**
 * A room as the rooms side reads it: what it is, where it stands, whose it
 * is, how much of the teaching week it carries, and whether the timetable can
 * use it: ready, short of something, kept off the week on purpose, or out of
 * service, and why.
 */
import {
  familyOf,
  iconForType,
  ROOM_STATUSES,
  ROOM_TYPES,
} from '@/features/rooms/lib/roomDirectory'
import { hoursOf } from '@/lib/clock'
import { folded, localName, localText, text } from '@/lib/names'

export const ROOM_STATES = ['ready', 'lacking', 'aside', 'closed']

/** The colour each state is said in. */
export const ROOM_LOOKS = {
  ready: 'is-success',
  lacking: 'is-danger',
  aside: 'is-plain',
  closed: 'is-warning',
}

/** What a room still in service may lack, the gravest first. */
export const ROOM_LACKS = ['tooSmall', 'noBuilding']

/** How much of its week a room on the timetable carries. */
export const USES = ['full', 'some', 'none']

/** Past this share of the week a room has almost nothing left to give. */
const FULL = 0.85

/** Where the rooms in no building are, as a building's id would be. */
export const NO_BUILDING = 'none'

const whole = (value) => {
  const number = Number.parseInt(value, 10)
  return Number.isInteger(number) ? number : null
}

/**
 * @param {any} row a room of `GET /admin/rooms/register`
 * @param {{
 *   locale: string,
 *   week: any,
 *   buildings: Map<string, any>,
 *   faculties: Map<string, any>,
 *   departments: Map<string, any>,
 *   features: Map<string, any>,
 *   typeName: (type: string) => string,
 * }} where what the register holds besides the rooms, by id
 */
export function roomViewOf(row, where) {
  const { locale, week, buildings, faculties, departments, features } = where
  const type = ROOM_TYPES.includes(row.type) ? row.type : 'classroom'
  const status = ROOM_STATUSES.includes(row.status) ? row.status : 'available'
  const building = buildings.get(row.building_id) ?? null
  const department = departments.get(row.department_id) ?? null
  const faculty = faculties.get(row.faculty_id ?? department?.faculty_id) ?? null
  const schedulable = row.is_schedulable !== false
  // A room in a closed building, or on a closed campus, is out whatever it says itself.
  const closedBy =
    status !== 'available' ? status : row.in_service === false ? 'buildingClosed' : ''

  const open = Number(week.open_minutes_per_week) || 0
  const booked = Number(row.booked_minutes) || 0
  const ratio = open ? Math.min(1, booked / open) : 0
  const sessions = Number(row.sessions_count) || 0
  const sections = Number(week.sections_total) || 0
  const lacks = closedBy
    ? []
    : [
        schedulable && sections > 0 && Number(row.sections_too_large) >= sections && 'tooSmall',
        !building && 'noBuilding',
      ].filter(Boolean)

  const held = (row.features ?? []).map(({ id, quantity }) => {
    const feature = features.get(id) ?? {}
    return { id, name: localName(feature, locale), icon: feature.icon || 'bi bi-stars', quantity }
  })
  const name = localName(row, locale)
  const altName = localName(row, locale === 'ar' ? 'en' : 'ar')

  return {
    id: row.id,
    kind: 'room',
    side: 'rooms',
    row,
    code: text(row.code),
    name,
    altName: altName === name ? '' : altName,
    words: folded(
      [
        row.code,
        row.name_ar,
        row.name_en,
        where.typeName(type),
        building?.code,
        localName(building, locale),
        localText(row, 'location', locale),
        localName(department, locale),
        localName(faculty, locale),
        ...held.map((feature) => feature.name),
      ].join(' '),
    ),
    type,
    family: familyOf(type),
    icon: iconForType(type),
    building,
    branch: building?.id ?? NO_BUILDING,
    floor: whole(row.floor),
    spot: localText(row, 'location', locale),
    notes: localText(row, 'notes', locale),
    faculty,
    department,
    capacity: Number(row.capacity) || 0,
    examCapacity: Number(row.exam_capacity) || 0,
    seatRows: whole(row.seat_rows),
    seatColumns: whole(row.seat_columns),
    features: held,
    featureIds: held.map((feature) => feature.id),
    equipment: Number(row.equipment_count) || 0,
    maintenance: row.maintenance ?? [],
    status,
    isOpen: status === 'available',
    closedBy,
    schedulable,
    bookable: row.is_bookable === true,
    accessible: row.is_accessible !== false,
    sessions,
    bookedHours: hoursOf(booked),
    openHours: hoursOf(open),
    freeHours: hoursOf(Math.max(0, open - booked)),
    percent: Math.round(ratio * 100),
    use: closedBy || !schedulable ? '' : ratio >= FULL ? 'full' : sessions ? 'some' : 'none',
    lacks,
    state: closedBy ? 'closed' : lacks.length ? 'lacking' : schedulable ? 'ready' : 'aside',
  }
}

/** On the timetable and in service: a room the generator may put a lecture in. */
export const onTheWeek = (view) => !view.closedBy && view.schedulable

/**
 * The largest section, when no room the timetable may use is large enough
 * for it: it cannot be placed anywhere until one is. `aside` is the smallest
 * that would hold it among those kept off the week.
 */
export function homelessOf(views, week) {
  const section = Number(week.largest_section) || 0
  const room = Math.max(0, ...views.filter(onTheWeek).map((view) => view.capacity))
  if (section <= room) return null
  const [aside = null] = views
    .filter((view) => !view.closedBy && !view.schedulable && view.capacity >= section)
    .sort((a, b) => a.capacity - b.capacity)
  return { section, room, aside }
}
