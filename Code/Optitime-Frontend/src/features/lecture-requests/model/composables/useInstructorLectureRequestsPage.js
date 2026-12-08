import { storeToRefs } from 'pinia'
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import {
  filterRequests,
  isPending,
  myRequestError,
  sortRequests,
  summarize,
} from '@/features/lecture-requests/lib/lectureRequests'
import { useLectureRequestsStore } from '@/features/lecture-requests/model/stores/lectureRequests.store'
import { useAuthStore } from '@/store/auth.store'

const KEY = 'pages.instructorLectureRequests'

/**
 * A teacher's own requests.
 *
 * The page this replaces was a seven-column table that told them who the
 * instructor was — themselves — and never which lecture a request was about.
 * A load that failed read as "nothing sent yet", and every refused edit was
 * reported as "it may no longer be pending", whatever the real reason.
 */
export function useInstructorLectureRequestsPage() {
  const store = useLectureRequestsStore()
  const authStore = useAuthStore()
  const { t, locale } = useI18n()
  const toast = useToast()

  const { instructorRequests, loadingInstructor, loadErrorInstructor, instructorLoaded } =
    storeToRefs(store)

  const can = {
    view: computed(() => authStore.hasPermission('instructor.requests.view')),
    edit: computed(() => authStore.hasPermission('instructor.requests.update')),
    remove: computed(() => authStore.hasPermission('instructor.requests.delete')),
  }

  const filters = ref({ status: 'all', type: 'all', search: '' })

  /** The request being changed, and the change being written. */
  const active = ref(null)
  const draft = ref({ requested_date: '', note: '' })
  const saving = ref(false)
  const serverError = ref('')

  /** The request being withdrawn. */
  const doomed = ref(null)
  const removing = ref(false)

  onMounted(() => {
    if (can.view.value) store.loadInstructorRequests()
  })

  const counts = computed(() => summarize(instructorRequests.value))
  const rows = computed(() => sortRequests(filterRequests(instructorRequests.value, filters.value)))

  const isFiltered = computed(
    () =>
      filters.value.status !== 'all' ||
      filters.value.type !== 'all' ||
      filters.value.search.trim() !== '',
  )

  const isEmpty = computed(
    () => instructorLoaded.value && !loadingInstructor.value && rows.value.length === 0,
  )

  /** What the page should be showing, decided once rather than at each branch. */
  const view = computed(() => {
    if (!can.view.value) return 'forbidden'
    if (loadingInstructor.value && !instructorLoaded.value) return 'loading'
    if (loadErrorInstructor.value) return 'error'
    if (isEmpty.value) return 'empty'
    return 'list'
  })

  function setFilter(name, value) {
    filters.value = { ...filters.value, [name]: value }
  }

  function clearFilters() {
    filters.value = { status: 'all', type: 'all', search: '' }
  }

  /* ---- Reading a row --------------------------------------------------------- */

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

  function dayLabel(day) {
    const value = `${day || ''}`.trim().toLowerCase()
    return value ? t(`common.days.${value}`) : ''
  }

  /**
   * The lecture itself: which day it sits on, its hours and its room.
   *
   * Returned in pieces rather than as one sentence, because the hours have to
   * be isolated from the Arabic around them — run together, the bidi algorithm
   * reorders the two clock runs and shows the end time first.
   */
  function lectureParts(row) {
    return {
      day: row?.lecture_day ? dayLabel(row.lecture_day) : '',
      time: row?.lecture_start && row?.lecture_end ? `${row.lecture_start}–${row.lecture_end}` : '',
      room: `${row?.room_name || ''}`.trim(),
      known: Boolean(row?.lecture_day || row?.lecture_start),
    }
  }

  /* ---- Changing one ---------------------------------------------------------- */

  function openEdit(row) {
    if (!can.edit.value || !isPending(row)) return
    active.value = row
    draft.value = { requested_date: row.requested_date || '', note: row.note || '' }
    serverError.value = ''
  }

  function closeEdit() {
    active.value = null
    saving.value = false
    serverError.value = ''
  }

  function setDraft(field, value) {
    draft.value = { ...draft.value, [field]: value }
    serverError.value = ''
  }

  /** The server's refusal, in this page's words — with the day named, not coded. */
  function refusalText(error, action) {
    const { key, values } = myRequestError(error, action)
    return t(key, { ...values, day: values.day ? dayLabel(values.day) : '' })
  }

  async function submitEdit() {
    if (!active.value || saving.value || !can.edit.value) return false

    saving.value = true
    serverError.value = ''
    const result = await store.instructorUpdatePending(active.value.id, {
      requested_date: draft.value.requested_date,
      note: draft.value.note.trim(),
    })
    saving.value = false

    if (result.ok) {
      toast.success(t(`${KEY}.toasts.updated`))
      closeEdit()
      return true
    }

    serverError.value = refusalText(result.error, 'update')
    toast.error(serverError.value)

    // Somebody decided it while the dialog was open, so the row on screen is
    // stale and editing it again would only be refused the same way.
    if (result.error?.data?.code === 'not_pending') {
      await store.loadInstructorRequests()
      closeEdit()
    }
    return false
  }

  /* ---- Withdrawing one -------------------------------------------------------- */

  function openDelete(row) {
    if (!can.remove.value || !isPending(row)) return
    doomed.value = row
  }

  function closeDelete() {
    doomed.value = null
    removing.value = false
  }

  async function confirmDelete() {
    if (!doomed.value || removing.value || !can.remove.value) return false

    removing.value = true
    const result = await store.deleteInstructorRequest(doomed.value.id)
    removing.value = false

    if (result.ok) {
      toast.success(t(`${KEY}.toasts.withdrawn`))
      closeDelete()
      return true
    }

    toast.error(refusalText(result.error, 'delete'))
    if (result.error?.data?.code === 'not_pending') {
      await store.loadInstructorRequests()
    }
    closeDelete()
    return false
  }

  function retry() {
    return store.loadInstructorRequests()
  }

  return {
    rows,
    counts,
    loading: loadingInstructor,
    loadError: loadErrorInstructor,
    loaded: instructorLoaded,
    isEmpty,
    isFiltered,
    view,
    filters,
    can,
    active,
    draft,
    saving,
    serverError,
    doomed,
    removing,
    setFilter,
    clearFilters,
    courseLabel,
    dateLabel,
    reviewedLabel,
    lectureParts,
    dayLabel,
    openEdit,
    closeEdit,
    setDraft,
    submitEdit,
    openDelete,
    closeDelete,
    confirmDelete,
    retry,
  }
}
