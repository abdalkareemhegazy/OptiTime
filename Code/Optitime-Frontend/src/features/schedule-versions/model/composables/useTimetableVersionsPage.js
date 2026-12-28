import { computed, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { useToast } from 'vue-toastification'
import { keptFirst } from '@/api/fresh'
import { scheduleVersionsService } from '@/features/schedule-versions/api/scheduleVersions.service'
import {
  actionError,
  KEY,
  loadErrorKey,
  versionTitle,
} from '@/features/schedule-versions/lib/versions'
import { useVersionComments } from '@/features/schedule-versions/model/composables/useVersionComments'
import { useVersionConflicts } from '@/features/schedule-versions/model/composables/useVersionConflicts'
import { useVersionDecisions } from '@/features/schedule-versions/model/composables/useVersionDecisions'
import { useTermPage } from '@/lib/useTermPage'
import { useAuthStore } from '@/store/auth.store'
import { localName } from '@/lib/names'

/** Which statuses each of the page's filters keeps. */
const FILTER_STATUSES = {
  all: null,
  working: ['draft', 'returned'],
  waiting: ['submitted', 'approved'],
  published: ['published'],
  archived: ['archived'],
}

export const VERSION_FILTERS = Object.keys(FILTER_STATUSES)

/**
 * A term's timetable versions (Phase 6, step 5): every version by scope (the
 * whole institution, then each faculty), what is in force, the steps taken
 * on each, a version's details, checklist, comments and history in a side
 * panel, a new version or a copy, and two versions compared.
 */
export function useTimetableVersionsPage() {
  const authStore = useAuthStore()
  const route = useRoute()
  const router = useRouter()
  const { t } = useI18n()
  const toast = useToast()

  const { data, loading, turning, failed, error, reload, onceShown, ...termPage } = useTermPage(
    (semesterId, get) => scheduleVersionsService.overview(semesterId, get),
  )
  const loadError = computed(() => (failed.value ? loadErrorKey(error.value) : ''))
  const filter = ref('all')

  const term = computed(() => data.value?.term ?? null)
  const terms = computed(() => data.value?.terms ?? [])
  const versions = computed(() => data.value?.versions ?? [])
  const closed = computed(() => term.value?.status === 'closed')
  /** The term shown: the board builds any term's timetable now (Phase 6, step 6), this one included. */
  const boardTermId = computed(() => `${term.value?.id ?? ''}`)
  const currentUserId = computed(() => String(authStore.user?.id ?? ''))

  const can = computed(() => ({
    create: Boolean(data.value?.can?.create) && authStore.hasPermission('schedules.create'),
    review: Boolean(data.value?.can?.review),
    build: authStore.hasPermission('schedules.update'),
    check:
      authStore.hasPermission('schedules.update') || authStore.hasPermission('schedules.review'),
    whole: authStore.holdsEverywhere('schedules.create'),
  }))

  /** The whole institution's version is the one in force: the term is not published faculty by faculty. */
  const wholeInForce = computed(() => versions.value.some((item) => !item.faculty && item.in_force))

  const stats = computed(() => {
    const list = versions.value
    const count = (statuses) => list.filter((item) => statuses.includes(item.status)).length
    return {
      versions: list.length,
      drafts: count(['draft', 'returned']),
      waiting: count(['submitted', 'approved']),
      inForce: list.filter((item) => item.in_force).length,
      comments: list.reduce((sum, item) => sum + (Number(item.open_comments) || 0), 0),
    }
  })

  const filterCounts = computed(() => {
    const out = {}
    for (const [key, statuses] of Object.entries(FILTER_STATUSES)) {
      out[key] = statuses
        ? versions.value.filter((item) => statuses.includes(item.status)).length
        : versions.value.length
    }
    return out
  })

  /**
   * The versions by scope: the whole institution first, then each faculty;
   * a scope the person can make versions for is listed even while empty.
   */
  const groups = computed(() => {
    const statuses = FILTER_STATUSES[filter.value]
    const shown = statuses
      ? versions.value.filter((item) => statuses.includes(item.status))
      : versions.value
    const byScope = new Map()
    const ensure = (key, faculty) => {
      if (!byScope.has(key)) byScope.set(key, { key, faculty, versions: [], inForce: null })
      return byScope.get(key)
    }
    if (can.value.create && can.value.whole) ensure('whole', null)
    // With the whole institution's version in force, a faculty's own is not
    // published over it: its scope is listed only when it already has versions.
    if (!wholeInForce.value) {
      for (const faculty of data.value?.faculties ?? []) {
        if (can.value.create) ensure(faculty.id, faculty)
      }
    }
    for (const version of versions.value) {
      const group = ensure(version.faculty?.id ?? 'whole', version.faculty ?? null)
      if (version.in_force) group.inForce = version
    }
    for (const version of shown) byScope.get(version.faculty?.id ?? 'whole').versions.push(version)

    const list = [...byScope.values()]
    list.sort((a, b) => {
      if (!a.faculty) return -1
      if (!b.faculty) return 1
      return String(a.faculty.code ?? '').localeCompare(String(b.faculty.code ?? ''))
    })
    return list
      .filter((group) => group.versions.length || filter.value === 'all')
      .map((group) => ({
        ...group,
        label: group.faculty ? localName(group.faculty) : t(`${KEY}.wholeInstitution`),
      }))
  })

  const shownCount = computed(() =>
    groups.value.reduce((sum, group) => sum + group.versions.length, 0),
  )

  onceShown(() => openPanel(String(route.query.version ?? '')))

  function switchTerm(id) {
    closePanel()
    cancelCompare()
    filter.value = 'all'
    termPage.switchTerm(id)
  }

  /** The list again, and the open version with it, after something changed. */
  async function refresh() {
    await reload()
    if (panel.open && panel.id) await loadPanel(panel.id)
  }

  /* ---- One version in the side panel ------------------------------------------------- */

  const panel = reactive({
    open: false,
    id: '',
    version: null,
    loading: false,
    error: '',
    tab: 'overview',
    history: [],
    historyLoading: false,
    busy: '',
  })

  const comments = useVersionComments(() => panel.id, {
    onChange(delta) {
      if (panel.version) {
        panel.version = {
          ...panel.version,
          open_comments: Math.max(0, (panel.version.open_comments || 0) + delta),
        }
      }
      patchListed(panel.id, (item) => ({
        ...item,
        open_comments: Math.max(0, (item.open_comments || 0) + delta),
      }))
    },
  })

  // Its quality and conflicts (step 8): the card and the panel follow what they now say.
  const conflicts = useVersionConflicts(() => panel.id, {
    onChange(fields) {
      if (panel.version) panel.version = { ...panel.version, ...fields }
      patchListed(panel.id, (item) => ({ ...item, ...fields }))
    },
  })

  function patchListed(id, change) {
    if (!data.value?.versions) return
    data.value = {
      ...data.value,
      versions: data.value.versions.map((item) => (item.id === id ? change(item) : item)),
    }
  }

  async function loadPanel(id) {
    panel.loading = true
    panel.error = ''
    try {
      await keptFirst(
        (get) => scheduleVersionsService.show(id, get),
        (version) => {
          if (panel.id === id) panel.version = version
        },
      )
      return true
    } catch (error) {
      panel.error = loadErrorKey(error)
      return false
    } finally {
      panel.loading = false
    }
  }

  async function openPanel(id, tab = 'overview') {
    if (!id) return
    panel.open = true
    panel.id = id
    panel.tab = tab
    panel.version = versions.value.find((item) => item.id === id) ?? null
    panel.history = []
    comments.reset()
    conflicts.reset()
    if (route.query.version !== id) router.replace({ query: { ...route.query, version: id } })
    await loadPanel(id)
    if (tab !== 'overview') setTab(tab)
  }

  function closePanel() {
    panel.open = false
    if (route.query.version) {
      const query = { ...route.query }
      delete query.version
      router.replace({ query })
    }
  }

  async function setTab(tab) {
    panel.tab = tab
    if (tab === 'history') await loadHistory()
    if (tab === 'comments') await comments.load()
    if (tab === 'quality') await conflicts.load()
  }

  async function loadHistory() {
    if (!panel.id) return
    panel.historyLoading = true
    try {
      panel.history = await scheduleVersionsService.history(panel.id)
    } catch (error) {
      toast.error(actionError(error, 'history'))
    } finally {
      panel.historyLoading = false
    }
  }

  async function runCheck() {
    if (!panel.id || panel.busy) return
    panel.busy = 'check'
    try {
      const { checklist, version } = await scheduleVersionsService.check(panel.id)
      panel.version = version
      patchListed(panel.id, (item) => ({
        ...item,
        check_ok: checklist.ok,
        hard_conflicts_count: checklist.hard_conflicts ?? item.hard_conflicts_count,
      }))
      toast[checklist.ok ? 'success' : 'warning'](
        t(`${KEY}.toasts.${checklist.ok ? 'checkedOk' : 'checkedBad'}`),
      )
      // The check made the version's conflicts again: the quality tab reads them anew.
      conflicts.reset()
      if (panel.tab === 'quality') conflicts.load()
    } catch (error) {
      toast.error(actionError(error, 'check'))
    } finally {
      panel.busy = ''
    }
  }

  /* ---- Making, copying, renaming and deleting ---------------------------------------- */

  const creating = reactive({ open: false, busy: false, error: '', start: {} })

  function askCreate(start = {}) {
    Object.assign(creating, { open: true, busy: false, error: '', start })
  }

  async function create(fields) {
    if (!term.value || creating.busy) return
    creating.busy = true
    creating.error = ''
    try {
      const version = await scheduleVersionsService.create({
        semester_id: term.value.id,
        ...fields,
      })
      creating.open = false
      toast.success(
        t(`${KEY}.toasts.${fields.clone_from_id ? 'cloned' : 'created'}`, {
          name: versionTitle(version),
        }),
      )
      await reload()
      openPanel(version.id)
    } catch (error) {
      creating.error = actionError(error, 'create')
    } finally {
      creating.busy = false
    }
  }

  const renaming = reactive({ open: false, busy: false, error: '' })

  async function rename(fields) {
    if (!panel.version || renaming.busy) return
    renaming.busy = true
    renaming.error = ''
    try {
      panel.version = await scheduleVersionsService.update(panel.version.id, {
        ...fields,
        lock_version: panel.version.lock_version,
      })
      renaming.open = false
      toast.success(t(`${KEY}.toasts.renamed`))
      patchListed(panel.version.id, (item) => ({
        ...item,
        name: panel.version.name,
        notes: panel.version.notes,
        lock_version: panel.version.lock_version,
      }))
    } catch (error) {
      renaming.error = actionError(error, 'rename')
    } finally {
      renaming.busy = false
    }
  }

  const deleting = reactive({ open: false, busy: false })

  async function remove() {
    if (!panel.version || deleting.busy) return
    deleting.busy = true
    try {
      await scheduleVersionsService.remove(panel.version.id)
      deleting.open = false
      toast.success(t(`${KEY}.toasts.deleted`))
      closePanel()
      await reload()
    } catch (error) {
      toast.error(actionError(error, 'delete'))
    } finally {
      deleting.busy = false
    }
  }

  /* ---- The workflow -------------------------------------------------------------------- */

  const decisions = useVersionDecisions({
    async onDone() {
      await refresh()
    },
  })

  /** A step asked for from the panel's foot. */
  function act(id) {
    const version = panel.version
    if (!version) return
    if (['submit', 'withdraw', 'return', 'approve', 'publish'].includes(id)) {
      decisions.ask(id, version)
    } else if (id === 'clone') {
      askCreate({ fromId: version.id })
    } else if (id === 'rename') {
      Object.assign(renaming, { open: true, busy: false, error: '' })
    } else if (id === 'delete') {
      deleting.open = true
    }
  }

  /* ---- Two versions side by side ------------------------------------------------------ */

  const compareMode = ref(false)
  const picked = ref([])
  const comparison = reactive({ open: false, loading: false, error: '', result: null })

  function startCompare() {
    compareMode.value = true
    picked.value = []
  }

  function cancelCompare() {
    compareMode.value = false
    picked.value = []
  }

  function pick(version) {
    const at = picked.value.indexOf(version.id)
    if (at >= 0) picked.value = picked.value.filter((id) => id !== version.id)
    else picked.value = [...picked.value, version.id].slice(-2)
  }

  const pickedVersions = computed(() =>
    picked.value.map((id) => versions.value.find((item) => item.id === id)).filter(Boolean),
  )

  async function runCompare(a = picked.value[0], b = picked.value[1]) {
    if (!a || !b) return
    comparison.open = true
    comparison.loading = true
    comparison.error = ''
    try {
      comparison.result = await scheduleVersionsService.compare(a, b)
    } catch (error) {
      comparison.result = null
      comparison.error = actionError(error, 'compare')
    } finally {
      comparison.loading = false
    }
  }

  function swapCompare() {
    const result = comparison.result
    if (!result?.a || !result?.b) return
    runCompare(result.b.id, result.a.id)
  }

  return {
    KEY,
    loading,
    turning,
    loadError,
    data,
    term,
    terms,
    closed,
    boardTermId,
    versions,
    wholeInForce,
    can,
    stats,
    filter,
    filterCounts,
    groups,
    shownCount,
    currentUserId,
    reload,
    switchTerm,
    panel,
    openPanel,
    closePanel,
    setTab,
    loadPanel,
    runCheck,
    comments,
    conflicts,
    creating,
    askCreate,
    create,
    renaming,
    rename,
    deleting,
    remove,
    decisions,
    act,
    compareMode,
    picked,
    pickedVersions,
    startCompare,
    cancelCompare,
    pick,
    comparison,
    runCompare,
    swapCompare,
  }
}
