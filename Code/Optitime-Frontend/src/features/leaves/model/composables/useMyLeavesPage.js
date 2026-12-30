import { computed, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { useToast } from 'vue-toastification'
import { useReading } from '@/api/useFresh'
import { describeApiError } from '@/lib/apiErrors'
import { leavesService } from '@/features/leaves/api/leaves.service'
import { KEY, canWithdraw, isPast, today } from '@/features/leaves/lib/leaves'

/**
 * One's own leave (Phase 6, step 9, part 3): the leaves asked for, current
 * and coming first, the form to ask for one, and a leave opened with its
 * lectures and who teaches each; withdrawn while it stands. `?request=`
 * opens one, as the notification of a decision links to it.
 */
export function useMyLeavesPage() {
  const { t } = useI18n()
  const route = useRoute()
  const router = useRouter()
  const toast = useToast()

  const { data, loading, failed, error, reload, onceShown } = useReading((get) =>
    leavesService.mine(get),
  )
  const loadError = computed(() => (failed.value ? describeApiError(error.value) : ''))
  const focus = ref('current')
  const asking = ref(false)

  const leaves = computed(() => data.value?.leaves ?? [])
  const current = computed(() =>
    leaves.value
      .filter((leave) => !isPast(leave))
      .sort((a, b) => `${a.starts_on}`.localeCompare(`${b.starts_on}`)),
  )
  const past = computed(() => leaves.value.filter((leave) => isPast(leave)))
  const shown = computed(() => (focus.value === 'current' ? current.value : past.value))

  /** Waiting for a decision, approved and still to come, and the days taken this year. */
  const stats = computed(() => {
    const year = today().slice(0, 4)
    return {
      pending: leaves.value.filter((leave) => leave.status === 'pending_manager').length,
      coming: leaves.value.filter(
        (leave) => leave.status === 'approved' && `${leave.ends_on}` >= today(),
      ).length,
      days: leaves.value
        .filter((leave) => leave.status === 'approved' && `${leave.starts_on}`.startsWith(year))
        .reduce((sum, leave) => sum + (Number(leave.days) || 0), 0),
    }
  })

  /* ---- One leave ------------------------------------------------------------------------------------ */

  const panel = reactive({ open: false, id: '', busy: false, withdrawing: false, note: '' })
  const opened = computed(() => leaves.value.find((leave) => leave.id === panel.id) ?? null)

  function openLeave(id) {
    panel.open = true
    panel.id = `${id}`
    panel.withdrawing = false
    panel.note = ''
    router.replace({ query: { ...route.query, request: panel.id } }).catch(() => {})
  }

  function closeLeave() {
    panel.open = false
    router.replace({ query: { ...route.query, request: undefined } }).catch(() => {})
  }

  async function withdraw() {
    const leave = opened.value
    if (!leave || !canWithdraw(leave) || panel.busy) return
    panel.busy = true
    try {
      await leavesService.cancelMine(leave.id, panel.note.trim())
      toast.success(t(`${KEY}.toasts.withdrawn`))
      panel.withdrawing = false
      await reload()
    } catch (error) {
      toast.error(describeApiError(error))
    } finally {
      panel.busy = false
    }
  }

  async function asked(leave) {
    asking.value = false
    focus.value = 'current'
    await reload()
    if (leave?.id) openLeave(leave.id)
  }

  onceShown(() => {
    const leave = leaves.value.find((one) => one.id === route.query.request)
    if (!leave) return
    focus.value = isPast(leave) ? 'past' : 'current'
    openLeave(leave.id)
  })

  return {
    KEY,
    loading,
    loadError,
    data,
    focus,
    asking,
    leaves,
    current,
    past,
    shown,
    stats,
    reload,
    panel,
    opened,
    openLeave,
    closeLeave,
    withdraw,
    asked,
  }
}
