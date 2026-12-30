import { defineStore } from 'pinia'
import { shallowRef } from 'vue'
import { useShelf } from '@/api/useShelf'
import { equipmentService } from '@/features/equipment/api/equipment.service'

/**
 * Every unit of equipment as the maintenance page reads it, to report one.
 * The equipment page keeps its own (equipmentRegister.store), and changes
 * units there.
 */
export const useEquipmentStore = defineStore('equipment', () => {
  const units = shallowRef([])

  const { initialized, loading, loadError, refresh, ensureInitialized } = useShelf(
    equipmentService.getUnits,
    (rows) => (units.value = rows),
  )

  return { units, initialized, loading, loadError, refresh, ensureInitialized }
})
