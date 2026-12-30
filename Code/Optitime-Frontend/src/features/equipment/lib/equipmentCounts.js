/**
 * A stock-take as the page reads it: each unit it looks for with where it
 * should be and what came of looking, gathered by the place it is counted
 * in. A unit found in another place than its own is seen in both.
 */
import { CATEGORIES, tagText } from '@/features/equipment/lib/equipment'
import { placeKey, roomKey } from '@/features/equipment/lib/equipmentSite'
import { SHARED } from '@/features/equipment/lib/unitView'
import { compareCodes } from '@/lib/formats'
import { tally } from '@/lib/narrowing'
import { apart } from '@/lib/plan/building'

export const SCOPES = ['all', 'faculty', 'building']
export const SCOPE_ICONS = {
  all: 'bi bi-bank',
  faculty: 'bi bi-mortarboard',
  building: 'bi bi-buildings',
}
export const COUNT_LOOKS = { open: 'is-warning', closed: 'is-success', cancelled: 'is-plain' }

/** What may come of looking for a unit; `left` was not looked for yet. */
export const RESULTS = ['found', 'elsewhere', 'missing', 'away', 'left']
export const RESULT_INKS = {
  found: 'var(--ot-success)',
  elsewhere: 'var(--ot-info)',
  missing: 'var(--ot-danger)',
  away: 'var(--ot-text-faint)',
  left: 'var(--ot-border-strong)',
}

/** States a unit is known to be away in, so it is not looked for: lent, in repair, or out of service. */
const AWAY = ['in_use', 'maintenance', 'retired']

function resultOf(line, unit, isOpen) {
  if (line.result === 'found') return line.found_room_id === line.room_id ? 'found' : 'elsewhere'
  if (line.result) return line.result
  return isOpen && (!unit || AWAY.includes(unit.status)) ? 'away' : 'left'
}

/**
 * The lines of a stock-take.
 *
 * @param {any} count what `GET /equipment-counts/{id}` answers
 * @param {{ units: Map<string, any>, rooms: Map<string, any> }} from the register's, by their ids
 */
export function linesOf(count, { units, rooms }) {
  return count.lines.map((line) => {
    const unit = units.get(line.unit_id) ?? null
    const kind = unit?.kind ?? { owner: SHARED }
    const result = resultOf(line, unit, count.status === 'open')
    const room = rooms.get(line.room_id) ?? null
    const foundIn = rooms.get(line.found_room_id) ?? null
    return {
      id: line.unit_id ?? line.asset_tag,
      tag: line.asset_tag,
      unit,
      kind,
      result,
      /** Found by a stock-take that does not look for it: it has no place of its own in there. */
      unexpected: line.unexpected,
      /** Where it should be, and where it was found, each as a place's key; no room is a store. */
      room,
      at: placeKey({ room, kind }),
      foundIn,
      foundAt: ['found', 'elsewhere'].includes(result) ? placeKey({ room: foundIn, kind }) : '',
      countedAt: line.counted_at,
    }
  })
}

/** How many lines came to each result. */
export function tallyOf(lines) {
  const count = tally(lines, (line) => line.result)
  return Object.fromEntries(RESULTS.map((key) => [key, count(key)]))
}

const byKind = (a, b) =>
  CATEGORIES.indexOf(a.unit?.kind.category) - CATEGORIES.indexOf(b.unit?.kind.category) ||
  (a.unit?.name ?? '').localeCompare(b.unit?.name ?? '') ||
  compareCodes(a.tag, b.tag)

const NOWHERE = { own: [], strangers: [], expected: 0, left: 0, seen: 0, missing: 0 }

/**
 * What each place comes to, by its key: its own units, those found there
 * that are on record elsewhere, and how far it is counted.
 *
 * @returns {(key: string) => { own: any[], strangers: any[], expected: number, left: number, seen: number, missing: number }}
 */
export function placesOf(lines) {
  const own = apart(lines.filter((line) => !line.unexpected).sort(byKind), (line) => line.at)
  const strangers = apart(
    lines.filter((line) => line.result === 'elsewhere'),
    (line) => line.foundAt,
  )
  const found = new Map()
  for (const key of new Set([...own.keys(), ...strangers.keys()])) {
    const here = own.get(key) ?? []
    const came = tallyOf(here)
    const expected = here.length - came.away
    found.set(key, {
      own: here,
      strangers: strangers.get(key) ?? [],
      expected,
      left: came.left,
      seen: expected - came.left,
      missing: came.missing,
    })
  }
  return (key) => found.get(key) ?? NOWHERE
}

/**
 * The places there is something to look for in, as they are walked: the
 * stores, then each building from its lowest floor up, then rooms in none.
 *
 * @returns {string[]} their keys
 */
export function roundOf(places, { stores, site }) {
  const upward = (a, b) => (a.floor ?? 0) - (b.floor ?? 0)
  const houses = site.plots.flatMap((plot) => plot.houses)
  return [
    ...stores.map((store) => store.key),
    ...houses.flatMap(({ rooms }) => [...rooms].sort(upward).map((room) => roomKey(room.id))),
    ...site.loose.map((room) => roomKey(room.id)),
  ].filter((key) => places(key).own.length > 0)
}

/** A tag as it is typed, or out of the address a label's square holds. */
export function tagIn(said) {
  const [, asked = ''] = said.split('?')
  return tagText(new URLSearchParams(asked).get('tag') ?? said)
}
