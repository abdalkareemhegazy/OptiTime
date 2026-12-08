import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { auditLogsService } from '@/features/audit-logs/api/auditLogs.service'
import { DEFAULT_PER_PAGE, emptyFilters } from '@/features/audit-logs/lib/auditCatalogue'

export const useAuditLogsStore = defineStore('auditLogs', () => {
  const rows = ref([])
  const modules = ref([])
  const actors = ref([])
  const summary = ref({ total: 0, success: 0, info: 0, warning: 0, error: 0, today: 0, actors: 0 })
  const meta = ref({ page: 1, pages: 1, perPage: DEFAULT_PER_PAGE, total: 0 })

  const initialized = ref(false)
  const loading = ref(false)
  const loadError = ref(false)

  /** What the page is showing right now; the filters live here, not in the UI. */
  const query = ref({ page: 1, perPage: DEFAULT_PER_PAGE, ...emptyFilters() })
  let inFlight = 0

  const logsCount = computed(() => summary.value.total)
  const successCount = computed(() => summary.value.success)
  const warningCount = computed(() => summary.value.warning)
  const errorCount = computed(() => summary.value.error)

  /** Loads one page; a slower answer never overwrites a newer one. */
  async function load(next = {}) {
    query.value = { ...query.value, ...next }
    const ticket = ++inFlight
    loading.value = true
    loadError.value = false
    try {
      const result = await auditLogsService.getAuditLogs(query.value)
      if (ticket !== inFlight) return true
      rows.value = result.rows
      meta.value = result.meta
      summary.value = result.summary
      // The module list covers the whole trail, so filtering never removes the
      // option that is currently chosen.
      if (result.modules.length || !modules.value.length) modules.value = result.modules
      actors.value = result.actors
      initialized.value = true
      return true
    } catch {
      if (ticket === inFlight) {
        loadError.value = true
        // A failed page is not shown as an empty trail, which reads as "nothing
        // ever happened" rather than "this could not be loaded".
        rows.value = []
      }
      return false
    } finally {
      if (ticket === inFlight) loading.value = false
    }
  }

  function ensureInitialized() {
    if (initialized.value || loading.value) return Promise.resolve(true)
    return load()
  }

  function refresh() {
    return load({ page: query.value.page })
  }

  return {
    rows,
    // The page used to call these logs; kept so nothing else has to change.
    logs: rows,
    modules,
    actors,
    summary,
    meta,
    query,
    initialized,
    loading,
    loadError,
    logsCount,
    successCount,
    warningCount,
    errorCount,
    load,
    ensureInitialized,
    refresh,
  }
})
