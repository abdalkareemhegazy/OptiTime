import { storeToRefs } from 'pinia'
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  MODULES,
  actorInitials,
  actorName,
  auditSentence,
  changedFields,
  detailPairs,
  emptyFilters,
  entityLabel,
  filtersAreEmpty,
  groupByDay,
} from '@/features/audit-logs/lib/auditCatalogue'
import { useAuditAlertsStore } from '@/features/audit-logs/model/stores/auditAlerts.store'
import { useAuditLogsStore } from '@/features/audit-logs/model/stores/auditLogs.store'
import { useAuthStore } from '@/store/auth.store'

const SEARCH_DELAY = 300

export function useAuditLogsPage() {
  const store = useAuditLogsStore()
  const authStore = useAuthStore()
  const { t, te, locale } = useI18n()

  const can = {
    view: computed(() => authStore.hasPermission('audit_logs.view')),
  }

  const alerts = useAuditAlertsStore()

  if (can.view.value) {
    store.ensureInitialized()
    // Looking at the trail is what clears its badge.
    alerts.markSeen()
  }

  const { rows, modules, actors, summary, meta, initialized, loading, loadError } =
    storeToRefs(store)

  const filters = ref(emptyFilters())
  /** The entry whose detail is open, if any. */
  const openEntry = ref(null)

  const isFiltered = computed(() => !filtersAreEmpty(filters.value))

  /* ---- Asking the server ------------------------------------------------------ */

  let searchTimer = 0

  // Every filter but the search box asks at once; typing waits a moment.
  watch(
    () => [
      filters.value.eventType,
      filters.value.module,
      filters.value.actorId,
      filters.value.from,
      filters.value.to,
    ],
    () => apply(),
  )

  watch(
    () => filters.value.search,
    () => {
      window.clearTimeout(searchTimer)
      searchTimer = window.setTimeout(apply, SEARCH_DELAY)
    },
  )

  onBeforeUnmount(() => window.clearTimeout(searchTimer))

  function apply() {
    store.load({ page: 1, ...filters.value })
  }

  function setFilter(name, value) {
    filters.value = { ...filters.value, [name]: value }
  }

  function clearFilters() {
    filters.value = emptyFilters()
  }

  function setPage(page) {
    store.load({ page })
    openEntry.value = null
  }

  function setPerPage(perPage) {
    store.load({ page: 1, perPage })
  }

  /* ---- Reading it ------------------------------------------------------------- */

  /** The rows of this page, split into the days they happened on. */
  const days = computed(() => groupByDay(rows.value))

  const moduleOptions = computed(() => {
    // Whatever the trail holds, in the catalogue's order, plus anything newer
    // than this build of the page.
    const present = new Set(modules.value)
    const known = MODULES.filter((key) => present.has(key))
    const extra = modules.value.filter((key) => !MODULES.includes(key))
    return [...known, ...extra]
  })

  const actorOptions = computed(() => actors.value)

  const firstRow = computed(() =>
    meta.value.total === 0 ? 0 : (meta.value.page - 1) * meta.value.perPage + 1,
  )
  const lastRow = computed(() => Math.min(meta.value.page * meta.value.perPage, meta.value.total))

  const isEmpty = computed(() => initialized.value && !loading.value && rows.value.length === 0)

  /** The sentence, the actor and the detail of one row, ready to show. */
  function sentenceFor(row) {
    return auditSentence(row, t, te)
  }

  function entityFor(row) {
    return entityLabel(row, t, te)
  }

  function nameFor(row) {
    return actorName(row, t)
  }

  function initialsFor(row) {
    return actorInitials(row)
  }

  function roleFor(row) {
    if (!row.actor) return ''
    return locale.value === 'ar'
      ? row.actor.roleNameAr || row.actor.roleNameEn || row.actor.roleCode
      : row.actor.roleNameEn || row.actor.roleNameAr || row.actor.roleCode
  }

  /** The clock time of an entry, in the reader's language. */
  function timeFor(row) {
    const date = new Date(row.createdAt)
    if (Number.isNaN(date.getTime())) return ''
    return date.toLocaleTimeString(locale.value === 'ar' ? 'ar-SY' : 'en-US', {
      hour: '2-digit',
      minute: '2-digit',
    })
  }

  /** A whole day's heading: today and yesterday are named, the rest dated. */
  function dayLabel(day) {
    const date = new Date(`${day}T00:00:00`)
    if (Number.isNaN(date.getTime())) return day

    const today = new Date()
    const startOfToday = new Date(today.getFullYear(), today.getMonth(), today.getDate())
    const dayStart = new Date(date.getFullYear(), date.getMonth(), date.getDate())
    const distance = Math.round((startOfToday - dayStart) / 86400000)
    if (distance === 0) return t('pages.auditLogs.days.today')
    if (distance === 1) return t('pages.auditLogs.days.yesterday')

    return date.toLocaleDateString(locale.value === 'ar' ? 'ar-SY' : 'en-US', {
      weekday: 'long',
      year: 'numeric',
      month: 'long',
      day: 'numeric',
    })
  }

  function openDetail(row) {
    openEntry.value = openEntry.value?.id === row.id ? null : row
  }

  function closeDetail() {
    openEntry.value = null
  }

  /** What the open entry saved, and what it changed, as label/value pairs. */
  const openDetailPairs = computed(() => detailPairs(openEntry.value?.metadata))
  const openChangedFields = computed(() => (openEntry.value ? changedFields(openEntry.value) : []))

  return {
    rows,
    days,
    summary,
    meta,
    initialized,
    loading,
    loadError,
    isEmpty,
    isFiltered,
    filters,
    moduleOptions,
    actorOptions,
    firstRow,
    lastRow,
    can,
    openEntry,
    openDetailPairs,
    openChangedFields,
    refresh: store.refresh,
    setFilter,
    clearFilters,
    setPage,
    setPerPage,
    sentenceFor,
    entityFor,
    nameFor,
    initialsFor,
    roleFor,
    timeFor,
    dayLabel,
    openDetail,
    closeDetail,
  }
}
