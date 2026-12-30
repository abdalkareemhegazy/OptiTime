import { computed, onMounted, reactive, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { useToast } from 'vue-toastification'
import { useReading } from '@/api/useFresh'
import { describeApiError } from '@/lib/apiErrors'
import { useSettled } from '@/lib/useSettled'
import { substitutionsService } from '@/features/substitutions/api/substitutions.service'

const KEY = 'pages.substitutes'

/** The lists the page offers: waiting (not confirmed yet), each state, and everything. */
const STATES = ['open', 'needed', 'proposed', 'confirmed', 'cancelled', 'all']

/**
 * The substitutes page (Phase 6, step 9, part 3): the lectures of teachers
 * away, by date, with where each stands; and, for one lecture, the teachers
 * who could stand in, best first, with proposing, confirming and taking back.
 * `?leave=` narrows it to one leave; `?session=` opens one lecture.
 */
export function useSubstitutesPage() {
  const { t } = useI18n()
  const route = useRoute()
  const router = useRouter()
  const toast = useToast()

  const filters = reactive({
    state: STATES.includes(`${route.query.state || ''}`) ? `${route.query.state}` : 'open',
    search: '',
    leave: `${route.query.leave || ''}`,
  })

  const search = useSettled(() => filters.search)
  const asked = computed(() => ({
    state: filters.state,
    search: search.value,
    leave_id: filters.leave,
  }))
  const { data, loading, failed, error, reload } = useReading(
    (get) => substitutionsService.list(asked.value, get),
    { of: () => Object.values(asked.value).join(' '), hold: true },
  )
  const loadError = computed(() => (failed.value ? describeApiError(error.value) : ''))

  const rows = computed(() => data.value?.substitutions ?? [])
  const counts = computed(() => data.value?.counts ?? {})
  const canManage = computed(() => Boolean(data.value?.can_manage))
  /** The rows by date, soonest first (latest first for the ended ones). */
  const days = computed(() => {
    const out = new Map()
    for (const row of rows.value) {
      const date = row.sitting?.date ?? ''
      if (!out.has(date)) out.set(date, [])
      out.get(date).push(row)
    }
    return [...out.entries()].map(([date, items]) => ({ date, items }))
  })
  const leaveRow = computed(() =>
    filters.leave ? rows.value.find((row) => row.leave?.id === filters.leave) : null,
  )

  watch(
    () => [filters.state, filters.leave],
    () => {
      const query = { ...route.query, state: filters.state === 'open' ? undefined : filters.state }
      query.leave = filters.leave || undefined
      router.replace({ query }).catch(() => {})
    },
  )

  /* ---- One lecture: the teachers who could stand in ----------------------------------------------- */

  const panel = reactive({
    open: false,
    sessionId: '',
    loading: false,
    error: '',
    data: null,
    /** The candidate or action being sent, to show it busy. */
    busy: '',
    /** What stood in the way of the last proposal (a teacher busy then, say). */
    problems: [],
  })

  async function loadPanel() {
    if (!panel.sessionId) return
    panel.loading = true
    panel.error = ''
    try {
      panel.data = await substitutionsService.candidates(panel.sessionId)
    } catch (error) {
      panel.error = describeApiError(error)
    } finally {
      panel.loading = false
    }
  }

  function openPanel(sessionId) {
    panel.open = true
    panel.sessionId = `${sessionId}`
    panel.data = null
    panel.problems = []
    router.replace({ query: { ...route.query, session: panel.sessionId } }).catch(() => {})
    loadPanel()
  }

  function closePanel() {
    panel.open = false
    panel.problems = []
    router.replace({ query: { ...route.query, session: undefined } }).catch(() => {})
  }

  async function act(busy, send, done) {
    panel.busy = busy
    panel.problems = []
    try {
      await send()
      toast.success(done)
      await Promise.all([loadPanel(), reload()])
      return true
    } catch (error) {
      panel.problems = error?.data?.details?.problems ?? []
      toast.error(describeApiError(error))
      return false
    } finally {
      panel.busy = ''
    }
  }

  /** Proposes a teacher (and confirms at once when asked); opens the lecture's need first when it has none. */
  function propose(teacherId, confirm = false) {
    const standing = panel.data?.substitution
    return act(
      `${teacherId}:${confirm ? 'confirm' : 'propose'}`,
      () =>
        standing
          ? substitutionsService.propose(standing.id, { substituteId: teacherId, confirm })
          : substitutionsService.open({
              sessionId: panel.sessionId,
              substituteId: teacherId,
              confirm,
            }),
      t(`${KEY}.toasts.${confirm ? 'confirmed' : 'proposed'}`),
    )
  }

  function confirmProposed() {
    const standing = panel.data?.substitution
    if (!standing) return Promise.resolve(false)
    return act(
      'confirm',
      () => substitutionsService.confirm(standing.id),
      t(`${KEY}.toasts.confirmed`),
    )
  }

  function withdraw(note = '') {
    const standing = panel.data?.substitution
    if (!standing) return Promise.resolve(false)
    return act(
      'withdraw',
      () => substitutionsService.withdraw(standing.id, note),
      t(`${KEY}.toasts.withdrawn`),
    )
  }

  /** Marks the lecture as needing a substitute, to arrange later. */
  function markNeeded(reason = '') {
    return act(
      'open',
      () => substitutionsService.open({ sessionId: panel.sessionId, reason }),
      t(`${KEY}.toasts.opened`),
    )
  }

  onMounted(() => {
    const session = `${route.query.session || ''}`
    if (/^[0-9a-f-]{36}$/i.test(session)) openPanel(session)
  })

  return {
    KEY,
    STATES,
    loading,
    loadError,
    data,
    filters,
    rows,
    days,
    counts,
    canManage,
    leaveRow,
    reload,
    panel,
    openPanel,
    closePanel,
    propose,
    confirmProposed,
    withdraw,
    markNeeded,
  }
}
