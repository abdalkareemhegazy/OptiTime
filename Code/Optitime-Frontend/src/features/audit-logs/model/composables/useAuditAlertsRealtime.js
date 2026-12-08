import { useToast } from 'vue-toastification'
import i18n from '@/i18n'
import { useAuditAlertsStore } from '@/features/audit-logs/model/stores/auditAlerts.store'
import { useAuthStore } from '@/store/auth.store'

/**
 * Watches the audit trail for anything the administrator should notice.
 *
 * Built the same way as the notifications watcher next door: one timer, no
 * work while the tab is hidden, a catch-up the moment it is looked at again.
 *
 * Only warnings and errors raise a toast. Every ordinary entry is somebody
 * doing their job — often the reader themselves — and announcing those would
 * teach people to ignore the toasts that matter.
 */
const POLL_INTERVAL_MS = 30000

let pollTimer = null
let onVisibility = null
let setupPromise = null

export function setupAuditAlerts() {
  if (!setupPromise) {
    setupPromise = runSetup().finally(() => {
      setupPromise = null
    })
  }
  return setupPromise
}

async function runSetup() {
  const authStore = useAuthStore()
  // Only somebody who may read the trail is told about it.
  if (!authStore.isAuthenticated || !authStore.hasPermission('audit_logs.view')) return

  const store = useAuditAlertsStore()
  const toast = useToast()
  const { t } = i18n.global

  store.start()

  const check = async () => {
    const { flagged } = await store.refresh()
    if (flagged > 0) {
      toast.warning(t('pages.auditLogs.alerts.flagged', { count: flagged }))
    }
  }

  // The first pass settles the mark without announcing anything.
  await check()

  if (!pollTimer) {
    pollTimer = setInterval(() => {
      if (typeof document !== 'undefined' && document.hidden) return
      check()
    }, POLL_INTERVAL_MS)
  }

  if (!onVisibility && typeof document !== 'undefined') {
    onVisibility = () => {
      if (!document.hidden) check()
    }
    document.addEventListener('visibilitychange', onVisibility)
  }
}

export function teardownAuditAlerts() {
  if (pollTimer) {
    clearInterval(pollTimer)
    pollTimer = null
  }
  if (onVisibility && typeof document !== 'undefined') {
    document.removeEventListener('visibilitychange', onVisibility)
    onVisibility = null
  }
  // Signing out must not leave one account's mark for the next.
  useAuditAlertsStore().reset()
}
