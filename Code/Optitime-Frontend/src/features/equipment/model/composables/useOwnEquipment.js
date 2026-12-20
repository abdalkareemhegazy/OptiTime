import { watch } from 'vue'
import { useOwnEquipmentStore } from '@/features/equipment/model/stores/ownEquipment.store'
import { useNotificationsStore } from '@/features/notifications/model/stores/notifications.store'

/** What is in the reader's own hands, read as the shell opens and again whenever a notice speaks of it. */
export function useOwnEquipment() {
  const own = useOwnEquipmentStore()
  const notices = useNotificationsStore()
  own.ensureInitialized()
  watch(
    () => notices.notifications.find(({ type }) => type === 'equipment_loan')?.id,
    () => own.refresh(),
  )
}
