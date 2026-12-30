import { storeToRefs } from 'pinia'
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import { describeApiError } from '@/lib/apiErrors'
import { lectureRequestsService } from '@/features/lecture-requests/api/lectureRequests.service'
import {
  filterRequests,
  isPending,
  refusedStatus,
  reviewErrorKey,
  sortRequests,
  summarize,
} from '@/features/lecture-requests/lib/lectureRequests'
import { useLectureRequestsStore } from '@/features/lecture-requests/model/stores/lectureRequests.store'
import { useAuthStore } from '@/store/auth.store'
import { dateFormat } from '@/lib/formats'

const KEY = 'pages.coordinatorLectureRequests'

export function useCoordinatorLectureRequestsPage() {
  const store = useLectureRequestsStore()
  const authStore = useAuthStore()
  const { t, locale } = useI18n()
  const toast = useToast()

  const { coordinatorRequests, loadingCoordinator, loadErrorCoordinator, coordinatorLoaded } =
    storeToRefs(store)

  const can = {
    view: computed(() => authStore.hasPermission('lecture_requests.view')),
    review: computed(() => authStore.hasPermission('lecture_requests.update')),
  }

  const filters = ref({ status: 'all', type: 'all', search: '' })

  /** The request being decided, and the decision being written. */
  const active = ref(null)
  const draft = ref({ status: 'approved', review_note: '' })
  const saving = ref(false)
  const serverError = ref('')

  onMounted(() => {
    if (can.view.value) store.loadCoordinatorRequests()
  })

  const counts = computed(() => summarize(coordinatorRequests.value))

  const rows = computed(() =>
    sortRequests(filterRequests(coordinatorRequests.value, filters.value)),
  )

  const isFiltered = computed(
    () =>
      filters.value.status !== 'all' ||
      filters.value.type !== 'all' ||
      filters.value.search.trim() !== '',
  )

  const isEmpty = computed(
    () => coordinatorLoaded.value && !loadingCoordinator.value && rows.value.length === 0,
  )

  /** The waiting ones are the work; everything else is a record of it. */
  const waitingCount = computed(() => counts.value.pending)

  function setFilter(name, value) {
    filters.value = { ...filters.value, [name]: value }
  }

  function clearFilters() {
    filters.value = { status: 'all', type: 'all', search: '' }
  }

  /** The course reads in the language the page is being read in. */
  function courseLabel(row) {
    return locale.value === 'ar'
      ? row.course_label || row.course_label_en
      : row.course_label_en || row.course_label
  }

  function dateLabel(value) {
    const date = new Date(`${value}T00:00:00`)
    if (Number.isNaN(date.getTime())) return value || '—'
    return dateFormat(locale.value, {
      weekday: 'short',
      day: 'numeric',
      month: 'short',
      year: 'numeric',
    }).format(date)
  }

  function reviewedLabel(row) {
    if (!row.reviewed_at) return ''
    const date = new Date(row.reviewed_at)
    if (Number.isNaN(date.getTime())) return ''
    return dateFormat(locale.value, {
      day: 'numeric',
      month: 'short',
      year: 'numeric',
    }).format(date)
  }

  /* ---- Substitutes for an apology (Phase 6, step 9) --------------------------- */

  /**
   * The teachers free to stand in, by request: `{ loading, error, data }`.
   * Read for each apology that can be covered as it shows, two at a time.
   */
  const substitutes = reactive({})
  /** The request and teacher being assigned, to show it busy: "request:teacher". */
  const assigning = ref('')
  const queue = []
  let running = 0
  let gone = false

  async function loadSubstitutes(id, { force = false } = {}) {
    const key = `${id}`
    if (!force && substitutes[key] && (substitutes[key].data || substitutes[key].loading)) return
    substitutes[key] = { loading: true, error: '', data: substitutes[key]?.data ?? null }
    try {
      const data = await lectureRequestsService.coordinatorSubstitutes(key)
      if (!gone) substitutes[key] = { loading: false, error: '', data }
    } catch (error) {
      if (!gone)
        substitutes[key] = {
          loading: false,
          error: describeApiError(error),
          data: substitutes[key]?.data ?? null,
        }
    }
  }

  function pump() {
    while (running < 2 && queue.length && !gone) {
      const id = queue.shift()
      running += 1
      loadSubstitutes(id).finally(() => {
        running -= 1
        pump()
      })
    }
  }

  // Each apology that can be covered reads its substitutes as it shows.
  watch(
    () => (can.review.value ? rows.value.filter((row) => row.canCover).map((row) => row.id) : []),
    (ids) => {
      for (const id of ids) {
        if (!substitutes[id] && !queue.includes(id)) queue.push(id)
      }
      pump()
    },
    { immediate: true },
  )

  onBeforeUnmount(() => {
    gone = true
    queue.length = 0
  })

  /**
   * Covers an apology with the teacher chosen: the lecture is theirs that
   * day and the students are told. The list and the offer are read again.
   */
  async function assign(row, teacherId, name = '') {
    if (!row || !teacherId || assigning.value || !can.review.value) return false
    assigning.value = `${row.id}:${teacherId}`
    const result = await store.coverCoordinatorRequest(row.id, {
      substituteId: teacherId,
      reviewNote: active.value?.id === row.id ? draft.value.review_note.trim() : '',
    })
    assigning.value = ''
    if (result.ok) {
      toast.success(t(`${KEY}.toasts.covered`, { name }))
      if (active.value?.id === row.id) closeReview()
      await loadSubstitutes(row.id, { force: true })
      return true
    }
    const message = describeApiError(result.error)
    toast.error(message)
    if (refusedStatus(result.error)) {
      await store.loadCoordinatorRequests()
      closeReview()
    } else {
      await loadSubstitutes(row.id, { force: true })
    }
    return false
  }

  /* ---- Deciding ------------------------------------------------------------- */

  function openReview(row, status = 'approved') {
    // A waiting request is decided; a covered apology whose substitute fell through, decided again.
    if (!can.review.value || !(isPending(row) || row.coverLost)) return
    if (row.canCover) loadSubstitutes(row.id)
    active.value = row
    // Only a decision can be made here: a waiting request is being answered,
    // so "pending" is not offered as something to choose.
    draft.value = { status, review_note: row.reviewNote || '' }
    serverError.value = ''
  }

  function closeReview() {
    active.value = null
    saving.value = false
    serverError.value = ''
  }

  function setDraft(field, value) {
    draft.value = { ...draft.value, [field]: value }
    serverError.value = ''
  }

  async function submitReview() {
    if (!active.value || saving.value || !can.review.value) return false

    saving.value = true
    serverError.value = ''
    const result = await store.reviewCoordinatorRequest(active.value.id, {
      status: draft.value.status,
      review_note: draft.value.review_note.trim(),
    })
    saving.value = false

    if (result.ok) {
      const done =
        draft.value.status === 'approved' && active.value.type === 'apology'
          ? 'approvedApology'
          : draft.value.status
      toast.success(t(`${KEY}.toasts.${done}`))
      closeReview()
      return true
    }

    serverError.value = t(reviewErrorKey(result.error))
    toast.error(serverError.value)

    // Somebody else decided it first; showing the stale row would invite the
    // same refusal again, so the list is brought up to date.
    if (refusedStatus(result.error)) {
      await store.loadCoordinatorRequests()
      closeReview()
    }
    return false
  }

  function retry() {
    return store.loadCoordinatorRequests()
  }

  return {
    rows,
    counts,
    waitingCount,
    loading: loadingCoordinator,
    loadError: loadErrorCoordinator,
    loaded: coordinatorLoaded,
    isEmpty,
    isFiltered,
    filters,
    can,
    active,
    draft,
    saving,
    serverError,
    setFilter,
    clearFilters,
    courseLabel,
    dateLabel,
    reviewedLabel,
    substitutes,
    assigning,
    loadSubstitutes,
    assign,
    openReview,
    closeReview,
    setDraft,
    submitReview,
    retry,
  }
}
