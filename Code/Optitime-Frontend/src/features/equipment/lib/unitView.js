/**
 * The equipment as the page reads it: a unit is of a kind, was bought in a
 * lot and stands in a room or in a store, each of those read once and shared
 * by all the units it is said of. What somebody should see to about a unit is
 * said with it.
 */
import { iconForCategory, STATE_OF } from '@/features/equipment/lib/equipment'
import { addDays, toYmd } from '@/lib/clock'
import { factLine, inOrder } from '@/lib/formats'
import { folded, localName, text } from '@/lib/names'

/** A unit in no room, as the id of where it is; a room in no building, as its building's. */
export const STORE = 'store'
export const NO_BUILDING = 'none'
/** What every college draws on, as a faculty's id would be. */
export const SHARED = 'shared'

/** What somebody should see to about a unit in service, the gravest first. */
export const LACKS = ['overdue', 'unreported', 'unconfirmed', 'warranty', 'life']

/** A warranty ending within so many days is worth a look. */
const WARRANTY_SOON = 90
const YEAR = 365.25 * 86400000

/** What tells a unit from another of its kind. */
export const deviceOf = (unit) => factLine([unit?.lot.device, inOrder(unit?.serial)])

const byId = (rows) => new Map(rows.map((row) => [row.id, row]))

/** The names a kind is known by, what kind of thing it is, and whose. */
function kindOf(row, { faculties, categoryName, locale }) {
  const name = localName(row, locale)
  const altName = localName(row, locale === 'ar' ? 'en' : 'ar')
  const faculty = faculties.get(row.faculty_id) ?? null
  return {
    id: row.id,
    row,
    name,
    altName: altName === name ? '' : altName,
    category: row.category,
    icon: iconForCategory(row.category),
    faculty,
    owner: faculty?.id ?? SHARED,
    words: folded(
      [row.name_ar, row.name_en, categoryName(row.category), localName(faculty, locale)].join(' '),
    ),
  }
}

/** Where a date stands against a warranty: none was said, it ended, it ends soon, or it holds. */
function warrantyOf(until, today) {
  if (!until) return 'none'
  if (until < today) return 'expired'
  return until <= addDays(today, WARRANTY_SOON) ? 'soon' : 'valid'
}

/** What was bought together: the device, its purchase, how long it is covered and expected to last, and what it is worth now. */
function lotOf(row, today) {
  const { purchased_on: bought, life_years: life, price } = row
  const ends = bought && life ? `${Number(bought.slice(0, 4)) + life}${bought.slice(4)}` : ''
  const age = bought ? Math.max(0, (Date.parse(today) - Date.parse(bought)) / YEAR) : 0
  return {
    row,
    device: [row.manufacturer, row.model].map(text).filter(Boolean).join(' '),
    bought: bought ?? '',
    until: row.warranty_until ?? '',
    warranty: warrantyOf(row.warranty_until, today),
    lifeEnds: ends,
    pastLife: Boolean(ends && ends <= today),
    price,
    currency: price === null ? '' : row.currency,
    /** An equal share of its price for each year it is expected to last. */
    worth: price !== null && bought && life ? price * Math.max(0, 1 - age / life) : price,
    words: folded([row.manufacturer, row.model, row.supplier, row.invoice_number].join(' ')),
  }
}

function roomOf(row, { buildings, campuses, locale }) {
  const building = buildings.get(row.building_id) ?? null
  return {
    id: row.id,
    row,
    code: text(row.code),
    name: localName(row, locale),
    floor: row.floor,
    capacity: row.capacity,
    building,
    campus: campuses.get(building?.campus_id) ?? null,
    branch: building?.id ?? NO_BUILDING,
    words: folded(
      [row.code, row.name_ar, row.name_en, building?.code, localName(building, locale)].join(' '),
    ),
  }
}

function unitOf(row, { kinds, lots, rooms, locale }) {
  const kind = kinds[row.kind]
  const lot = lots[row.lot]
  const room = rooms.get(row.room_id) ?? null
  const state = STATE_OF[row.status] ?? 'works'
  const loan = row.loan && { ...row.loan, name: localName(row.loan, locale) }
  const reports = row.maintenance
  const inService = state !== 'retired'
  return {
    id: row.id,
    what: 'unit',
    row,
    kind,
    lot,
    room,
    tag: row.asset_tag,
    name: kind.name,
    icon: kind.icon,
    status: row.status,
    state,
    inService,
    /** Where it is: a building, rooms in none, or a store, which is its owner's. */
    branch: room ? room.branch : STORE,
    portable: row.is_portable,
    serial: text(row.serial_number),
    notes: text(row.notes),
    loan,
    reports,
    /** A report keeps it out of use until it is closed. */
    held: reports.find((report) => report.in_effect) ?? null,
    countedOn: row.counted_on ?? '',
    retiredOn: row.retired_on ?? '',
    retiredReason: row.retired_reason ?? '',
    addedOn: row.created_at ?? '',
    /** How many documents it has. */
    files: row.files,
    lacks: inService
      ? [
          loan?.overdue && 'overdue',
          row.status === 'out_of_service' && !reports.length && 'unreported',
          loan?.unconfirmed && 'unconfirmed',
          lot.warranty === 'soon' && 'warranty',
          lot.pastLife && 'life',
        ].filter(Boolean)
      : [],
    words: [
      folded(`${row.asset_tag} ${row.serial_number ?? ''} ${loan?.name ?? ''}`),
      kind.words,
      lot.words,
      room?.words,
    ].join(' '),
  }
}

/**
 * @param {Record<string, any[]>} read what `GET /equipment/register` answers
 * @param {{ locale: string, categoryName: (category: string) => string, today?: string }} how
 * @returns {{ units: any[], kinds: any[], rooms: any[] }}
 */
export function equipmentOf(read, { locale, categoryName, today = toYmd() }) {
  const buildings = byId(read.buildings)
  const campuses = byId(read.campuses)
  const kinds = read.kinds.map((row) =>
    kindOf(row, { faculties: byId(read.faculties), categoryName, locale }),
  )
  const lots = read.lots.map((row) => lotOf(row, today))
  const rooms = read.rooms.map((row) => roomOf(row, { buildings, campuses, locale }))
  const where = { kinds, lots, rooms: byId(rooms), locale }
  return { kinds, rooms, units: read.units.map((row) => unitOf(row, where)) }
}
