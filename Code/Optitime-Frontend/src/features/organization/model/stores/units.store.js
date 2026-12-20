import { defineStore } from 'pinia'
import { shallowRef } from 'vue'
import { useShelf } from '@/api/useShelf'
import { read } from '@/api/fresh'

/**
 * The administrative units, for the account editor to offer a staff account
 * its unit. The structure page keeps them (structure.store).
 */
export const useUnitsStore = defineStore('units', () => {
  const units = shallowRef([])

  const { initialized, loading, loadError, refresh, ensureInitialized } = useShelf(
    async (get = read) => {
      const rows = await get('/administrative-units')
      return Array.isArray(rows) ? rows : []
    },
    (rows) => (units.value = rows),
  )

  return { units, initialized, loading, loadError, refresh, ensureInitialized }
})
