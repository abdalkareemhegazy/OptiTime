import { storeToRefs } from 'pinia'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { isToday } from '@/features/notifications/lib/notificationTime'
import { presentNotification } from '@/features/notifications/lib/presentNotification'
import { useNotificationsStore } from '@/features/notifications/model/stores/notifications.store'
import { useAuthStore } from '@/store/auth.store'

export function useNotificationsPage() {
  const store = useNotificationsStore()
  const authStore = useAuthStore()
  const { t, te, locale } = useI18n()
  store.ensureInitialized()

  const {
    notifications,
    initialized,
    loading,
    loadError,
    loadingMore,
    hasMore,
    notificationsCount,
    unreadCount,
    readCount,
  } = storeToRefs(store)

  /** Each notification paired with its localized presentation, newest first. */
  const entries = computed(() =>
    notifications.value.map((notification) => {
      const view = presentNotification(notification, { t, te, locale: locale.value })
      // A link back to this very page would do nothing, so it is not offered.
      if (view.route === '/notifications') view.route = ''
      return { notification, view }
    }),
  )

  const todayCount = computed(
    () => notifications.value.filter((item) => isToday(item.created_at)).length,
  )
  const canUpdate = computed(() => authStore.hasPermission('notifications.update'))
  const canOpenSettings = computed(() => authStore.hasPermission('profile.view'))

  return {
    entries,
    initialized,
    loading,
    loadError,
    loadingMore,
    hasMore,
    notificationsCount,
    unreadCount,
    readCount,
    todayCount,
    canUpdate,
    canOpenSettings,
    refresh: store.refresh,
    loadMore: store.loadMore,
    markAsRead: store.markNotificationAsRead,
    markAllAsRead: store.markAllNotificationsAsRead,
    removeLocally: store.removeLocally,
    restoreLocally: store.restoreLocally,
    commitDelete: store.commitDelete,
  }
}
