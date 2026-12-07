/**
 * The equipment inventory, as this page reasons about it.
 *
 * A resource is a piece of equipment with a number of units, and those units
 * are installed in rooms through room_resources. That link already existed in
 * the schema but nothing ever showed it from this side: a projector could be
 * marked "available" while every one of its units was already fitted in a room,
 * and a resource could be deleted out of every room it served without a word.
 *
 * So each row leads with deployment — how many units are out, how many are
 * spare — rather than with the raw quantity.
 */

export const RESOURCE_STATUSES = ['available', 'maintenance', 'unavailable']
export const MAX_QUANTITY = 10000

/** Kinds seen often enough to suggest; the field still accepts anything. */
export const COMMON_TYPES = [
  'projector',
  'computer',
  'whiteboard',
  'screen',
  'speaker',
  'microphone',
  'printer',
  'lab-kit',
  'network',
  'furniture',
]

const TYPE_ICONS = {
  projector: 'bi bi-projector',
  computer: 'bi bi-pc-display',
  whiteboard: 'bi bi-easel2',
  screen: 'bi bi-display',
  speaker: 'bi bi-speaker',
  microphone: 'bi bi-mic',
  printer: 'bi bi-printer',
  'lab-kit': 'bi bi-thermometer-half',
  network: 'bi bi-router',
  furniture: 'bi bi-lamp',
}

const DEFAULT_ICON = 'bi bi-box-seam'

function text(value) {
  return String(value ?? '').trim()
}

export function iconForType(type) {
  return TYPE_ICONS[text(type).toLowerCase()] ?? DEFAULT_ICON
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
 * How much of a resource is actually usable.
 *
 * retired   — no units at all, so it is a catalogue entry and nothing more
 * down      — the whole stock is under maintenance or marked unavailable
 * full      — every unit is installed in a room; nothing is left to fit
 * spare     — some units are installed, some are free
 * idle      — units exist but none are installed anywhere
 */
export function stockStateOf({ quantity, roomsCount, status }) {
  if (quantity <= 0) return 'retired'
  if (status !== 'available') return 'down'
  if (roomsCount >= quantity) return 'full'
  if (roomsCount > 0) return 'spare'
  return 'idle'
}

/** Everything a card, the editor header and the dialogs display. */
export function decorateResource(row, { locale, roomIndex }) {
  const quantity = Number(row.quantity) || 0
  const roomIds = Array.isArray(row.room_ids) ? row.room_ids : []
  const roomsCount = Number(row.rooms_count) || roomIds.length
  const status = RESOURCE_STATUSES.includes(row.status) ? row.status : 'available'

  const rooms = roomIds
    .map((id) => roomIndex.get(id))
    .filter(Boolean)
    .sort((a, b) => a.name.localeCompare(b.name))

  return {
    id: row.id,
    row,
    // '' means the central store: equipment every college may draw on.
    faculty_id: `${row.faculty_id || ''}`,
    name: localizedName(row, locale),
    altName: text(locale === 'ar' ? row.name_en : row.name_ar),
    type: text(row.type),
    typeIcon: iconForType(row.type),
    location: localizedField(row, 'location', locale),
    notes: localizedField(row, 'notes', locale),
    status,
    quantity,
    roomsCount,
    roomIds,
    rooms,
    // Units not fitted anywhere, so still available to deploy.
    spare: Math.max(0, quantity - roomsCount),
    deployedRatio: quantity > 0 ? Math.min(1, roomsCount / quantity) : 0,
    stockState: stockStateOf({ quantity, roomsCount, status }),
    // The stock was cut below what is installed; the rooms now disagree.
    overDeployed: Math.max(0, roomsCount - quantity),
  }
}

const SORTERS = {
  name: (a, b) => a.name.localeCompare(b.name),
  type: (a, b) => a.type.localeCompare(b.type) || a.name.localeCompare(b.name),
  quantity: (a, b) => b.quantity - a.quantity || a.name.localeCompare(b.name),
  spare: (a, b) => b.spare - a.spare || a.name.localeCompare(b.name),
  deployed: (a, b) => b.roomsCount - a.roomsCount || a.name.localeCompare(b.name),
}

/**
 * @param {{ query?: string, status?: string, stock?: string, type?: string, sort?: string }} options
 *   status: all | available | maintenance | unavailable
 *   stock: all | spare | full | idle | problem
 */
export function filterResources(
  views,
  { query = '', status = 'all', stock = 'all', type = '', sort = 'name' } = {},
) {
  const needle = query.trim().toLowerCase()

  const result = views.filter((view) => {
    if (status !== 'all' && view.status !== status) return false
    if (stock === 'spare' && view.spare <= 0) return false
    if (stock === 'full' && view.stockState !== 'full') return false
    if (stock === 'idle' && view.stockState !== 'idle') return false
    if (stock === 'problem' && !view.overDeployed && view.stockState !== 'retired') return false
    if (type && view.type.toLowerCase() !== type.toLowerCase()) return false
    if (!needle) return true
    return [view.name, view.altName, view.type, view.location, view.notes].some((value) =>
      String(value || '')
        .toLowerCase()
        .includes(needle),
    )
  })

  return result.sort(SORTERS[sort] || SORTERS.name)
}

export function inventoryTotals(views) {
  return views.reduce(
    (totals, view) => ({
      all: totals.all + 1,
      units: totals.units + view.quantity,
      deployed: totals.deployed + Math.min(view.roomsCount, view.quantity),
      spare: totals.spare + view.spare,
      idle: totals.idle + (view.stockState === 'idle' ? 1 : 0),
      full: totals.full + (view.stockState === 'full' ? 1 : 0),
      withSpare: totals.withSpare + (view.spare > 0 ? 1 : 0),
      down: totals.down + (view.status === 'available' ? 0 : 1),
      problems: totals.problems + (view.overDeployed > 0 || view.stockState === 'retired' ? 1 : 0),
    }),
    {
      all: 0,
      units: 0,
      deployed: 0,
      spare: 0,
      idle: 0,
      full: 0,
      withSpare: 0,
      down: 0,
      problems: 0,
    },
  )
}

/** Types actually in use, so the filter never offers an empty kind. */
export function typeOptions(views) {
  const counts = new Map()
  for (const view of views) {
    if (!view.type) continue
    const key = view.type.toLowerCase()
    const entry = counts.get(key) ?? { type: view.type, count: 0, icon: view.typeIcon }
    entry.count += 1
    counts.set(key, entry)
  }
  return [...counts.values()].sort((a, b) => b.count - a.count)
}

/** Room id → the name and kind the cards and the editor show. */
export function buildRoomIndex(rooms, locale) {
  const index = new Map()
  for (const room of rooms || []) {
    index.set(room.id, {
      id: room.id,
      name: localizedName(room, locale),
      type: text(room.type),
      capacity: Number(room.capacity) || 0,
      status: text(room.status) || 'available',
      location: localizedField(room, 'location', locale),
    })
  }
  return index
}
