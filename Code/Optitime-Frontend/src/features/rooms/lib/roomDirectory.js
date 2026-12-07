/**
 * The teaching spaces, as this page reasons about them.
 *
 * A room is not just a name and a number of seats. The generator refuses to use
 * one whose status is not available, refuses to put a lab course anywhere but a
 * lab, and refuses to seat a section larger than the room holds. So a room that
 * looks perfectly good in a list can be one the timetable can never use, and
 * nothing here showed that before: each row now leads with how much of the week
 * the room actually carries and what, if anything, rules it out.
 */

export const ROOM_TYPES = ['class', 'lab', 'hall']
export const ROOM_STATUSES = ['available', 'maintenance', 'unavailable']
export const MAX_CAPACITY = 5000

/** Past this share of the week a room has almost nothing left to give. */
const BUSY_RATIO = 0.85

const TYPE_ICONS = {
  class: 'bi bi-easel2',
  lab: 'bi bi-pc-display-horizontal',
  hall: 'bi bi-building',
}

function text(value) {
  return String(value ?? '').trim()
}

export function iconForType(type) {
  return TYPE_ICONS[text(type)] ?? 'bi bi-door-closed'
}

export function localizedName(entity, locale) {
  if (!entity) return ''
  const own = text(locale === 'ar' ? entity.name_ar : entity.name_en)
  return own || text(locale === 'ar' ? entity.name_en : entity.name_ar)
}

function localizedField(entity, base, locale) {
  if (!entity) return ''
  const own = text(locale === 'ar' ? entity[`${base}_ar`] : entity[`${base}_en`])
  return own || text(locale === 'ar' ? entity[`${base}_en`] : entity[`${base}_ar`])
}

/**
 * Why a room is or is not carrying lectures.
 *
 * offline  — the status is not available, so the generator skips it entirely
 * tooSmall — every section in the system is larger than this room holds
 * busy     — nearly every slot of the week is already taken
 * open     — in use, with room left
 * empty    — usable, but nothing is placed in it
 */
export function usageStateOf({ status, sessions, ratio, sectionsTooLarge, sectionsTotal }) {
  if (status !== 'available') return 'offline'
  if (sectionsTotal > 0 && sectionsTooLarge >= sectionsTotal) return 'tooSmall'
  if (ratio >= BUSY_RATIO) return 'busy'
  if (sessions > 0) return 'open'
  return 'empty'
}

/** Everything a card, the editor header and the dialogs display. */
export function decorateRoom(row, { locale, resourceIndex }) {
  const capacity = Number(row.capacity) || 0
  const sessions = Number(row.sessions_count) || 0
  const bookedMinutes = Number(row.booked_minutes) || 0
  // What the room offers is open teaching time, not a count of places: a
  // lecture is as long as its course needs, so hours are the only measure the
  // two sides of this ratio can share.
  const openMinutes = Number(row.open_minutes_per_week) || 0
  const status = ROOM_STATUSES.includes(row.status) ? row.status : 'available'
  const type = ROOM_TYPES.includes(row.type) ? row.type : 'class'

  const hours = (minutes) => Math.round((minutes / 60) * 10) / 10
  const bookedHours = hours(bookedMinutes)
  const openHoursPerWeek = hours(openMinutes)
  const ratio = openMinutes > 0 ? Math.min(1, bookedMinutes / openMinutes) : 0

  const resourceIds = Array.isArray(row.resource_ids) ? row.resource_ids : []
  const resources = resourceIds
    .map((id) => resourceIndex.get(id))
    .filter(Boolean)
    .sort((a, b) => a.name.localeCompare(b.name))

  const sectionsTooLarge = Number(row.sections_too_large) || 0
  const sectionsTotal = Number(row.sections_total) || 0

  return {
    id: row.id,
    row,
    // Null means the room is shared: it belongs to no college and every
    // college may use it.
    faculty_id: `${row.faculty_id || ''}`,
    name: localizedName(row, locale),
    altName: text(locale === 'ar' ? row.name_en : row.name_ar),
    type,
    typeIcon: iconForType(type),
    isLab: type === 'lab',
    capacity,
    location: localizedField(row, 'location', locale),
    notes: localizedField(row, 'notes', locale),
    status,

    sessions,
    bookedHours,
    openHoursPerWeek,
    freeHours: Math.max(0, hours(openMinutes - bookedMinutes)),
    ratio,
    percent: Math.round(ratio * 100),
    usageState: usageStateOf({ status, sessions, ratio, sectionsTooLarge, sectionsTotal }),

    resourceIds,
    resources,
    // Sections the generator can never put here, because they do not fit.
    sectionsTooLarge,
    sectionsTotal,
    largestSection: Number(row.largest_section) || 0,
    // In service but carrying nothing, which usually means it is too small or
    // the wrong kind for everything that needs a room.
    idle: status === 'available' && sessions === 0,
  }
}

const SORTERS = {
  name: (a, b) => a.name.localeCompare(b.name),
  capacity: (a, b) => b.capacity - a.capacity || a.name.localeCompare(b.name),
  smallest: (a, b) => a.capacity - b.capacity || a.name.localeCompare(b.name),
  busiest: (a, b) => b.ratio - a.ratio || a.name.localeCompare(b.name),
  freest: (a, b) => b.freeHours - a.freeHours || a.name.localeCompare(b.name),
  type: (a, b) => a.type.localeCompare(b.type) || a.name.localeCompare(b.name),
}

/**
 * @param {{ query?: string, status?: string, type?: string, usage?: string, sort?: string }} options
 *   usage: all | busy | free | empty | blocked
 */
export function filterRooms(
  views,
  { query = '', status = 'all', type = '', usage = 'all', sort = 'name' } = {},
) {
  const needle = query.trim().toLowerCase()

  const result = views.filter((view) => {
    if (status !== 'all' && view.status !== status) return false
    if (type && view.type !== type) return false
    if (usage === 'busy' && view.usageState !== 'busy') return false
    if (usage === 'free' && (view.freeHours <= 0 || view.status !== 'available')) return false
    if (usage === 'empty' && !view.idle) return false
    if (usage === 'blocked' && view.usageState !== 'offline' && view.usageState !== 'tooSmall') {
      return false
    }
    if (!needle) return true
    return [view.name, view.altName, view.location, view.notes].some((value) =>
      String(value || '')
        .toLowerCase()
        .includes(needle),
    )
  })

  return result.sort(SORTERS[sort] || SORTERS.name)
}

export function directoryTotals(views) {
  const totals = views.reduce(
    (acc, view) => ({
      all: acc.all + 1,
      // In service with some of the week still open.
      free: acc.free + (view.status === 'available' && view.freeHours > 0 ? 1 : 0),
      seats: acc.seats + (view.status === 'available' ? view.capacity : 0),
      labs: acc.labs + (view.isLab ? 1 : 0),
      offline: acc.offline + (view.status === 'available' ? 0 : 1),
      idle: acc.idle + (view.idle ? 1 : 0),
      busy: acc.busy + (view.usageState === 'busy' ? 1 : 0),
      tooSmall: acc.tooSmall + (view.usageState === 'tooSmall' ? 1 : 0),
      // Counted only where the week is counted too, or an out-of-service room's
      // stranded lectures would inflate the share; capped at a full week.
      bookedHours:
        acc.bookedHours +
        (view.status === 'available' ? Math.min(view.bookedHours, view.openHoursPerWeek) : 0),
      weekHours: acc.weekHours + (view.status === 'available' ? view.openHoursPerWeek : 0),
      largestRoom: Math.max(acc.largestRoom, view.status === 'available' ? view.capacity : 0),
      largestSection: Math.max(acc.largestSection, view.largestSection),
    }),
    {
      all: 0,
      free: 0,
      seats: 0,
      labs: 0,
      offline: 0,
      idle: 0,
      busy: 0,
      tooSmall: 0,
      bookedHours: 0,
      weekHours: 0,
      largestRoom: 0,
      largestSection: 0,
    },
  )

  return {
    ...totals,
    bookedHours: Math.round(totals.bookedHours * 10) / 10,
    weekHours: Math.round(totals.weekHours * 10) / 10,
    // Share of the week's teaching hours that are already spoken for.
    utilisation:
      totals.weekHours > 0 ? Math.round((totals.bookedHours / totals.weekHours) * 100) : 0,
    // The biggest class has nowhere to go: no room in service can hold it.
    biggestClassHomeless: totals.largestSection > 0 && totals.largestSection > totals.largestRoom,
  }
}

/** Room kinds actually present, so the filter never offers an empty one. */
export function typeOptions(views) {
  const counts = new Map()
  for (const view of views) {
    const entry = counts.get(view.type) ?? { type: view.type, count: 0, icon: view.typeIcon }
    entry.count += 1
    counts.set(view.type, entry)
  }
  return ROOM_TYPES.filter((type) => counts.has(type)).map((type) => counts.get(type))
}

/** Resource id → the name and stock the cards and editor show. */
export function buildResourceIndex(resources, locale) {
  const index = new Map()
  for (const resource of resources || []) {
    index.set(resource.id, {
      id: resource.id,
      name: localizedName(resource, locale),
      type: text(resource.type),
      status: text(resource.status) || 'available',
      quantity: Number(resource.quantity) || 0,
      spare: Number(resource.spare_quantity) || 0,
    })
  }
  return index
}
