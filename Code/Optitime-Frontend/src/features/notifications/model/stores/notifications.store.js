import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { notificationsService } from '@/features/notifications/api/notifications.service'

function byNewest(a, b) {
  return new Date(b.created_at).getTime() - new Date(a.created_at).getTime()
}

function normalize(notification) {
  return {
    ...notification,
    payload:
      notification?.payload && typeof notification.payload === 'object' ? notification.payload : {},
    is_read: Boolean(notification?.is_read),
  }
}

export const useNotificationsStore = defineStore('notifications', () => {
  const notifications = ref([])
  const initialized = ref(false)
  const loading = ref(false)
  const loadError = ref(false)
  const loadingMore = ref(false)

  const page = ref(0)
  const lastPage = ref(1)
  // Totals reported by the server; they cover every page, not just the loaded ones.
  const serverTotal = ref(null)
  const serverUnread = ref(null)

  // Deleted in the UI but not yet on the server (the page offers Undo first).
  const pendingDeletes = new Set()
  let initPromise = null

  const loadedUnread = computed(() => notifications.value.filter((item) => !item.is_read).length)
  const unreadCount = computed(() => Math.max(0, serverUnread.value ?? loadedUnread.value))
  const notificationsCount = computed(() =>
    Math.max(notifications.value.length, serverTotal.value ?? notifications.value.length),
  )
  const readCount = computed(() => Math.max(0, notificationsCount.value - unreadCount.value))
  const hasMore = computed(() => page.value < lastPage.value)

  function adjust(counter, delta) {
    if (counter.value !== null) counter.value = Math.max(0, counter.value + delta)
  }

  function applyMeta(result) {
    lastPage.value = result.lastPage
    if (result.total !== null) serverTotal.value = Math.max(0, result.total - pendingDeletes.size)
    if (result.unreadCount !== null) serverUnread.value = result.unreadCount
  }

  /**
   * Merges server rows into the list: new ones are added, known ones refreshed.
   * Leaves the list untouched when nothing changed, since polling runs every few seconds.
   */
  function mergeRows(rows) {
    const byId = new Map(notifications.value.map((item) => [item.id, item]))
    let changed = false
    for (const row of rows) {
      if (!row?.id || pendingDeletes.has(row.id)) continue
      const incoming = normalize(row)
      const current = byId.get(row.id)
      // Reads are one-way here; never flip back to unread while a request is in flight.
      const isRead = Boolean(current?.is_read || incoming.is_read)
      // Items that arrived by push are provisional: always take the server's copy.
      if (
        current &&
        current.source !== 'push' &&
        current.is_read === isRead &&
        current.title === incoming.title
      )
        continue
      byId.set(row.id, { ...current, ...incoming, is_read: isRead, source: 'server' })
      changed = true
    }
    if (changed) notifications.value = [...byId.values()].sort(byNewest)
  }

  async function refresh() {
    loading.value = !initialized.value
    loadError.value = false
    try {
      const result = await notificationsService.getNotificationsPage({ page: 1 })
      mergeRows(result.items)
      page.value = Math.max(page.value, 1)
      applyMeta(result)
      initialized.value = true
      return true
    } catch {
      loadError.value = true
      return false
    } finally {
      loading.value = false
    }
  }

  function ensureInitialized() {
    if (initialized.value) return Promise.resolve(true)
    // The shell, the top bar and the page all ask at start-up; share one request.
    if (!initPromise) initPromise = refresh().finally(() => (initPromise = null))
    return initPromise
  }

  async function loadMore() {
    if (loadingMore.value || !hasMore.value) return false
    loadingMore.value = true
    try {
      const result = await notificationsService.getNotificationsPage({ page: page.value + 1 })
      mergeRows(result.items)
      page.value = result.currentPage
      applyMeta(result)
      return true
    } catch {
      return false
    } finally {
      loadingMore.value = false
    }
  }

  /**
   * Called by the polling fallback with a fresh first page.
   *
   * Returns the rows nobody had seen before, so the caller can announce them.
   * The first sync of a session announces nothing: everything is new to an
   * empty list, and signing in should not toast the whole backlog.
   */
  function syncHead(result) {
    const first = !initialized.value
    const known = new Set(notifications.value.map((item) => item.id))

    mergeRows(result.items)
    applyMeta(result)
    if (page.value < 1) page.value = 1
    initialized.value = true

    if (first) return []
    return result.items.filter((row) => row?.id && !known.has(row.id) && !row.is_read)
  }

  function setRead(notificationId, isRead) {
    notifications.value = notifications.value.map((item) =>
      item.id === notificationId
        ? { ...item, is_read: isRead, read_at: isRead ? new Date().toISOString() : null }
        : item,
    )
  }

  async function markNotificationAsRead(notificationId) {
    const item = notifications.value.find((row) => row.id === notificationId)
    if (!item || item.is_read) return true
    setRead(notificationId, true)
    adjust(serverUnread, -1)
    try {
      await notificationsService.markAsRead(notificationId)
      return true
    } catch {
      setRead(notificationId, false)
      adjust(serverUnread, 1)
      return false
    }
  }

  async function markAllNotificationsAsRead() {
    const previous = notifications.value
    const previousUnread = serverUnread.value
    const now = new Date().toISOString()
    // Update what is loaded in place, rather than replacing it with page one.
    notifications.value = previous.map((item) =>
      item.is_read ? item : { ...item, is_read: true, read_at: now },
    )
    serverUnread.value = 0
    try {
      await notificationsService.markAllAsRead()
      return true
    } catch {
      notifications.value = previous
      serverUnread.value = previousUnread
      return false
    }
  }

  /** Step one of a delete: hide it and adjust totals. Returns what `restoreLocally` needs. */
  function removeLocally(notificationId) {
    const index = notifications.value.findIndex((item) => item.id === notificationId)
    if (index < 0) return null
    const item = notifications.value[index]
    notifications.value = notifications.value.filter((row) => row.id !== notificationId)
    pendingDeletes.add(notificationId)
    adjust(serverTotal, -1)
    if (!item.is_read) adjust(serverUnread, -1)
    return item
  }

  function restoreLocally(item) {
    if (!item?.id) return
    pendingDeletes.delete(item.id)
    notifications.value = [...notifications.value, item].sort(byNewest)
    adjust(serverTotal, 1)
    if (!item.is_read) adjust(serverUnread, 1)
  }

  /** Step two: tell the server. Restores the item if that fails. */
  async function commitDelete(item) {
    try {
      await notificationsService.deleteNotification(item.id)
      pendingDeletes.delete(item.id)
      return true
    } catch {
      restoreLocally(item)
      return false
    }
  }

  async function deleteNotification(notificationId) {
    const item = removeLocally(notificationId)
    return item ? commitDelete(item) : false
  }

  /** Adds a pushed notification. Returns false when it is already listed. */
  function pushRealtimeNotification(notification) {
    if (!notification?.id || pendingDeletes.has(notification.id)) return false
    // Polling may have fetched it first; the server's copy is the one to keep.
    if (notifications.value.some((item) => item.id === notification.id)) return false
    notifications.value = [normalize(notification), ...notifications.value].sort(byNewest)
    adjust(serverTotal, 1)
    if (!notification.is_read) adjust(serverUnread, 1)
    return true
  }

  /** Clears everything so the next account never sees the previous one's data. */
  function reset() {
    notifications.value = []
    initialized.value = false
    loading.value = false
    loadError.value = false
    loadingMore.value = false
    page.value = 0
    lastPage.value = 1
    serverTotal.value = null
    serverUnread.value = null
    pendingDeletes.clear()
    initPromise = null
  }

  return {
    notifications,
    initialized,
    loading,
    loadError,
    loadingMore,
    hasMore,
    notificationsCount,
    unreadCount,
    readCount,
    ensureInitialized,
    refresh,
    loadMore,
    syncHead,
    markNotificationAsRead,
    markAllNotificationsAsRead,
    removeLocally,
    restoreLocally,
    commitDelete,
    deleteNotification,
    pushRealtimeNotification,
    reset,
  }
})
