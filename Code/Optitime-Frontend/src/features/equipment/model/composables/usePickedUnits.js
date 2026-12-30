import { computed, inject, provide, shallowRef } from 'vue'
import { heldBy } from '@/features/equipment/lib/custody'

const PICKED = Symbol.for('equipment picked')

/** The units ticked, for the lists and the card at the foot. */
export const usePickedUnits = () => inject(PICKED)

/**
 * The units ticked on the list to be done something to at once. One that the
 * list no longer shows is not among them, though its tick is there again when
 * it is shown again: nothing is done to what is out of sight.
 */
export function providePickedUnits({ visible }) {
  const ids = shallowRef(new Set())
  const units = computed(() =>
    ids.value.size ? visible.value.filter((unit) => ids.value.has(unit.id)) : [],
  )

  function set(some, on) {
    const next = new Set(ids.value)
    for (const unit of some) {
      if (on) next.add(unit.id)
      else next.delete(unit.id)
    }
    ids.value = next
  }

  const picked = {
    ids,
    units,
    set,
    /** Those a group's box ticks: a holder's are all that they have, on whichever page of the list. */
    ofGroup: (group) => (group.as === 'holder' ? heldBy(visible.value, group.loan) : group.rows),
    all: () => set(visible.value, true),
    none: () => (ids.value = new Set()),
  }
  provide(PICKED, picked)
  return picked
}
