import { defineStore } from 'pinia'
import { shallowRef } from 'vue'
import { useShelf } from '@/api/useShelf'
import { equipmentService as api } from '@/features/equipment/api/equipment.service'

const NOTHING = {
  units: [],
  kinds: [],
  lots: [],
  rooms: [],
  buildings: [],
  campuses: [],
  faculties: [],
  counts: [],
}

/**
 * The equipment page as it reads it: every unit with the kind it is of and
 * the lot it was bought in, the rooms, buildings and campuses it may be kept
 * in, the faculties that own it, and the stock-takes. Whatever is changed
 * here is read again, so the counts and the states stay true.
 */
export const useEquipmentRegisterStore = defineStore('equipmentRegister', () => {
  const held = Object.fromEntries(
    Object.keys(NOTHING).map((key) => [key, shallowRef(NOTHING[key])]),
  )

  const shelf = useShelf(
    api.getRegister,
    (answer) =>
      Object.keys(NOTHING).forEach((key) => (held[key].value = answer[key] ?? NOTHING[key])),
    NOTHING,
  )

  /** Each of these throws what the API refused, for the caller to say; what went through before it is read all the same. */
  const after =
    (ask) =>
    async (...said) => {
      try {
        return await ask(...said)
      } finally {
        await shelf.refresh()
      }
    }

  /** A stock-take as far as it has been counted here: the rest of the page need not be read for it. */
  const counted = ({ id, expected, found, elsewhere, away, missing, left }) =>
    (held.counts.value = held.counts.value.map((count) =>
      count.id === id ? { ...count, expected, found, elsewhere, away, missing, left } : count,
    ))

  return {
    ...held,
    ...shelf,
    add: after(api.add),
    change: after(api.change),
    changeMany: after(api.changeMany),
    remove: after(api.remove),
    attach: after(api.attach),
    detach: after(api.detach),
    lend: after(api.lend),
    extend: after(api.extend),
    transfer: after(api.transfer),
    takeBack: after(api.takeBack),
    openCount: after(api.openCount),
    closeCount: after(api.closeCount),
    cancelCount: after(api.cancelCount),
    counted,
  }
})
