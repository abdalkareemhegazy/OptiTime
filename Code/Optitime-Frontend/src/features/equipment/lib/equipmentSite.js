/**
 * Where the equipment stands: the buildings on their campuses with the rooms
 * in them, and what each room and each store holds of some units. The
 * drawing and the stock-take stand on the same ground.
 */
import { kindsOf } from '@/features/equipment/lib/equipmentRegister'
import { NO_BUILDING, SHARED } from '@/features/equipment/lib/unitView'
import { localName, text } from '@/lib/names'
import { HOUSE_TINT, apart, byCode } from '@/lib/plan/building'

/* ---- A place, by its key -------------------------------------------------------------------- */

export const roomKey = (id) => `room:${id}`
const storeKey = (owner) => `store:${owner}`
/** Where a unit is: in a room, or in its owner's store. */
export const placeKey = ({ room, kind }) => (room ? roomKey(room.id) : storeKey(kind.owner))

/* ---- The ground ------------------------------------------------------------------------------ */

/**
 * Each campus with its buildings, each building with its rooms by code; and
 * the rooms that are in none.
 */
export function siteOf({ rooms, buildings, campuses, faculties, locale }) {
  const colours = new Map(faculties.map((faculty) => [faculty.id, faculty.color]))
  const inside = apart([...rooms].sort(byCode), (room) => room.branch)
  const fronts = apart(buildings, (row) => row.campus_id)
  const placeOf = (row) => ({ id: row.id, code: text(row.code), name: localName(row, locale) })
  const houseOf = (row) => ({
    /** In the colour of the one faculty it houses. */
    place: {
      ...placeOf(row),
      tint: colours.get(row.faculty_id) || HOUSE_TINT,
      isOpen: row.is_active,
    },
    storeys: row.floors_count,
    rooms: inside.get(row.id) ?? [],
  })
  return {
    plots: campuses
      .filter((campus) => fronts.has(campus.id))
      .map((campus) => ({
        campus: placeOf(campus),
        houses: fronts.get(campus.id).map(houseOf),
      })),
    loose: inside.get(NO_BUILDING) ?? [],
  }
}

/** The stores there are, one for each owner of something: what all draw on first. */
export function storesOf({ kinds, faculties }) {
  const owners = new Set(kinds.map((kind) => kind.owner))
  return [{ id: SHARED }, ...faculties]
    .filter(({ id }) => owners.has(id))
    .map((one) => ({
      key: storeKey(one.id),
      owner: one.id,
      faculty: one.id === SHARED ? null : one,
    }))
}

/* ---- What is in it -------------------------------------------------------------------------- */

const NEEDS_SOMEBODY = ['down', 'missing']
const NOTHING = { units: [], count: 0, kinds: [], lacking: false }

/**
 * What each place holds of the units: how many, the kinds they are of with
 * the most of one first, and whether one of them does not work or is missing.
 *
 * @returns {(key: string) => { units: any[], count: number, kinds: any[], lacking: boolean }}
 */
export function heldBy(units) {
  const held = new Map()
  for (const [key, some] of apart(units, placeKey)) {
    held.set(key, {
      units: some,
      count: some.length,
      kinds: kindsOf(some).sort((a, b) => b.count - a.count || a.name.localeCompare(b.name)),
      lacking: some.some((unit) => NEEDS_SOMEBODY.includes(unit.state)),
    })
  }
  return (key) => held.get(key) ?? NOTHING
}
