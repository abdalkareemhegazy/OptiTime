import { storeToRefs } from 'pinia'
import { computed, inject, provide, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { STATES } from '@/features/equipment/lib/equipment'
import {
  LAYOUT,
  SIDES,
  SORTS,
  START,
  chosen,
  everyState,
  grouped,
  keyOf,
  kindWith,
  openingSort,
  ordersOf,
} from '@/features/equipment/lib/equipmentRegister'
import { LACKS, equipmentOf } from '@/features/equipment/lib/unitView'
import { useEquipmentRegisterStore } from '@/features/equipment/model/stores/equipmentRegister.store'
import { tally } from '@/lib/narrowing'
import { useNarrowing } from '@/lib/useNarrowing'
import { useAuthStore } from '@/store/auth.store'

const KEY = 'pages.equipment'
const REGISTER = Symbol.for('equipment register')

/** The register the page made, for the parts of it. */
export const useEquipment = () => inject(REGISTER)

/** A state and a reason take each other's place, so each figure says what choosing it shows. */
const INSTEAD = { state: 'reason', reason: 'state' }

/** What the person may do here, and the pages a unit's details lead to. */
const MAY = {
  create: 'resources.create',
  update: 'resources.update',
  delete: 'resources.delete',
  lend: 'resources.lend',
  count: 'resources.count',
  rooms: 'rooms.view',
  upkeep: 'maintenance_logs.view',
  report: 'maintenance_logs.create',
  imports: 'imports.manage',
}

/**
 * The equipment as it stands, what is asked of it, and the figures of that.
 * Made once by the page, which hands it to its parts.
 */
export function useEquipmentRegister() {
  const store = useEquipmentRegisterStore()
  const auth = useAuthStore()
  const { t, locale } = useI18n()
  const read = storeToRefs(store)
  // Units are put in repair, and back, on the maintenance page too.
  store.refresh()

  const can = Object.fromEntries(
    Object.entries(MAY).map(([key, code]) => [key, computed(() => auth.hasPermission(code))]),
  )

  const equipment = computed(() =>
    equipmentOf(
      {
        units: read.units.value,
        kinds: read.kinds.value,
        lots: read.lots.value,
        rooms: read.rooms.value,
        buildings: read.buildings.value,
        campuses: read.campuses.value,
        faculties: read.faculties.value,
      },
      { locale: locale.value, categoryName: (category) => t(`${KEY}.categories.${category}`) },
    ),
  )
  const units = computed(() => equipment.value.units)
  const kinds = computed(() => equipment.value.kinds)
  const rooms = computed(() => equipment.value.rooms)
  const inService = computed(() => units.value.filter((unit) => unit.inService))

  /* ---- What is asked of it ------------------------------------------------------------------ */

  const narrowing = useNarrowing(START, LAYOUT)
  const { shown, asking, asked, narrowed, clear, toggle } = narrowing

  const visible = computed(() => chosen(units.value, shown))
  const order = computed({
    get: () => shown.sort || openingSort(shown),
    set: (sort) => (shown.sort = sort === openingSort(shown) ? '' : sort),
  })
  const groups = computed(() =>
    grouped(visible.value, {
      side: shown.side,
      sort: order.value,
      buildings: read.buildings.value,
    }),
  )

  const unitsOf = (kindId) => units.value.filter((unit) => unit.kind.id === kindId)
  /** A kind as its details read it: all of it that is in service, whatever the list is narrowed to. */
  function kindById(id) {
    const all = unitsOf(id)
    const working = all.filter((unit) => unit.inService)
    return all.length ? kindWith(working.length ? working : all) : null
  }
  const openView = computed(() => {
    const [what, id] = shown.open.split(':')
    if (what === 'unit') return units.value.find((unit) => unit.id === id) ?? null
    return what === 'kind' ? kindById(id) : null
  })

  /** Another side of the same units, at its start. */
  function turnTo(side) {
    if (side !== shown.side) Object.assign(shown, { side, sort: '', at: '', open: '' })
  }

  /** The stock-takes have no units to narrow: what is asked of those is shown among them. */
  function pick(key, value) {
    if (shown.side === 'counts') turnTo('units')
    narrowing.pick(key, value)
    if (INSTEAD[key]) shown[INSTEAD[key]] = ''
  }

  /** The units of something, one by one or where they stand, and nothing else. */
  function show(side, of) {
    turnTo(side)
    clear()
    Object.assign(shown, { ...of, open: '' })
  }

  // An address may name what is not there any more: left out, rather than nothing shown.
  const orders = computed(() =>
    ordersOf({
      kinds: kinds.value,
      rooms: rooms.value,
      buildings: read.buildings.value,
      faculties: read.faculties.value,
    }),
  )
  watch(
    () => {
      if (!SIDES.includes(shown.side)) return ['side']
      if (!store.initialized) return []
      const unknown = Object.keys(orders.value).filter(
        (key) => shown[key] && !orders.value[key].includes(shown[key]),
      )
      return shown.sort && !SORTS[shown.side].includes(shown.sort) ? [...unknown, 'sort'] : unknown
    },
    (keys) => keys.forEach((key) => (shown[key] = START[key])),
    { immediate: true },
  )

  /* ---- Its figures, each saying what choosing it would show --------------------------------- */

  const here = computed(() => everyState(units.value, shown))
  const states = computed(() => {
    const count = tally(here.value, (unit) => unit.state)
    return STATES.map((key) => ({ key, count: count(key) }))
  })
  const reasons = computed(() => {
    const count = tally(here.value, (unit) => unit.lacks)
    return LACKS.map((key) => ({ key, count: count(key) })).filter(
      (reason) => reason.count || shown.reason === reason.key,
    )
  })
  const tabs = computed(() => [
    { id: 'kinds', count: new Set(inService.value.map((unit) => unit.kind.id)).size },
    { id: 'units', count: inService.value.length },
    { id: 'plan' },
    { id: 'counts' },
  ])

  const register = {
    store,
    can,
    ...read,
    units,
    kinds,
    rooms,
    inService,
    shown,
    asking,
    asked,
    narrowed,
    clear,
    pick,
    toggle,
    turnTo,
    show,
    order,
    orders,
    visible,
    groups,
    unitsOf,
    openView,
    open: (view) => (shown.open = keyOf(view)),
    states,
    reasons,
    tabs,
  }
  provide(REGISTER, register)
  return register
}
