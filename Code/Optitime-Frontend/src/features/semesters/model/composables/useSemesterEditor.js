import { computed, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import {
  CODE_PATTERN,
  MAX_DAYS,
  MAX_NAME_LENGTH,
  MAX_YEAR_LABEL_LENGTH,
  daysBetween,
  phaseOf,
  toDay,
} from '@/features/semesters/lib/semesterCalendar'
import { semesterErrorKey, semesterFieldErrors } from '@/features/semesters/lib/semesterErrors'
import { useSemestersStore } from '@/features/semesters/model/stores/semesters.store'

const KEY = 'pages.semestersManagement.editor'

function snapshot(draft) {
  return JSON.stringify(draft)
}

/**
 * State for the semester panel, returned as one reactive object.
 *
 * Making a term current is the change with reach: every other screen works
 * inside the current term, and the server switches the previous one off, so the
 * panel names what is about to change before it is saved.
 */
export function useSemesterEditor({ semesters, today, canUpdate }) {
  const store = useSemestersStore()
  const { t } = useI18n()
  const toast = useToast()

  const open = ref(false)
  const mode = ref('create')
  const view = ref(null)
  const draft = reactive({
    code: '',
    name: '',
    academic_year: '',
    start_date: '',
    end_date: '',
    is_active: false,
  })
  const baseline = ref('')
  const attempted = ref(false)
  const saving = ref(false)
  const serverError = ref('')
  const serverFields = ref({})
  const confirmingDiscard = ref(false)

  const readOnly = computed(() => mode.value === 'view')

  function load(values, nextMode, target) {
    mode.value = nextMode
    view.value = target
    Object.assign(draft, values)
    baseline.value = snapshot(draft)
    attempted.value = false
    serverError.value = ''
    serverFields.value = {}
    confirmingDiscard.value = false
    open.value = true
  }

  function openCreate() {
    load(
      {
        code: '',
        name: '',
        academic_year: '',
        start_date: '',
        end_date: '',
        // The first semester of all has to be the current one; after that it is
        // a deliberate choice, since switching one on switches another off.
        is_active: (semesters.value || []).length === 0,
      },
      'create',
      null,
    )
  }

  function openSemester(target) {
    const row = target.row
    load(
      {
        code: row.code,
        name: row.name,
        academic_year: row.academic_year,
        start_date: row.start_date,
        end_date: row.end_date,
        is_active: row.is_active === true,
      },
      canUpdate.value ? 'edit' : 'view',
      target,
    )
  }

  function clearServerField(field) {
    if (serverFields.value[field]) {
      const next = { ...serverFields.value }
      delete next[field]
      serverFields.value = next
    }
    serverError.value = ''
  }

  function setField(field, value) {
    if (readOnly.value) return
    draft[field] = field === 'is_active' ? Boolean(value) : value
    clearServerField(field)
  }

  /* ---- What the dates add up to --------------------------------------------------- */

  const term = computed(() => {
    const start = draft.start_date
    const end = draft.end_date
    const days = toDay(start) && toDay(end) ? daysBetween(start, end) + 1 : 0
    return {
      days: days > 0 ? days : 0,
      weeks: days > 0 ? Math.round(days / 7) : 0,
      phase: phaseOf({ start, end, today: today.value }),
    }
  })

  /** The term that is current now, when it is not the one being edited. */
  const currentElsewhere = computed(
    () => (semesters.value || []).find((row) => row.is_active && row.id !== view.value?.id) ?? null,
  )

  /** Terms whose days this draft would share, which makes "which term" ambiguous. */
  const overlapping = computed(() => {
    if (!toDay(draft.start_date) || !toDay(draft.end_date)) return []
    return (semesters.value || [])
      .filter((row) => {
        if (row.id === view.value?.id) return false
        if (!toDay(row.start_date) || !toDay(row.end_date)) return false
        return draft.start_date <= row.end_date && draft.end_date >= row.start_date
      })
      .map((row) => row.code)
  })

  /* ---- Checks -------------------------------------------------------------------- */

  const errors = computed(() => {
    const found = {}
    const code = String(draft.code || '').trim()
    if (!code) found.code = t(`${KEY}.errors.codeRequired`)
    else if (!CODE_PATTERN.test(code)) found.code = t(`${KEY}.errors.codeFormat`)
    else if (
      (semesters.value || []).some(
        (row) => row.id !== view.value?.id && String(row.code).toLowerCase() === code.toLowerCase(),
      )
    ) {
      found.code = t(`${KEY}.errors.codeTaken`)
    }

    const name = String(draft.name || '').trim()
    if (!name) found.name = t(`${KEY}.errors.nameRequired`)
    else if (name.length > MAX_NAME_LENGTH) {
      found.name = t(`${KEY}.errors.nameLength`, { max: MAX_NAME_LENGTH })
    }

    const year = String(draft.academic_year || '').trim()
    if (!year) found.academic_year = t(`${KEY}.errors.yearRequired`)
    else if (year.length > MAX_YEAR_LABEL_LENGTH) {
      found.academic_year = t(`${KEY}.errors.yearLength`, { max: MAX_YEAR_LABEL_LENGTH })
    }

    if (!toDay(draft.start_date)) found.start_date = t(`${KEY}.errors.dateRequired`)
    if (!toDay(draft.end_date)) found.end_date = t(`${KEY}.errors.dateRequired`)
    if (!found.start_date && !found.end_date) {
      if (draft.end_date < draft.start_date) {
        found.end_date = t(`${KEY}.errors.endBeforeStart`)
      } else if (term.value.days > MAX_DAYS) {
        found.end_date = t(`${KEY}.errors.tooLong`)
      }
    }
    return found
  })

  const serverErrors = computed(() =>
    Object.fromEntries(Object.entries(serverFields.value).map(([field, key]) => [field, t(key)])),
  )

  const visibleErrors = computed(() => ({
    ...serverErrors.value,
    ...(attempted.value ? errors.value : {}),
  }))

  const valid = computed(() => Object.keys(errors.value).length === 0)
  const dirty = computed(() => open.value && snapshot(draft) !== baseline.value)

  /** What already stands inside the term being edited. */
  const holds = computed(() => ({
    offerings: view.value?.offerings ?? 0,
    plans: view.value?.plans ?? 0,
    lectures: view.value?.lectures ?? 0,
    graded: view.value?.graded ?? 0,
  }))

  /**
   * makingCurrent   — switching this on switches the term now current off
   * leavingNone     — the current term is being switched off, leaving none
   * overlap         — its days are shared with another term
   * datesWithWork   — its dates move while lectures are already placed in it
   * endedCurrent    — the term everything is planned in is already over
   * notStarted      — the current term has not begun yet
   */
  const notices = computed(() => {
    const list = []
    if (draft.is_active && currentElsewhere.value) {
      list.push({ key: 'makingCurrent', code: currentElsewhere.value.code, tone: 'warn' })
    }
    if (mode.value === 'edit' && view.value?.isCurrent && !draft.is_active) {
      list.push({ key: 'leavingNone', tone: 'hard' })
    }
    if (overlapping.value.length) {
      list.push({ key: 'overlap', code: overlapping.value.join(' · '), tone: 'warn' })
    }
    if (
      mode.value === 'edit' &&
      holds.value.lectures > 0 &&
      (draft.start_date !== view.value?.start || draft.end_date !== view.value?.end)
    ) {
      list.push({ key: 'datesWithWork', count: holds.value.lectures, tone: 'info' })
    }
    if (draft.is_active && term.value.phase === 'finished') {
      list.push({ key: 'endedCurrent', tone: 'info' })
    }
    if (draft.is_active && term.value.phase === 'upcoming') {
      list.push({ key: 'notStarted', tone: 'info' })
    }
    return list
  })

  /* ---- Closing and saving -------------------------------------------------------- */

  function requestClose() {
    if (saving.value) return
    if (dirty.value && !readOnly.value) {
      confirmingDiscard.value = true
      return
    }
    open.value = false
  }

  function discard() {
    confirmingDiscard.value = false
    open.value = false
  }

  function keepEditing() {
    confirmingDiscard.value = false
  }

  async function save() {
    if (readOnly.value || saving.value) return
    attempted.value = true
    if (!valid.value) return
    if (mode.value === 'edit' && !dirty.value) {
      open.value = false
      return
    }

    saving.value = true
    serverError.value = ''
    serverFields.value = {}
    try {
      const switching = draft.is_active && Boolean(currentElsewhere.value)
      const previous = currentElsewhere.value?.code
      await store.saveSemester(mode.value === 'edit' ? view.value.id : null, draft)
      toast.success(
        t(`pages.semestersManagement.toasts.${mode.value === 'edit' ? 'saved' : 'created'}`),
      )
      if (switching) {
        toast.info(t('pages.semestersManagement.toasts.switchedOff', { code: previous }))
      }
      open.value = false
    } catch (error) {
      serverError.value = t(semesterErrorKey(error))
      serverFields.value = semesterFieldErrors(error)
    } finally {
      saving.value = false
    }
  }

  return reactive({
    open,
    mode,
    view,
    draft,
    readOnly,
    term,
    holds,
    overlapping,
    notices,
    errors: visibleErrors,
    valid,
    dirty,
    saving,
    serverError,
    confirmingDiscard,
    openCreate,
    openSemester,
    setField,
    requestClose,
    discard,
    keepEditing,
    save,
  })
}
