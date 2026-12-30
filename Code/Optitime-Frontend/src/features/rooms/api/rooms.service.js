import { read } from '@/api/fresh'

/**
 * One admin room row, in the shape the screens use.
 *
 * The booking figures are what make a room readable: how many sessions sit in
 * it, against how many slots the teaching week actually has.
 */
function mapApiRoom(row) {
  if (!row || typeof row !== 'object') return row
  const capacity = Number.parseInt(String(row.capacity), 10)
  // What the room offers, each with how many (Phase 5, step 2).
  const features = (Array.isArray(row.features) ? row.features : [])
    .filter((feature) => feature && typeof feature.id === 'string')
    .map((feature) => ({
      id: feature.id,
      key: `${feature.key ?? ''}`,
      name_ar: `${feature.name_ar ?? ''}`,
      name_en: `${feature.name_en ?? ''}`,
      icon: feature.icon || '',
      quantity: Math.max(1, Number.parseInt(String(feature.quantity), 10) || 1),
    }))

  const whole = (value) => {
    const parsed = Number.parseInt(String(value ?? ''), 10)
    return Number.isInteger(parsed) ? parsed : null
  }

  return {
    ...row,
    capacity: Number.isFinite(capacity) ? capacity : 0,
    exam_capacity: whole(row.exam_capacity) ?? 0,
    floor: whole(row.floor),
    seat_rows: whole(row.seat_rows),
    seat_columns: whole(row.seat_columns),
    is_accessible: row.is_accessible !== false,
    is_schedulable: row.is_schedulable !== false,
    is_bookable: row.is_bookable === true,
    features,
    equipment_count: Number(row.equipment_count) || 0,
    sessions_count: Number(row.sessions_count) || 0,
    booked_minutes: Number(row.booked_minutes) || 0,
    open_minutes_per_week: Number(row.open_minutes_per_week) || 0,
    study_days: Number(row.study_days) || 0,
    sections_too_large: Number(row.sections_too_large) || 0,
    sections_total: Number(row.sections_total) || 0,
    largest_section: Number(row.largest_section) || 0,
  }
}

export const roomsService = {
  /** The list names what many rooms share once, beside them: their buildings, departments and features. */
  async getRooms(get = read) {
    const { rooms, buildings, departments, features, week } = await get('/admin/rooms')
    const data = rooms.map((room) => ({
      ...room,
      ...week,
      building: buildings[room.building_id] ?? null,
      department: departments[room.department_id] ?? null,
      features: room.features.map((held) => ({ ...features[held.id], ...held })),
    }))
    const list = Array.isArray(data) ? data : []
    return list.map(mapApiRoom)
  },
}
