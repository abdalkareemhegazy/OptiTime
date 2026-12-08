import { storeToRefs } from 'pinia'
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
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
    return date.toLocaleDateString(locale.value === 'ar' ? 'ar-SY' : 'en-GB', {
      weekday: 'short',
      day: 'numeric',
      month: 'short',
      year: 'numeric',
    })
  }

  function reviewedLabel(row) {
    if (!row.reviewed_at) return ''
    const date = new Date(row.reviewed_at)
    if (Number.isNaN(date.getTime())) return ''
    return date.toLocaleDateString(locale.value === 'ar' ? 'ar-SY' : 'en-GB', {
      day: 'numeric',
      month: 'short',
      year: 'numeric',
    })
  }

  /* ---- Deciding ------------------------------------------------------------- */

  function openReview(row, status = 'approved') {
    if (!can.review.value || !isPending(row)) return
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
      toast.success(t(`${KEY}.toasts.${draft.value.status}`))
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
    openReview,
    closeReview,
    setDraft,
    submitReview,
    retry,
  }
}
