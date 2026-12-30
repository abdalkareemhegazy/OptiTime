/**
 * The register of the equipment: which units are shown, in what order, and
 * under what. There is one set of rows, the units; the kinds are those same
 * units gathered by what they are, and the drawing shows them where they
 * stand, so what is asked of one side is answered on all of them.
 */
import { holderOf } from '@/features/equipment/lib/custody'
import { CATEGORIES, STATES } from '@/features/equipment/lib/equipment'
import { LACKS, NO_BUILDING, SHARED, STORE } from '@/features/equipment/lib/unitView'
import { compareCodes } from '@/lib/formats'
import { folded } from '@/lib/names'
import { answering, tally } from '@/lib/narrowing'

/** The kinds, the units one by one, where they stand, and the stock-takes. */
export const SIDES = ['kinds', 'units', 'plan', 'counts']

/**
 * How it opens and what it can be narrowed by, for the page's address. The
 * branch is a building, or the stores; a kind and a room are chosen from the
 * details and the drawing. `at` is what a side has gone into: a building on
 * the drawing, a stock-take among them. `open` is the row whose details are,
 * as `unit:id` or `kind:id`; `tag` is a unit named by its label, opened and
 * forgotten.
 */
export const START = {
  side: 'kinds',
  q: '',
  category: '',
  kind: '',
  owner: '',
  branch: '',
  room: '',
  state: '',
  reason: '',
  sort: '',
  at: '',
  open: '',
  tag: '',
}
export const LAYOUT = ['side', 'sort', 'at', 'open', 'tag']

/** What a unit says of each narrowing. */
const PICKS = {
  category: (unit) => unit.kind.category,
  kind: (unit) => unit.kind.id,
  owner: (unit) => unit.kind.owner,
  branch: (unit) => unit.branch,
  room: (unit) => unit.room?.id,
}
const TESTS = {
  ...Object.fromEntries(
    Object.entries(PICKS).map(([key, pick]) => [key, (unit, value) => pick(unit) === value]),
  ),
  state: (unit, state) => unit.state === state,
  reason: (unit, reason) => unit.lacks.includes(reason),
}

export const keyOf = (view) => `${view.what}:${view.id}`

/** The units that answer. Those on record only are left out, unless they are asked for or one is named by its tag. */
export function chosen(units, shown, apart = []) {
  const named = folded(shown.q)
  const asked = shown.state === 'retired' && !apart.includes('state')
  return answering(
    units.filter((unit) => unit.inService || asked || unit.tag.toLowerCase() === named),
    shown,
    TESTS,
    apart,
  )
}

/** The same units whatever their state, for the figures: each figure says what choosing it would show. */
export const everyState = (units, shown) => answering(units, shown, TESTS, ['state', 'reason'])

/**
 * The values of a narrowing, in the order given, each with how many units
 * choosing it would show; one chosen stays, though none has it now.
 */
export function choicesOf(key, order, units, shown) {
  const count = tally(chosen(units, shown, [key]), PICKS[key])
  return order
    .map((value) => ({ value, count: count(value) }))
    .filter((choice) => choice.count || shown[key] === choice.value)
}

/* ---- The kinds ------------------------------------------------------------------------------- */

const differing = (units, pick) => new Set(units.map(pick).filter(Boolean)).size

/** A kind with the units given of it, and what they come to. */
export function kindWith(units) {
  const { kind } = units[0]
  const state = tally(units, (unit) => unit.state)
  const lack = tally(units, (unit) => unit.lacks)
  const states = Object.fromEntries(STATES.map((key) => [key, state(key)]))
  return {
    ...kind,
    what: 'kind',
    kind,
    units,
    count: units.length,
    states,
    lacks: LACKS.filter((key) => lack(key)).map((key) => ({ key, count: lack(key) })),
    stored: units.filter((unit) => !unit.room).length,
    rooms: differing(units, (unit) => unit.room?.id),
    houses: differing(units, (unit) => unit.room?.building?.id),
    devices: [...new Set(units.map((unit) => unit.lot.device))].filter(Boolean),
  }
}

/** The kinds the units are of, in the order their first units come. */
export function kindsOf(units) {
  const found = new Map()
  for (const unit of units) {
    if (!found.has(unit.kind.id)) found.set(unit.kind.id, [])
    found.get(unit.kind.id).push(unit)
  }
  return [...found.values()].map(kindWith)
}

/* ---- Their orders, each side's first the one it opens in -------------------------------------- */

const byTag = (a, b) => compareCodes(a.tag, b.tag)
const byName = (a, b) => a.name.localeCompare(b.name)
const care = ({ states, lacks }) =>
  states.missing * 1000 + states.down * 100 + lacks.reduce((sum, lack) => sum + lack.count, 0)
/** Dates from the first on, those with none after them. */
const early = (a, b) => (a || '9999').localeCompare(b || '9999')
/** A warranty that ended already is after those that will. */
const covered = ({ lot }) => (['soon', 'valid'].includes(lot.warranty) ? lot.until : '')
const lastBought = ({ lot, addedOn }) => lot.bought || addedOn

const FLAT = {
  kinds: {
    count: (a, b) => b.count - a.count || byName(a, b),
    care: (a, b) => care(b) - care(a) || byName(a, b),
  },
  units: {
    tag: byTag,
    newest: (a, b) => lastBought(b).localeCompare(lastBought(a)) || byTag(a, b),
    warranty: (a, b) => early(covered(a), covered(b)) || byTag(a, b),
    due: (a, b) =>
      Boolean(b.loan) - Boolean(a.loan) || early(a.loan?.due_on, b.loan?.due_on) || byTag(a, b),
  },
}
export const SORTS = {
  kinds: ['category', ...Object.keys(FLAT.kinds)],
  units: ['place', 'kind', 'holder', ...Object.keys(FLAT.units)],
  plan: [],
  counts: [],
}
/** These ask for something that is lent. */
export const OF_LOANS = ['holder', 'due']
const LENT_FOR = ['overdue', 'unconfirmed']
/** The order a side opens in: what is lent is read by whose hands it is in. */
export const openingSort = ({ side, state, reason }) =>
  side === 'units' && (state === 'lent' || LENT_FOR.includes(reason))
    ? 'holder'
    : (SORTS[side]?.[0] ?? '')

/* ---- Under what they are listed --------------------------------------------------------------- */

/** The rows gathered by `of`, whose answer says the heading's key and what it speaks of. */
function under(rows, of) {
  const groups = new Map()
  for (const row of rows) {
    const heading = of(row)
    if (!groups.has(heading.key)) groups.set(heading.key, { ...heading, rows: [] })
    groups.get(heading.key).rows.push(row)
  }
  return [...groups.values()]
}

/** A unit's room is under its building, and the stores are apart, each under its owner. */
const placeOf = ({ room, kind }) =>
  room
    ? { key: room.branch, as: 'building', building: room.building, campus: room.campus }
    : { key: `${STORE}:${kind.owner}`, as: 'store', faculty: kind.faculty }
const roomCode = ({ room }) => room?.code ?? ''

function byPlace(units, buildings) {
  const order = new Map(buildings.map((building, at) => [building.id, at]))
  const rank = (group) => {
    if (group.as === 'store') return group.faculty ? -1 : -2
    return order.get(group.key) ?? buildings.length
  }
  const rows = [...units].sort((a, b) => compareCodes(roomCode(a), roomCode(b)) || byTag(a, b))
  return under(rows, placeOf).sort((a, b) => rank(a) - rank(b))
}

/** Each person's together, what they bring back first first; after them, what is with nobody. */
function byHolder(units) {
  const rows = [...units].sort(FLAT.units.due)
  const groups = under(rows, ({ loan }) =>
    loan ? { key: holderOf(loan), as: 'holder', loan } : { key: 'nobody', as: 'nobody' },
  )
  const [own, nobody] = [groups.filter(({ loan }) => loan), groups.filter(({ loan }) => !loan)]
  return [...own.sort((a, b) => a.loan.name.localeCompare(b.loan.name)), ...nobody]
}

/**
 * What the side shown lists, under its headings: the kinds under their
 * categories, the units under their buildings, their kinds or who has them;
 * an order that is of them all has them all together.
 *
 * @returns {Array<{ key: string, as: string, rows: any[] }>}
 */
export function grouped(units, { side, sort, buildings }) {
  const rows = side === 'kinds' ? kindsOf(units) : units
  const flat = FLAT[side]?.[sort]
  if (flat) return rows.length ? [{ key: sort, as: 'all', rows: [...rows].sort(flat) }] : []
  if (side === 'kinds') {
    const groups = under([...rows].sort(byName), ({ category }) => ({
      key: category,
      as: 'category',
    }))
    return groups.sort((a, b) => CATEGORIES.indexOf(a.key) - CATEGORIES.indexOf(b.key))
  }
  if (sort === 'kind') {
    const rowsByKind = [...rows].sort((a, b) => byName(a, b) || byTag(a, b))
    return under(rowsByKind, ({ kind }) => ({ key: kind.id, as: 'kind', kind }))
  }
  return sort === 'holder' ? byHolder(rows) : byPlace(rows, buildings)
}

/** The values each narrowing may take, in their order. */
export const ordersOf = ({ kinds, rooms, buildings, faculties }) => ({
  category: CATEGORIES,
  kind: kinds.map((kind) => kind.id),
  owner: [SHARED, ...faculties.map((faculty) => faculty.id)],
  branch: [STORE, ...buildings.map((building) => building.id), NO_BUILDING],
  room: rooms.map((room) => room.id),
  state: STATES,
  reason: LACKS,
})
