import { defineStore } from 'pinia'
import { shallowRef } from 'vue'
import { useShelf } from '@/api/useShelf'
import { equipmentService } from '@/features/equipment/api/equipment.service'

const NOTHING = { now: [], before: [] }

/**
 * What is in the reader's own hands, and what was: for their page, and for
 * the menu, which offers that page while there is something on it.
 */
export const useOwnEquipmentStore = defineStore('ownEquipment', () => {
  const loans = shallowRef(NOTHING)
  const shelf = useShelf(equipmentService.getMine, (answer) => (loans.value = answer), NOTHING)

  /** Some of it said to be received; throws what the API refused. */
  const confirm = async (ids) => (loans.value = await equipmentService.confirmMine(ids))

  return { loans, ...shelf, confirm }
})
