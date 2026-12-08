import { useToast } from 'vue-toastification'
import i18n from '@/i18n'
import { notificationsService } from '@/features/notifications/api/notifications.service'
import {
  listenForegroundNotifications,
  requestFcmToken,
} from '@/features/notifications/lib/firebase.messaging'
import { presentNotification } from '@/features/notifications/lib/presentNotification'
import { useNotificationsStore } from '@/features/notifications/model/stores/notifications.store'
import { useAuthStore } from '@/store/auth.store'

const POLL_INTERVAL_MS = 8000

/**
 * Push data values arrive as strings, so nested objects (a lecture's session,
 * the request) come as JSON text. Without parsing, the presenter treated them
 * as missing and chose the wrong wording.
 */
function parseData(data) {
  const out = {}
  for (const [key, value] of Object.entries(data || {})) {
    if (typeof value === 'string' && /^\s*[[{]/.test(value)) {
      try {
        out[key] = JSON.parse(value)
        continue
      } catch {
        // Not JSON after all; keep the text.
      }
    }
    out[key] = value
  }
  return out
}

function mapFcmPayload(payload) {
  const data = parseData(payload?.data)
  return {
    id: data.notification_id || `fcm-${Date.now()}-${Math.random().toString(36).slice(2, 8)}`,
    title: data.title || payload?.notification?.title || '',
    message: data.body || payload?.notification?.body || '',
    type: data.notification_type || 'announcement',
    priority: data.priority || 'high',
    is_read: false,
    created_at: new Date().toISOString(),
    // Replaced by the server's copy on the next sync.
    source: 'push',
    payload: { ...data, route: data.route || data.link || '' },
  }
}

/** The backend sends English text, so toasts use the same localized title as the page. */
function localizedTitle(notification) {
  const { t, te, locale } = i18n.global
  return presentNotification(notification, { t, te, locale: locale.value }).title
}

let stopListening = null
let activeToken = null
let pollTimer = null
let onVisibility = null
let setupPromise = null
// A browser can hold an old and a new token for the same account for a while,
// so the same event may be pushed twice. Each id is announced once.
const announced = new Set()

function announceOnce(id) {
  if (announced.has(id)) return false
  announced.add(id)
  if (announced.size > 200) announced.delete(announced.values().next().value)
  return true
}

/**
 * Safe to call repeatedly: concurrent calls share one run. (Two overlapping
 * runs could each register a foreground listener, toasting every push twice.)
 */
export function setupNotificationsRealtime() {
  if (!setupPromise) {
    setupPromise = runSetup().finally(() => {
      setupPromise = null
    })
  }
  return setupPromise
}

async function runSetup() {
  const authStore = useAuthStore()
  if (!authStore.isAuthenticated) return
  const notificationsStore = useNotificationsStore()
  const toast = useToast()
  await notificationsStore.ensureInitialized()

  const token = await requestFcmToken()
  if (token && token !== activeToken) {
    try {
      await notificationsService.registerDeviceToken({
        fcmToken: token,
        platform: 'web',
        deviceLabel: navigator.userAgent.slice(0, 70),
      })
      activeToken = token
    } catch (error) {
      console.warn('[FCM] Failed to register token in backend', error)
    }
  } else if (!token) {
    console.warn('[FCM] Token not available; skipping backend registration')
  }

  if (!stopListening) {
    stopListening = await listenForegroundNotifications((payload) => {
      const notification = mapFcmPayload(payload)
      notificationsStore.pushRealtimeNotification(notification)
      if (announceOnce(notification.id)) toast.info(localizedTitle(notification))
    })
  }

  // Fallback for when FCM foreground delivery is delayed or unavailable. The
  // first page also carries the server's totals, which keeps badges accurate.
  const sync = async () => {
    try {
      const arrived = notificationsStore.syncHead(
        await notificationsService.getNotificationsPage({ page: 1 }),
      )
      // Announced here as well as on push, through the same guard, so a
      // browser receiving both never toasts the same thing twice.
      for (const notification of arrived) {
        if (announceOnce(notification.id)) toast.info(localizedTitle(notification))
      }
    } catch (error) {
      console.warn('[FCM] Polling fallback failed', error)
    }
  }

  if (!pollTimer) {
    pollTimer = setInterval(() => {
      // A tab nobody is looking at asks for nothing; it catches up when it is
      // looked at again, which is the moment the answer matters.
      if (typeof document !== 'undefined' && document.hidden) return
      sync()
    }, POLL_INTERVAL_MS)
  }

  if (!onVisibility && typeof document !== 'undefined') {
    onVisibility = () => {
      if (!document.hidden) sync()
    }
    document.addEventListener('visibilitychange', onVisibility)
  }
}

export async function teardownNotificationsRealtime() {
  if (typeof stopListening === 'function') {
    stopListening()
    stopListening = null
  }
  if (activeToken) {
    try {
      await notificationsService.unregisterDeviceToken(activeToken)
    } catch (error) {
      console.warn('[FCM] Failed to unregister token', error)
    }
    activeToken = null
  }
  if (pollTimer) {
    clearInterval(pollTimer)
    pollTimer = null
  }
  if (onVisibility && typeof document !== 'undefined') {
    document.removeEventListener('visibilitychange', onVisibility)
    onVisibility = null
  }
  announced.clear()
  // Signing out must not leave one account's notifications for the next.
  useNotificationsStore().reset()
}
