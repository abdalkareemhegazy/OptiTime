import { defineStore } from 'pinia'
import { shallowRef } from 'vue'
import { useShelf } from '@/api/useShelf'
import { roomsService } from '@/features/rooms/api/rooms.service'
import { useAuthStore } from '@/store/auth.store'

/**
 * Every room as other screens read it: the constraints, the coordinator's
 * week, the equipment and the maintenance pages. The rooms page keeps its
 * own (places.store), and changes rooms there.
 */
export const useRoomsStore = defineStore('rooms', () => {
  const rooms = shallowRef([])

  // Someone who may not read the rooms is not refused them on every page.
  const { initialized, loading, loadError, refresh, ensureInitialized } = useShelf(
    async (get) => (useAuthStore().hasPermission('rooms.view') ? roomsService.getRooms(get) : []),
    (rows) => (rooms.value = rows),
  )

  return { rooms, initialized, loading, loadError, refresh, ensureInitialized }
})
