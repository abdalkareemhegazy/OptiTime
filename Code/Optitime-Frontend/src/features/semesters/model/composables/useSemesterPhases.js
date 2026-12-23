import { computed, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import { useReading } from '@/api/useFresh'
import { semestersService } from '@/features/semesters/api/semesters.service'
import { localName } from '@/lib/names'
import { isolateCode } from '@/lib/semesters'
import { semesterErrorKey } from '@/features/semesters/lib/semesterErrors'
import { useSemestersStore } from '@/features/semesters/model/stores/semesters.store'

const KEY = 'pages.semestersManagement.phases'

/**
 * A term's phases, read in its details: where it stands, the moves open from
 * there with each condition checked now (into the exams phase, one for each
 * period it may sit), the move chosen, the reason a move back needs, and every
 * move made so far. A move made, they are read again where they are shown.
 */
export function useSemesterPhases({ canTransition }) {
  const store = useSemestersStore()
  const { t, locale } = useI18n()
  const toast = useToast()

  const open = ref(false)
  const target = ref(null)
  const {
    data: workflow,
    loading,
    failed: loadFailed,
    reload,
  } = useReading((get) => semestersService.getWorkflow(target.value.id, get), {
    of: () => (open.value ? (target.value?.id ?? null) : null),
  })
  const selected = ref('')
  const comment = ref('')
  const attempted = ref(false)
  const submitting = ref(false)
  const error = ref('')

  const moves = computed(() => workflow.value?.moves ?? [])
  const move = computed(() => moves.value.find((item) => item.key === selected.value) ?? null)
  const failingBlocking = computed(
    () => move.value?.checks.filter((check) => check.level === 'blocking' && !check.passed) ?? [],
  )
  const failingWarnings = computed(
    () => move.value?.checks.filter((check) => check.level === 'warning' && !check.passed) ?? [],
  )
  const reasonMissing = computed(
    () => Boolean(move.value?.needsReason) && comment.value.trim() === '',
  )
  const canConfirm = computed(
    () =>
      canTransition.value &&
      Boolean(move.value) &&
      failingBlocking.value.length === 0 &&
      !submitting.value,
  )

  watch(moves, (list) => {
    if (list.some((item) => item.key === selected.value)) return
    // The move whose day has come is the likely one, then the first forward;
    // back only when nothing goes forward.
    const due = workflow.value?.due
      ? `${workflow.value.due}:${workflow.value.duePeriodId ?? ''}`
      : ''
    selected.value =
      (
        list.find((item) => item.key === due) ??
        list.find((item) => item.direction === 'forward') ??
        list[0]
      )?.key ?? ''
  })

  function openFor(view) {
    target.value = view
    selected.value = ''
    comment.value = ''
    attempted.value = false
    error.value = ''
    open.value = true
  }

  function choose(key) {
    selected.value = key
    attempted.value = false
    error.value = ''
  }

  function setComment(value) {
    comment.value = String(value ?? '')
  }

  function close() {
    if (submitting.value) return
    open.value = false
  }

  async function confirm() {
    attempted.value = true
    if (!canConfirm.value || reasonMissing.value) return
    submitting.value = true
    error.value = ''
    const { to, examPeriod } = move.value
    const warnings = failingWarnings.value.map((check) => check.key)
    try {
      await store.transition(target.value.id, to, comment.value, examPeriod?.id)
      toast.success(
        t(`${KEY}.toasts.moved`, {
          code: isolateCode(target.value.code),
          phase: examPeriod ? localName(examPeriod, locale.value) : t(`${KEY}.status.${to}`),
        }),
      )
      if (warnings.length) toast.info(t(`${KEY}.toasts.withWarnings`, { count: warnings.length }))
      comment.value = ''
      attempted.value = false
      await reload()
    } catch (failure) {
      error.value = t(semesterErrorKey(failure, 'transition'))
      // A refusal says which conditions failed; show them as they stand now.
      if (failure?.data?.code === 'CAL_TRANSITION_BLOCKED') await reload()
    } finally {
      submitting.value = false
    }
  }

  return reactive({
    open,
    target,
    loading,
    loadFailed,
    workflow,
    moves,
    selected,
    move,
    comment,
    attempted,
    reasonMissing,
    failingBlocking,
    failingWarnings,
    canConfirm,
    submitting,
    error,
    openFor,
    choose,
    setComment,
    close,
    confirm,
    reload,
  })
}
