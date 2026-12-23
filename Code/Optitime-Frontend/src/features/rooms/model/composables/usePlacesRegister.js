import { storeToRefs } from 'pinia'
import { computed, inject, provide, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  LAYOUT,
  ROOM_KEYS,
  SHARED,
  SIDES,
  SORTS,
  START,
  chosen,
  grouped,
  keyOf,
} from '@/features/rooms/lib/placesRegister'
import { PLACE_LACKS, PLACE_STATES, placesOf } from '@/features/rooms/lib/placeView'
import { ROOM_TYPES } from '@/features/rooms/lib/roomDirectory'
import {
  NO_BUILDING,
  ROOM_LACKS,
  ROOM_STATES,
  USES,
  roomViewOf,
} from '@/features/rooms/lib/roomView'
import { usePlacesStore } from '@/features/rooms/model/stores/places.store'
import { tally } from '@/lib/narrowing'
import { useNarrowing } from '@/lib/useNarrowing'
import { useAuthStore } from '@/store/auth.store'

const KEY = 'pages.roomsManagement'
const REGISTER = Symbol.for('places register')

/** The register the page made, for the parts of it. */
export const usePlaces = () => inject(REGISTER)

/** Each side's states and what may be lacking on it. */
const STATES = { rooms: ROOM_STATES, places: PLACE_STATES }
export const LACKS = { rooms: ROOM_LACKS, places: PLACE_LACKS }

/** What the person may do, by kind, and the pages a room's details lead to. */
function permissions(auth) {
  const may = (code) => computed(() => auth.hasPermission(code))
  const of = (prefix) =>
    Object.fromEntries(
      ['view', 'create', 'update', 'delete'].map((verb) => [verb, may(`${prefix}.${verb}`)]),
    )
  return {
    campus: of('campuses'),
    building: of('buildings'),
    room: of('rooms'),
    occupancy: may('rooms.occupancy'),
    equipment: may('resources.view'),
    maintenance: may('maintenance_logs.view'),
    report: may('maintenance_logs.create'),
    imports: may('imports.manage'),
  }
}

/**
 * The rooms and the places they stand in, as they stand, what is asked of
 * them, and the figures of that. Made once by the page, which hands it to
 * its parts.
 */
export function usePlacesRegister() {
  const store = usePlacesStore()
  const auth = useAuthStore()
  const { t, locale } = useI18n()
  const { campuses, buildings, faculties, rooms, features, week } = storeToRefs(store)
  // Lectures are placed, and rooms are kept for maintenance, elsewhere too.
  store.refresh()

  const can = permissions(auth)
  const sides = computed(() =>
    SIDES.filter((side) =>
      side === 'rooms' ? can.room.view.value : can.campus.view.value || can.building.view.value,
    ),
  )
  /** The rows a side speaks of: on the drawing the rooms, to those who may read them. */
  const about = computed(() => {
    if (shown.side !== 'plan') return shown.side
    return can.room.view.value ? 'rooms' : 'places'
  })

  const places = computed(() =>
    placesOf(
      { campuses: campuses.value, buildings: buildings.value, faculties: faculties.value },
      locale.value,
    ),
  )
  const byId = (rows) => new Map(rows.map((row) => [row.id, row]))
  const roomViews = computed(() => {
    const where = {
      locale: locale.value,
      week: week.value,
      buildings: byId(buildings.value),
      faculties: byId(faculties.value),
      departments: byId(faculties.value.flatMap((faculty) => faculty.departments)),
      features: byId(features.value),
      typeName: (type) => t(`${KEY}.types.${type}`),
    }
    return rooms.value.map((row) => roomViewOf(row, where))
  })
  const views = computed(() => [...roomViews.value, ...places.value])

  /* ---- What is asked of it ---------------------------------------------------------------- */

  const narrowing = useNarrowing(START, LAYOUT)
  const { shown, asking, asked, narrowed, clear, toggle } = narrowing
  /** The narrowing, over the rows the side speaks of. */
  const asks = computed(() => ({ ...shown, side: about.value }))
  const visible = computed(() => chosen(views.value, asks.value))
  const groups = computed(() =>
    grouped(visible.value, { side: shown.side, places: places.value, sort: shown.sort }),
  )
  const openView = computed(() => views.value.find((view) => keyOf(view) === shown.open) ?? null)
  /** The room chosen on the drawing, by its id. */
  const marked = ref('')

  /** A reason is of the rows that lack something; another state has none. */
  function pick(key, value) {
    narrowing.pick(key, value)
    if (key === 'state' && shown.state !== 'lacking') shown.reason = ''
    if (key === 'reason' && shown.reason && shown.state !== 'lacking') shown.state = ''
  }

  /** Sides that speak of other rows keep nothing of each other's narrowing. */
  function turnTo(side) {
    if (side === shown.side) return
    const before = about.value
    shown.side = side
    if (about.value !== before) clear()
    // A building is what the drawing goes into, not what it is narrowed by.
    else if (side === 'plan') shown.branch = ''
  }

  /** The building the drawing goes into to show one: its own, or a room's, for those who read the rooms. */
  function standsIn(view) {
    if (!can.room.view.value || view.kind === 'campus') return ''
    return (view.kind === 'building' ? view.id : view.building?.id) ?? ''
  }
  const onPlan = (view) => shown.side === 'plan' && shown.at === standsIn(view)
  /** One where it stands on the drawing, a room chosen there. */
  function showOnPlan(view) {
    turnTo('plan')
    clear()
    Object.assign(shown, { at: standsIn(view), open: '' })
    marked.value = view.kind === 'room' ? view.id : ''
  }

  /** The values each narrowing may take, in their order. */
  const orders = computed(() => ({
    branch: {
      plan: [],
      rooms: [
        ...places.value.filter((place) => place.kind === 'building').map((place) => place.id),
        NO_BUILDING,
      ],
      places: campuses.value.map((campus) => campus.id),
    }[shown.side],
    type: ROOM_TYPES,
    owner: [SHARED, ...faculties.value.map((faculty) => faculty.id)],
    feature: features.value.map((feature) => feature.id),
    use: USES,
    state: STATES[about.value],
    reason: LACKS[about.value],
    sort: SORTS,
    at: buildings.value.map((building) => building.id),
  }))

  // An address may name what is not there any more, or what the other side
  // has: left out, rather than nothing shown.
  const unknown = computed(() => {
    if (!store.initialized) return []
    if (!sides.value.includes(shown.side)) return ['side']
    return Object.keys(orders.value).filter(
      (key) =>
        shown[key] &&
        (!orders.value[key].includes(shown[key]) ||
          (about.value === 'places' && ROOM_KEYS.includes(key))),
    )
  })
  watch(unknown, (keys) =>
    keys.forEach(
      (key) => (shown[key] = key === 'side' ? (sides.value[0] ?? START.side) : START[key]),
    ),
  )

  /* ---- Its figures, each saying what choosing it would show -------------------------------- */

  const here = computed(() => chosen(views.value, asks.value, ['state', 'reason']))
  const states = computed(() => {
    const count = tally(here.value, (view) => view.state)
    return STATES[about.value].map((key) => ({ key, count: count(key) }))
  })
  const reasons = computed(() => {
    const count = tally(here.value, (view) => view.lacks)
    return LACKS[about.value]
      .map((key) => ({ key, count: count(key) }))
      .filter(({ key, count: some }) => some || shown.reason === key)
  })
  const tabs = computed(() =>
    sides.value.map((side) => ({
      id: side,
      count: side === 'plan' ? undefined : views.value.filter((view) => view.side === side).length,
    })),
  )

  const register = {
    store,
    can,
    campuses,
    buildings,
    faculties,
    features,
    week,
    places,
    rooms: roomViews,
    views,
    sides,
    about,
    shown,
    asks,
    asking,
    asked,
    narrowed,
    clear,
    pick,
    toggle,
    turnTo,
    visible,
    groups,
    openView,
    marked,
    onPlan,
    showOnPlan,
    orders,
    states,
    reasons,
    tabs,
  }
  provide(REGISTER, register)
  return register
}
