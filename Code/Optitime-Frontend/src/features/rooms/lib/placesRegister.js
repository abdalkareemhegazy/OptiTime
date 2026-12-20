/**
 * The register of the rooms and the places they stand in: which rows are
 * shown, in what order, and under what: a room under its building, a
 * building under its campus. The drawing shows the same rows where they
 * stand.
 */
import { compareCodes } from '@/lib/formats'
import { answering, tally } from '@/lib/narrowing'
import { HOUSE_TINT } from '@/lib/plan/building'

/** The sides of the page: all of it drawn, then a list of the rooms and one of the places they stand in. */
export const SIDES = ['plan', 'rooms', 'places']

/** A room that belongs to no faculty, as a faculty's id would be. */
export const SHARED = 'shared'

/**
 * How it opens and what it can be narrowed by, for the page's address. The
 * branch is a room's building or a building's campus; the kind, the owner,
 * a feature and the use are the rooms' alone. `at` is the building the
 * drawing has gone into, and `open` the row whose details are, as `kind:id`.
 */
export const START = {
  side: 'plan',
  q: '',
  branch: '',
  type: '',
  owner: '',
  feature: '',
  use: '',
  state: '',
  reason: '',
  sort: 'code',
  at: '',
  open: '',
}
export const LAYOUT = ['side', 'sort', 'at', 'open']

/** The narrowing only the rooms have. */
export const ROOM_KEYS = ['type', 'owner', 'feature', 'use']

/** What a row says of each narrowing: one value, or several. */
const PICKS = {
  branch: (view) => view.branch,
  type: (view) => view.type,
  owner: (view) => view.faculty?.id ?? SHARED,
  feature: (view) => view.featureIds,
  use: (view) => view.use || [],
}

const TESTS = {
  side: (view, side) => view.side === side,
  ...Object.fromEntries(
    Object.entries(PICKS).map(([key, pick]) => [
      key,
      (view, value) => [pick(view)].flat().includes(value),
    ]),
  ),
  state: (view, state) => view.state === state,
  reason: (view, key) => view.lacks.includes(key),
}

export const chosen = (views, shown, apart) => answering(views, shown, TESTS, apart)

/** A row's key in the address: a campus, a building and a room may share no id, but say which it is. */
export const keyOf = (view) => `${view.kind}:${view.id}`

/**
 * The values of a narrowing on the side shown, in the order given, each with
 * how many rows choosing it would show; one chosen stays, though none has it now.
 */
export function choicesOf(key, order, views, shown) {
  const side = views.filter((view) => view.side === shown.side)
  const present = new Set(side.flatMap(PICKS[key]))
  const count = tally(chosen(views, shown, [key]), PICKS[key])
  return order
    .filter((value) => present.has(value) || shown[key] === value)
    .map((value) => ({ value, count: count(value) }))
}

/** How much of something a room off the week has to say of it: less than any on it. */
const onWeek = (view, value) => (view.use ? value : -1)
const SORTERS = {
  code: (a, b) => compareCodes(a.code, b.code),
  name: (a, b) => a.name.localeCompare(b.name),
  capacity: (a, b) => b.capacity - a.capacity,
  busiest: (a, b) => onWeek(b, b.percent) - onWeek(a, a.percent),
  freest: (a, b) => onWeek(b, b.freeHours) - onWeek(a, a.freeHours),
}
export const SORTS = Object.keys(SORTERS)
/** The largest, the busiest and the freest are looked for in every building at once. */
const ACROSS = ['capacity', 'busiest', 'freest']

/** A heading with the rooms under it, in its building's colour. */
const headingOf = (key, place = null) => ({
  key,
  place,
  tint: place?.tint ?? HOUSE_TINT,
  rows: [],
  seats: 0,
})

/**
 * The rooms under their buildings, in the order the buildings stand on the
 * places side, the rooms in no building last; each building's rooms in the
 * order chosen. An order that is of them all (`across`) has them all
 * together, so that the largest room is the first one.
 *
 * @returns {Array<{ key: string, place: any, tint: string, rows: any[], seats: number, across?: boolean }>}
 */
function roomGroups(visible, places, sort) {
  const order = new Map(places.map((place, at) => [place.id, at]))
  const by = (a, b) => (SORTERS[sort] ?? SORTERS.code)(a, b) || SORTERS.code(a, b)
  const rooms = [...visible].sort(by)
  if (ACROSS.includes(sort) && new Set(rooms.map((view) => view.branch)).size > 1) {
    const seats = rooms.reduce((sum, view) => sum + view.capacity, 0)
    return [{ ...headingOf(sort), rows: rooms, seats, across: true }]
  }
  const groups = new Map()
  for (const view of rooms) {
    if (!groups.has(view.branch)) {
      const place = places.find((one) => one.id === view.branch)
      groups.set(view.branch, headingOf(view.branch, place))
    }
    const group = groups.get(view.branch)
    group.rows.push(view)
    group.seats += view.capacity
  }
  const at = (group) => order.get(group.key) ?? places.length
  return [...groups.values()].sort((a, b) => at(a) - at(b))
}

/** The places under the campus at the head of their branch, in its order. */
function placeGroups(visible) {
  const groups = new Map()
  for (const view of visible) {
    if (!groups.has(view.branch)) groups.set(view.branch, { key: view.branch, rows: [] })
    groups.get(view.branch).rows.push(view)
  }
  return [...groups.values()]
}

export const grouped = (visible, { side, places, sort }) =>
  side === 'rooms' ? roomGroups(visible, places, sort) : placeGroups(visible)
