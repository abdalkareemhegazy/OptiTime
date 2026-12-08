import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { auditLogsService } from '@/features/audit-logs/api/auditLogs.service'
import { useAuthStore } from '@/store/auth.store'

/**
 * How much of the audit trail an administrator has not seen yet.
 *
 * The trail had no notion of "new": it recorded everything and told nobody.
 * A mark is kept per account of the last entry that was looked at, and what
 * has arrived since is counted against it, so the sidebar can carry a number
 * and something worth interrupting for can raise a toast.
 *
 * The mark is per account and per browser — it says "what this person has
 * looked at here", which is exactly what a badge should mean.
 */
const STORAGE_PREFIX = 'optitime.audit-seen.'

export const useAuditAlertsStore = defineStore('auditAlerts', () => {
  const newCount = ref(0)
  const warnings = ref(0)
  const errors = ref(0)
  const latestAt = ref('')
  const lastSeenAt = ref('')
  const initialized = ref(false)

  /** Entries worth interrupting somebody for; the rest is the ordinary record. */
  const flagged = computed(() => warnings.value + errors.value)
  const hasNew = computed(() => newCount.value > 0)

  function storageKey() {
    const id = useAuthStore().user?.id
    return id ? `${STORAGE_PREFIX}${id}` : ''
  }

  function readMark() {
    const key = storageKey()
    if (!key) return ''
    try {
      return window.localStorage.getItem(key) ?? ''
    } catch {
      // Private browsing, or storage refused: the badge simply starts fresh.
      return ''
    }
  }

  function writeMark(value) {
    const key = storageKey()
    if (!key) return
    try {
      window.localStorage.setItem(key, value)
    } catch {
      // Not being able to remember is not a reason to fail anything.
    }
  }

  /**
   * Asks what has arrived since the mark.
   *
   * @returns {Promise<{ arrived: number, flagged: number }>} what is new since
   *   the previous call, so the caller can decide whether to say anything.
   */
  async function refresh() {
    try {
      const before = flagged.value
      const result = await auditLogsService.getNewCount(lastSeenAt.value)

      newCount.value = result.count
      warnings.value = result.warning
      errors.value = result.error
      latestAt.value = result.latestAt

      // With no mark at all there is nothing to measure against, so the first
      // look settles one quietly instead of announcing a backlog nobody asked
      // to be told about. A mark that already exists is a different matter:
      // whatever arrived while this person was away is exactly the news worth
      // giving them, first look or not.
      if (!initialized.value && !lastSeenAt.value) {
        initialized.value = true
        lastSeenAt.value = result.latestAt || new Date().toISOString()
        writeMark(lastSeenAt.value)
        newCount.value = 0
        warnings.value = 0
        errors.value = 0
        return { arrived: 0, flagged: 0 }
      }

      initialized.value = true
      return { arrived: newCount.value, flagged: Math.max(0, flagged.value - before) }
    } catch {
      // A failed check is not news; the badge keeps whatever it last knew.
      return { arrived: 0, flagged: 0 }
    }
  }

  /** The administrator has looked: the mark moves and the badge clears. */
  function markSeen() {
    lastSeenAt.value = latestAt.value || new Date().toISOString()
    writeMark(lastSeenAt.value)
    newCount.value = 0
    warnings.value = 0
    errors.value = 0
  }

  /** Called once the account is known, before the first refresh. */
  function start() {
    lastSeenAt.value = readMark()
    initialized.value = false
  }

  function reset() {
    newCount.value = 0
    warnings.value = 0
    errors.value = 0
    latestAt.value = ''
    lastSeenAt.value = ''
    initialized.value = false
  }

  return {
    newCount,
    warnings,
    errors,
    latestAt,
    lastSeenAt,
    initialized,
    flagged,
    hasNew,
    refresh,
    markSeen,
    start,
    reset,
  }
})
