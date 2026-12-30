import { computed, inject, provide, ref, watch } from 'vue'
import { heldBy, roomKey } from '@/features/equipment/lib/equipmentSite'
import { useEquipmentMoves } from '@/features/equipment/model/composables/useEquipmentMoves'
import { useEquipment } from '@/features/equipment/model/composables/useEquipmentRegister'
import { useEquipmentSite } from '@/features/equipment/model/composables/useEquipmentSite'
import { useEquipmentWords } from '@/features/equipment/model/composables/useEquipmentWords'
import { factLine } from '@/lib/formats'
import { providePlanSurface } from '@/lib/plan/usePlanSurface'
import { usePlanVisit } from '@/lib/plan/usePlanVisit'
import { useMouse } from '@/lib/useMedia'

const PLAN = Symbol.for('equipment plan')

/** The drawing at work, for the parts of it. */
export const useEquipmentPlan = () => inject(PLAN)

/** A light grows with the root of the count: one device is still seen beside a lab of forty. */
const lightOf = (count, most) => Math.round(100 * Math.sqrt(count / most))

/**
 * The equipment drawn where it stands: each room lit by how many of the units
 * asked for are in it, the stores as shelves, the building gone into, the
 * place chosen and what is in it, and units moved from one place to another.
 *
 * @param {import('vue').Ref<HTMLElement | null>} root the drawing
 */
export function provideEquipmentPlan(root) {
  const { store, can, shown, rooms, visible, inService, narrowed } = useEquipment()
  const words = useEquipmentWords()

  /* ---- What stands where ---------------------------------------------------------------------- */

  const { site, stores, houseOf, placeOf } = useEquipmentSite()
  /** The building the drawing is in. */
  const house = computed(() => houseOf(shown.at))

  /** What each place holds of what is asked for, and of everything in service. */
  const held = computed(() => heldBy(visible.value))
  const all = computed(() => (narrowed.value ? heldBy(inService.value) : held.value))
  const most = computed(() =>
    Math.max(1, ...rooms.value.map((room) => held.value(roomKey(room.id)).count)),
  )

  /** How many units are in some rooms, and in how many of the rooms. */
  function within(some, from = held) {
    const counts = some.map((room) => from.value(roomKey(room.id)).count)
    return {
      units: counts.reduce((sum, count) => sum + count, 0),
      rooms: counts.filter(Boolean).length,
    }
  }

  /** How a room is seen, from outside and on its floor. */
  function lookOf(room) {
    const { count, lacking } = held.value(roomKey(room.id))
    return {
      state: !count ? 'aside' : lacking ? 'lacking' : 'ready',
      use: lightOf(count, most.value),
      faint: narrowed.value && !count,
      title: factLine([words.room(room), words.devices(count)]),
    }
  }

  /* ---- Chosen, gone into, moved --------------------------------------------------------------- */

  /** The place chosen: a room of the building gone into, or a store, which stays chosen on the way in. */
  const marked = ref(shown.room ? roomKey(shown.room) : '')
  const chosen = computed(() => {
    const place = marked.value ? placeOf(marked.value) : null
    const away = place?.room?.building && place.room.branch !== shown.at
    return away ? null : place
  })
  watch(chosen, (place) => {
    if (!place && store.initialized) marked.value = ''
  })

  const moves = useEquipmentMoves({
    root,
    can,
    store,
    placeOf,
    stand: (key) => (marked.value = key),
  })
  const { go, flight } = usePlanVisit({ root, shown, leaving: () => {} })

  function choose(key) {
    if (moves.moving.value) moves.putDown(key)
    else if (!moves.asked.value) marked.value = marked.value === key ? '' : key
  }

  /** One step back: what is moved, what is chosen, then out of the building. */
  function back() {
    if (moves.cancel()) return
    if (marked.value) marked.value = ''
    else go('')
  }

  const plan = {
    ...moves,
    /** A mouse drags; a finger scrolls, and moves things with two presses. */
    drags: useMouse(),
    site,
    stores,
    house,
    held,
    all,
    within,
    lookOf,
    placeOf,
    chosen,
    choose,
    go,
    back,
  }
  provide(PLAN, plan)
  providePlanSurface({ windowOf: lookOf, flight, over: moves.over })
  return plan
}
