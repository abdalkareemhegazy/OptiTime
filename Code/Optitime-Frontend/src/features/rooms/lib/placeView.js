/**
 * A campus or a building as the places side reads it: what stands in it,
 * whom it houses, and whether an open one is short of something.
 */
import { folded, localName, text } from '@/lib/names'
import { HOUSE_TINT } from '@/lib/plan/building'

export const PLACE_STATES = ['ready', 'lacking', 'closed']

/** The colour each state is said in. */
export const PLACE_LOOKS = { ready: 'is-success', lacking: 'is-danger', closed: 'is-plain' }

/** What an open campus or building may lack, in the order it is put right. */
export const PLACE_LACKS = ['underClosed', 'empty']

/** What each kind on the page is drawn with. */
export const KIND_ICONS = {
  campus: 'bi bi-geo-alt',
  building: 'bi bi-buildings',
  room: 'bi bi-door-open',
}

/** A building's colour, wherever it is: that of the one faculty it houses. */
function tintOf(houses, faculties) {
  const own = houses.filter((house) => house.kind === 'faculty')
  const faculty = own.length === 1 && faculties.find((one) => one.id === own[0].id)
  return (faculty && faculty.color) || HOUSE_TINT
}

/**
 * @param {any} row a campus or a building of `GET /admin/rooms/register`
 * @param {'campus' | 'building'} kind
 * @param {{ locale: string, faculties: any[], above?: any, empty: boolean }} where `above` is a building's campus
 */
function placeOf(row, kind, { locale, faculties, above = null, empty }) {
  const name = localName(row, locale)
  const altName = localName(row, locale === 'ar' ? 'en' : 'ar')
  const isOpen = Boolean(row.is_active)
  const houses = row.houses ?? []
  // An open building on a closed campus is out of use whatever it says itself.
  const lacks = isOpen
    ? [above && !above.is_active && 'underClosed', empty && 'empty'].filter(Boolean)
    : []
  return {
    id: row.id,
    kind,
    side: 'places',
    row,
    code: text(row.code),
    name,
    altName: altName === name ? '' : altName,
    words: folded(
      [
        row.code,
        row.name_ar,
        row.name_en,
        row.address_ar,
        row.address_en,
        ...houses.flatMap((house) => [house.code, house.name_ar, house.name_en]),
      ].join(' '),
    ),
    above,
    aboveName: localName(above, locale),
    depth: above ? 1 : 0,
    branch: above?.id ?? row.id,
    houses,
    tint: tintOf(houses, faculties),
    isOpen,
    lacks,
    state: !isOpen ? 'closed' : lacks.length ? 'lacking' : 'ready',
  }
}

/**
 * Every campus followed by its buildings. An open campus with no building is
 * empty; so is an open building with no rooms that houses nobody either.
 */
export function placesOf({ campuses, buildings, faculties }, locale) {
  const on = new Map(campuses.map((campus) => [campus.id, []]))
  for (const building of buildings) on.get(building.campus_id)?.push(building)
  return campuses.flatMap((campus) => [
    placeOf(campus, 'campus', { locale, faculties, empty: !on.get(campus.id).length }),
    ...on.get(campus.id).map((building) =>
      placeOf(building, 'building', {
        locale,
        faculties,
        above: campus,
        empty: !building.rooms_count && !building.houses.length,
      }),
    ),
  ])
}

/** A point on the map, for a link that opens it there; none when the building has none. */
export function mapLinkOf(row) {
  const [lat, lng] = [row?.latitude, row?.longitude].map((value) =>
    value === null || value === undefined || value === '' ? Number.NaN : Number(value),
  )
  if (!Number.isFinite(lat) || !Number.isFinite(lng)) return ''
  return `https://www.openstreetmap.org/?mlat=${lat}&mlon=${lng}#map=18/${lat}/${lng}`
}
