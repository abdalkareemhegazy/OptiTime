import { computed, onMounted, reactive, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { useToast } from 'vue-toastification'
import { useReading } from '@/api/useFresh'
import { countKey } from '@/lib/countKey'
import { describeApiError } from '@/lib/apiErrors'
import { useSettled } from '@/lib/useSettled'
import { leavesService } from '@/features/leaves/api/leaves.service'
import { KEY } from '@/features/leaves/lib/leaves'

/** The lists a manager can look through: waiting for a decision first. */
const STATUSES = ['pending_manager', 'approved', 'rejected', 'cancelled', 'all']

/**
 * The leave of one's teachers (Phase 6, step 9, part 3): a head sees their
 * department's, a dean their faculty's; each opened with its lectures and
 * approved (its lectures then wait for substitutes), refused with a reason,
 * or withdrawn. `?request=` opens one, as the notification links to it.
 */
export function useTeamLeavesPage() {
  const { t } = useI18n()
  const route = useRoute()
  const router = useRouter()
  const toast = useToast()

  const filters = reactive({
    status: STATUSES.includes(`${route.query.status || ''}`)
      ? `${route.query.status}`
      : 'pending_manager',
    search: '',
  })

  const search = useSettled(() => filters.search)
  const { data, loading, failed, error, reload } = useReading(
    (get) => leavesService.team({ status: filters.status, search: search.value }, get),
    { of: () => `${filters.status} ${search.value}`, hold: true },
  )
  const loadError = computed(() => (failed.value ? describeApiError(error.value) : ''))

  const leaves = computed(() => data.value?.leaves ?? [])
  const counts = computed(() => {
    const raw = data.value?.counts ?? {}
    const all = Object.values(raw).reduce((sum, n) => sum + (Number(n) || 0), 0)
    return { ...raw, all }
  })

  watch(
    () => filters.status,
    (status) => {
      router
        .replace({
          query: { ...route.query, status: status === 'pending_manager' ? undefined : status },
        })
        .catch(() => {})
    },
  )

  /* ---- One leave: deciding it ------------------------------------------------------------------------ */

  const panel = reactive({
    open: false,
    id: '',
    loading: false,
    error: '',
    leave: null,
    /** What the foot asks for: '', 'approve', 'reject' or 'withdraw'. */
    mode: '',
    comment: '',
    /** A refusal sent without its reason. */
    missing: false,
    busy: false,
  })

  async function loadLeave() {
    if (!panel.id) return
    panel.loading = true
    panel.error = ''
    try {
      panel.leave = await leavesService.teamOne(panel.id)
    } catch (error) {
      panel.error = describeApiError(error)
    } finally {
      panel.loading = false
    }
  }

  function openLeave(id) {
    panel.open = true
    panel.id = `${id}`
    panel.leave = leaves.value.find((leave) => leave.id === panel.id) ?? null
    panel.mode = ''
    panel.comment = ''
    panel.missing = false
    router.replace({ query: { ...route.query, request: panel.id } }).catch(() => {})
    loadLeave()
  }

  function closeLeave() {
    panel.open = false
    router.replace({ query: { ...route.query, request: undefined } }).catch(() => {})
  }

  function askFor(mode) {
    panel.mode = mode
    panel.comment = ''
    panel.missing = false
  }

  async function send() {
    if (!panel.leave || panel.busy) return
    const comment = panel.comment.trim()
    if (panel.mode === 'reject' && !comment) {
      panel.missing = true
      return
    }
    panel.busy = true
    try {
      if (panel.mode === 'approve') {
        const answer = await leavesService.approve(panel.id, comment)
        const opened = Number(answer?.opened) || 0
        toast.success(
          opened
            ? t(countKey(`${KEY}.toasts.approvedWith`, opened), { count: opened })
            : t(`${KEY}.toasts.approved`),
        )
      } else if (panel.mode === 'reject') {
        await leavesService.reject(panel.id, comment)
        toast.success(t(`${KEY}.toasts.refused`))
      } else if (panel.mode === 'withdraw') {
        await leavesService.cancelTeam(panel.id, comment)
        toast.success(t(`${KEY}.toasts.withdrawnTeam`))
      }
      panel.mode = ''
      panel.comment = ''
      await Promise.all([loadLeave(), reload()])
    } catch (error) {
      toast.error(describeApiError(error))
    } finally {
      panel.busy = false
    }
  }

  onMounted(() => {
    const id = `${route.query.request || ''}`
    if (/^[0-9a-f-]{36}$/i.test(id)) openLeave(id)
  })

  return {
    KEY,
    STATUSES,
    loading,
    loadError,
    data,
    filters,
    leaves,
    counts,
    reload,
    panel,
    openLeave,
    closeLeave,
    askFor,
    send,
  }
}
