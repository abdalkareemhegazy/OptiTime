import { computed, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import { holidayErrorKey } from '@/features/semesters/lib/semesterErrors'
import { daysBetween, toDay } from '@/features/semesters/lib/semesterCalendar'
import { useSemestersStore } from '@/features/semesters/model/stores/semesters.store'
import { localName } from '@/lib/names'
import { toYmd } from '@/lib/clock'

const KEY = 'pages.semestersManagement.holidays'
const MAX_DAYS = 120

function emptyDraft() {
  return {
    id: '',
    name_ar: '',
    name_en: '',
    category: 'official',
    starts_on: '',
    ends_on: '',
    affects_classes: true,
    affects_exams: true,
    affects_staff: true,
  }
}

/**
 * State for the holidays panel: every holiday under its academic year, the
 * teaching days each takes from the semesters it falls in, and the one being
 * added or changed.
 *
 * A break is a pause in teaching, not in work, so choosing it leaves staff at
 * work unless told otherwise.
 */
export function useHolidays({ years, semesters, can }) {
  const store = useSemestersStore()
  const { t } = useI18n()
  const toast = useToast()

  const open = ref(false)
  const yearFilter = ref('all')
  const formOpen = ref(false)
  const draft = reactive(emptyDraft())
  const attempted = ref(false)
  const saving = ref(false)
  const serverError = ref('')
  /** The one asked about before it goes, and why it did not. */
  const asked = ref(null)
  const refusal = ref('')
  const removing = ref(false)

  const holidays = computed(() => store.holidays)
  const editable = computed(() => can.editHolidays.value)

  function yearOf(holiday) {
    return (
      (years.value || []).find(
        (year) => holiday.starts_on >= year.starts_on && holiday.starts_on <= year.ends_on,
      ) ?? null
    )
  }

  /** The semesters whose teaching weeks a holiday stops classes in. */
  function termsTouched(holiday) {
    if (!holiday.affects_classes) return []
    return (semesters.value || [])
      .filter((row) => {
        const from = row.classes_start_date || row.start_date
        const to = row.classes_end_date || row.end_date
        return from && to && holiday.starts_on <= to && holiday.ends_on >= from
      })
      .map((row) => localName(row))
  }

  /** The holidays under their years, newest year first; the rest at the end. */
  const groups = computed(() => {
    const list = [...holidays.value].sort((a, b) => a.starts_on.localeCompare(b.starts_on))
    const byYear = new Map()
    for (const holiday of list) {
      const year = yearOf(holiday)
      if (yearFilter.value !== 'all' && year?.id !== yearFilter.value) continue
      const key = year?.id ?? 'none'
      if (!byYear.has(key)) byYear.set(key, { year, holidays: [] })
      byYear.get(key).holidays.push({ ...holiday, terms: termsTouched(holiday) })
    }
    return [...byYear.values()].sort((a, b) =>
      (b.year?.starts_on ?? '').localeCompare(a.year?.starts_on ?? ''),
    )
  })

  /** How many holidays each year holds, for its header. */
  const countByYear = computed(() => {
    const counts = {}
    for (const holiday of holidays.value) {
      const year = yearOf(holiday)
      if (year) counts[year.id] = (counts[year.id] ?? 0) + 1
    }
    return counts
  })

  function openFor(yearId = 'all') {
    yearFilter.value = yearId || 'all'
    formOpen.value = false
    open.value = true
  }

  function close() {
    if (saving.value) return
    open.value = false
  }

  function setYear(value) {
    yearFilter.value = value || 'all'
  }

  function startNew() {
    if (!editable.value) return
    const year = (years.value || []).find((row) => row.id === yearFilter.value)
    const today = toYmd()
    const day = year && today < year.starts_on ? year.starts_on : today
    Object.assign(draft, emptyDraft(), { starts_on: day, ends_on: day })
    attempted.value = false
    serverError.value = ''
    formOpen.value = true
  }

  function edit(holiday) {
    if (!editable.value) return
    Object.assign(draft, emptyDraft(), holiday)
    attempted.value = false
    serverError.value = ''
    formOpen.value = true
  }

  function cancelForm() {
    formOpen.value = false
    serverError.value = ''
  }

  function setField(field, value) {
    draft[field] = value
    serverError.value = ''
    // A break stops teaching; the offices stay open.
    if (field === 'category' && value === 'break') draft.affects_staff = false
    if (field === 'category' && value !== 'break') draft.affects_staff = true
    if (field === 'starts_on' && (!draft.ends_on || draft.ends_on < value)) draft.ends_on = value
  }

  const length = computed(() =>
    toDay(draft.starts_on) && toDay(draft.ends_on)
      ? daysBetween(draft.starts_on, draft.ends_on) + 1
      : 0,
  )

  const errors = computed(() => {
    const found = {}
    if (!String(draft.name_ar || '').trim()) found.name_ar = t(`${KEY}.errors.nameRequired`)
    if (!String(draft.name_en || '').trim()) found.name_en = t(`${KEY}.errors.nameRequired`)
    if (!toDay(draft.starts_on)) found.starts_on = t(`${KEY}.errors.dateRequired`)
    if (!toDay(draft.ends_on)) found.ends_on = t(`${KEY}.errors.dateRequired`)
    if (!found.starts_on && !found.ends_on) {
      if (draft.ends_on < draft.starts_on) found.ends_on = t(`${KEY}.errors.endBeforeStart`)
      else if (length.value > MAX_DAYS) found.ends_on = t(`${KEY}.errors.tooLong`)
    }
    if (!draft.affects_classes && !draft.affects_exams && !draft.affects_staff) {
      found.affects = t(`${KEY}.errors.affectsNothing`)
    }
    return found
  })

  const visibleErrors = computed(() => (attempted.value ? errors.value : {}))

  async function save() {
    attempted.value = true
    if (!editable.value || saving.value || Object.keys(errors.value).length) return
    saving.value = true
    serverError.value = ''
    try {
      await store.saveHoliday(draft.id || null, draft)
      toast.success(t(`${KEY}.toasts.${draft.id ? 'saved' : 'created'}`))
      formOpen.value = false
    } catch (error) {
      serverError.value = t(holidayErrorKey(error))
    } finally {
      saving.value = false
    }
  }

  /** Asked before it goes, in the sheet that rises from below. */
  function ask(holiday) {
    if (!editable.value) return
    refusal.value = ''
    asked.value = holiday
  }

  function cancelAsk() {
    if (!removing.value) asked.value = null
  }

  async function remove() {
    const holiday = asked.value
    if (!holiday || !editable.value || removing.value) return
    removing.value = true
    refusal.value = ''
    try {
      await store.deleteHoliday(holiday.id)
      toast.success(t(`${KEY}.toasts.deleted`))
      asked.value = null
    } catch (error) {
      refusal.value = t(holidayErrorKey(error))
    } finally {
      removing.value = false
    }
  }

  return reactive({
    open,
    yearFilter,
    holidays,
    groups,
    countByYear,
    editable,
    formOpen,
    draft,
    length,
    errors: visibleErrors,
    saving,
    serverError,
    asked,
    refusal,
    removing,
    openFor,
    close,
    setYear,
    startNew,
    edit,
    cancelForm,
    setField,
    save,
    ask,
    cancelAsk,
    remove,
  })
}
