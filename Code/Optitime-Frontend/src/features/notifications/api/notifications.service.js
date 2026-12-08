import { apiJson } from '@/api/client'

function normalizeItem(item) {
  return {
    ...item,
    payload: item?.payload && typeof item.payload === 'object' ? item.payload : {},
    is_read: Boolean(item?.is_read),
  }
}

function toCount(value) {
  const number = Number(value)
  return value !== null && value !== undefined && Number.isFinite(number) ? number : null
}

export const notificationsService = {
  /**
   * One page of the (newest-first) list plus the totals the UI needs.
   * `unreadCount` is null when the backend does not report it.
   */
  async getNotificationsPage({ page = 1, silent = true } = {}) {
    const { data } = await apiJson(`/notifications?page=${page}`, { skipLoading: silent })
    const rows = Array.isArray(data?.data) ? data.data : []
    return {
      items: rows.map(normalizeItem),
      currentPage: toCount(data?.current_page) ?? page,
      lastPage: toCount(data?.last_page) ?? page,
      total: toCount(data?.total),
      unreadCount: toCount(data?.unread_count),
    }
  },

  async getNotifications(options = {}) {
    const { items } = await notificationsService.getNotificationsPage({
      page: 1,
      silent: options.silent ?? false,
    })
    return items
  },

  async markAsRead(notificationId) {
    await apiJson(`/notifications/${notificationId}/read`, { method: 'POST', skipLoading: true })
    return { id: notificationId, is_read: true }
  },

  async markAllAsRead() {
    await apiJson('/notifications/read-all', { method: 'POST', skipLoading: true })
    return true
  },

  async deleteNotification(notificationId) {
    await apiJson(`/notifications/${notificationId}`, { method: 'DELETE', skipLoading: true })
    return true
  },

  async registerDeviceToken({ fcmToken, platform, deviceLabel }) {
    await apiJson('/notifications/devices', {
      method: 'POST',
      skipLoading: true,
      json: {
        fcm_token: fcmToken,
        platform,
        device_label: deviceLabel,
      },
    })
  },

  async unregisterDeviceToken(fcmToken) {
    await apiJson('/notifications/devices', {
      method: 'DELETE',
      skipLoading: true,
      json: {
        fcm_token: fcmToken,
      },
    })
  },
}
