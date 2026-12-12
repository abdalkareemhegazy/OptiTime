import { computed } from 'vue'
import { storeToRefs } from 'pinia'
import { useAuditAlertsStore } from '@/features/audit-logs/model/stores/auditAlerts.store'
import { BASE_SIDEBAR_SECTIONS } from '@/features/navigation/model/constants/sidebarNavigation'
import { useAuthStore } from '@/store/auth.store'

export function useSidebarNavigation() {
  const authStore = useAuthStore()
  const { roleKey, permissions } = storeToRefs(authStore)
  const auditAlerts = useAuditAlertsStore()

  /** What an item has to tell you before you open it. */
  function badgeFor(id) {
    return id === 'audit-logs' ? auditAlerts.newCount : 0
  }

  const visibleSections = computed(() =>
    BASE_SIDEBAR_SECTIONS.map((section) => ({
      ...section,
      items: section.items
        .filter((item) => {
          if (!item.permissions?.length) return true
          return item.permissions.some((permission) => permissions.value.includes(permission))
        })
        .map((item) => ({ ...item, badge: badgeFor(item.id) })),
    })).filter((section) => section.items.length > 0),
  )

  return {
    roleKey,
    visibleSections,
  }
}
