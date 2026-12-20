/**
 * Buildings as the drawings stand them: each floor over the one below, and a
 * room as wide on its floor as it seats, so a building looks the same
 * whatever a page draws in it.
 */
import { compareCodes } from '@/lib/formats'

/** What a building of several faculties, or of none, is drawn in. */
export const HOUSE_TINT = 'var(--ot-brand-700)'

/** Seats from which a room takes two places on its floor, and three: a hall reads as a hall. */
const WIDER = [100, 250]
export const spanOf = (seats) => 1 + WIDER.filter((from) => seats >= from).length

/** The fewest rooms abreast a building is drawn for, so an empty one still reads as one. */
const NARROWEST = 6

/** The rows by what `key` says of each, in their order. */
export function apart(rows, key) {
  const groups = new Map()
  for (const row of rows) {
    if (!groups.has(key(row))) groups.set(key(row), [])
    groups.get(key(row)).push(row)
  }
  return groups
}

export const byCode = (a, b) => compareCodes(a.code, b.code)

/**
 * A building's floors from the top down: as many as it is said to have,
 * counted from the ground, and any other a room is on or that is being dug.
 *
 * @param {number} count how many floors it has, the ground among them
 * @param {any[]} rooms its rooms, in the order they stand on a floor
 * @param {number} [dug] basements to draw though nothing is in them yet
 * @returns {Array<{ level: number, rooms: any[] }>}
 */
export function floorsOf(count, rooms, dug = 0) {
  const on = apart(rooms, (room) => room.floor)
  const said = [...on.keys()].filter((level) => level !== null)
  const top = Math.max(count - 1, 0, ...said)
  const bottom = Math.min(0, -dug, ...said)
  return Array.from({ length: top - bottom + 1 }, (_, down) => ({
    level: top - down,
    rooms: on.get(top - down) ?? [],
  }))
}

/** How many rooms abreast the fullest of the floors is. */
export const breadthOf = (floors) =>
  Math.max(
    NARROWEST,
    ...floors.map((floor) => floor.rooms.reduce((sum, room) => sum + spanOf(room.capacity), 0)),
  )

/** How far down the deepest of the rooms is. */
export const depthOf = (rooms) => Math.max(0, ...rooms.map((room) => -(room.floor ?? 0)))

/** A room's code as its door says it: the building's own part left to the building. */
export const doorOf = (code, building) =>
  building && code.startsWith(`${building}-`) ? code.slice(building.length + 1) : code

/** A floor of a building, as the place a thing may be dropped on. */
export const floorKey = (building, level) => `floor:${building.id}:${level}`
