import { computed, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import {
  CODE_PATTERN,
  MAX_DAYS,
  MAX_NAME_LENGTH,
  daysBetween,
  draftPeriodsOf,
  nextTypeFor,
  phaseOf,
  suggestSemester,
  toDay,
  weeksBetween,
} from '@/features/semesters/lib/semesterCalendar'
import {
  EXAM_TYPES,
  MAX_EXAM_PERIODS,
  MAX_PERIOD_NAME,
  examPeriodProblems,
  newDraftPeriod,
} from '@/features/semesters/lib/examPeriods'
import { isolateCode } from '@/lib/semesters'
import { semesterErrorKey, semesterFieldErrors } from '@/features/semesters/lib/semesterErrors'
import { useSemestersStore } from '@/features/semesters/model/stores/semesters.store'

const KEY = 'pages.semestersManagement.editor'

/** The fields a suggestion fills in, and that it may fill in again while left alone. */
const SUGGESTED = [
  'code',
  'name_ar',
  'name_en',
  'start_date',
  'end_date',
  'classes_start_date',
  'classes_end_date',
  'exam_periods',
]

function snapshot(draft) {
  return JSON.stringify(draft)
}

function emptyDraft() {
  return {
    academic_year_id: '',
    type: 'fall',
    code: '',
    name_ar: '',
    name_en: '',
    start_date: '',
    end_date: '',
    classes_start_date: '',
    classes_end_date: '',
    exam_periods: [],
    weeks_count: '',
    is_active: false,
  }
}

/**
 * State for the semester panel, returned as one reactive object.
 *
 * A new semester is suggested whole from its year and kind — its days after
 * the year's last term, its teaching weeks, its exam periods (a midterm, the
 * practicals, the finals), its code and both names —
 * and the suggestion follows a change of year or kind for every field the
 * person has not touched. Making a term current is the change with reach, so
 * the panel names what is about to change before it is saved. A closed
 * semester is shown, not edited: it is reopened from its phases first.
 */
export function useSemesterEditor({ semesters, years, today, canUpdate }) {
  const store = useSemestersStore()
  const { t } = useI18n()
  const toast = useToast()

  const open = ref(false)
  const mode = ref('create')
  /** The part of the file it opens on: '' for the first, 'days' or 'exams' when asked from the details. */
  const part = ref('')
  const view = ref(null)
  const draft = reactive(emptyDraft())
  const touched = ref(new Set())
  const baseline = ref('')
  const attempted = ref(false)
  const saving = ref(false)
  const serverError = ref('')
  const serverFields = ref({})
  const confirmingDiscard = ref(false)

  const readOnly = computed(() => mode.value === 'view')
  /** Why it is read-only: the role, or a closed semester. */
  const closed = computed(() => Boolean(view.value?.closed))

  const year = computed(
    () => (years.value || []).find((row) => row.id === draft.academic_year_id) ?? null,
  )

  function load(values, nextMode, target, at = '') {
    mode.value = nextMode
    part.value = at
    view.value = target
    Object.assign(draft, emptyDraft(), values)
    touched.value = new Set()
    baseline.value = snapshot(draft)
    attempted.value = false
    serverError.value = ''
    serverFields.value = {}
    confirmingDiscard.value = false
    open.value = true
  }

  function applySuggestion({ onlyUntouched }) {
    const suggestion = suggestSemester({
      year: year.value,
      type: draft.type,
      semesters: (semesters.value || []).filter((row) => row.id !== view.value?.id),
    })
    if (!suggestion) return
    for (const field of SUGGESTED) {
      if (onlyUntouched && touched.value.has(field)) continue
      draft[field] = field === 'exam_periods' ? suggestion.exam_periods : (suggestion[field] ?? '')
    }
  }

  /** @param {{ yearId?: string, type?: string }} [preset] */
  function openCreate(preset = {}) {
    const list = years.value || []
    const chosen =
      list.find((row) => row.id === preset.yearId) ??
      list.find((row) => row.is_current) ??
      [...list].sort((a, b) => b.starts_on.localeCompare(a.starts_on))[0] ??
      null
    load(
      {
        academic_year_id: chosen?.id ?? '',
        type: preset.type ?? nextTypeFor(chosen, semesters.value || []),
        // The first semester of all has to be the current one; after that it is
        // a deliberate choice, since switching one on switches another off.
        is_active: (semesters.value || []).length === 0,
      },
      'create',
      null,
    )
    applySuggestion({ onlyUntouched: false })
    baseline.value = snapshot(draft)
  }

  /** @param {string} [at] the part to open on */
  function openSemester(target, at = '') {
    const row = target.row
    load(
      {
        academic_year_id: row.academic_year_id ?? '',
        type: row.type || 'fall',
        code: row.code,
        name_ar: row.name_ar,
        name_en: row.name_en,
        start_date: row.start_date,
        end_date: row.end_date,
        classes_start_date: row.classes_start_date || row.start_date,
        classes_end_date: row.classes_end_date || row.end_date,
        exam_periods: draftPeriodsOf(row),
        weeks_count: row.weeks_count == null ? '' : String(row.weeks_count),
        is_active: row.is_active === true,
      },
      canUpdate.value && !target.closed ? 'edit' : 'view',
      target,
      at,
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
    touched.value = new Set([...touched.value, field])
    clearServerField(field)
    // A new semester follows its year and kind until its fields are its own.
    if (mode.value === 'create' && (field === 'academic_year_id' || field === 'type')) {
      applySuggestion({ onlyUntouched: true })
    }
  }

  /* ---- Exam periods: added, changed and removed as rows of the draft ------------- */

  /** A server complaint about a row names it by position, which a removal shifts. */
  function clearPeriodErrors() {
    serverFields.value = Object.fromEntries(
      Object.entries(serverFields.value).filter(([field]) => !field.startsWith('exam_periods')),
    )
    serverError.value = ''
  }

  function touchPeriods() {
    touched.value = new Set([...touched.value, 'exam_periods'])
    clearPeriodErrors()
  }

  /** A new period of `type`, placed where its kind usually sits in this term. */
  function addPeriod(type) {
    if (readOnly.value || !EXAM_TYPES.includes(type)) return
    if (draft.exam_periods.length >= MAX_EXAM_PERIODS) return
    draft.exam_periods = [...draft.exam_periods, newDraftPeriod(type, draft, draft.exam_periods)]
    touchPeriods()
  }

  function removePeriod(key) {
    if (readOnly.value) return
    draft.exam_periods = draft.exam_periods.filter((row) => row.key !== key)
    touchPeriods()
  }

  function setPeriodField(key, field, value) {
    if (readOnly.value) return
    const row = draft.exam_periods.find((item) => item.key === key)
    if (!row) return
    row[field] = field === 'suspends_classes' ? Boolean(value) : value
    touchPeriods()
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
      teachingWeeks: weeksBetween(
        draft.classes_start_date || draft.start_date,
        draft.classes_end_date || draft.end_date,
      ),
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

    for (const field of ['name_ar', 'name_en']) {
      const name = String(draft[field] || '').trim()
      if (!name) found[field] = t(`${KEY}.errors.nameRequired`)
      else if (name.length > MAX_NAME_LENGTH) {
        found[field] = t(`${KEY}.errors.nameLength`, { max: MAX_NAME_LENGTH })
      }
    }

    if (!year.value) found.academic_year_id = t(`${KEY}.errors.yearRequired`)

    const start = draft.start_date
    const end = draft.end_date
    if (!toDay(start)) found.start_date = t(`${KEY}.errors.dateRequired`)
    if (!toDay(end)) found.end_date = t(`${KEY}.errors.dateRequired`)
    if (!found.start_date && !found.end_date) {
      if (end < start) found.end_date = t(`${KEY}.errors.endBeforeStart`)
      else if (term.value.days > MAX_DAYS) found.end_date = t(`${KEY}.errors.tooLong`)
      else if (year.value && start < year.value.starts_on) {
        found.start_date = t(`${KEY}.errors.outsideYear`, { year: year.value.code })
      } else if (year.value && end > year.value.ends_on) {
        found.end_date = t(`${KEY}.errors.outsideYear`, { year: year.value.code })
      }
    }

    const classesStart = draft.classes_start_date
    const classesEnd = draft.classes_end_date
    if (!toDay(classesStart)) found.classes_start_date = t(`${KEY}.errors.dateRequired`)
    if (!toDay(classesEnd)) found.classes_end_date = t(`${KEY}.errors.dateRequired`)
    if (!found.classes_start_date && !found.classes_end_date && !found.end_date) {
      if (classesEnd < classesStart) {
        found.classes_end_date = t(`${KEY}.errors.endBeforeStart`)
      } else if (classesStart < start || classesStart > end) {
        found.classes_start_date = t(`${KEY}.errors.classesOutside`)
      } else if (classesEnd > end) {
        found.classes_end_date = t(`${KEY}.errors.classesOutside`)
      }
    }

    // Each exam period: within the term, once classes have begun, and not on
    // the days of another of its kind.
    const problems = examPeriodProblems(draft.exam_periods, {
      start: found.start_date ? '' : start,
      end: found.end_date ? '' : end,
      classesStart: found.classes_start_date ? '' : classesStart,
    })
    for (const [index, fields] of Object.entries(problems)) {
      for (const [field, reason] of Object.entries(fields)) {
        found[`exam_periods.${index}.${field}`] = t(`${KEY}.errors.${reason}`, {
          max: MAX_PERIOD_NAME,
        })
      }
    }
    if (draft.exam_periods.length > MAX_EXAM_PERIODS) {
      found.exam_periods = t(`${KEY}.errors.examsTooMany`, { max: MAX_EXAM_PERIODS })
    }

    const weeks = String(draft.weeks_count ?? '').trim()
    if (weeks !== '') {
      const count = Number(weeks)
      if (!Number.isInteger(count) || count < 1) found.weeks_count = t(`${KEY}.errors.weeksInvalid`)
      else if (term.value.teachingWeeks && count > term.value.teachingWeeks) {
        found.weeks_count = t(`${KEY}.errors.weeksTooMany`, { count: term.value.teachingWeeks })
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
      list.push({
        key: 'makingCurrent',
        code: isolateCode(currentElsewhere.value.code),
        tone: 'warn',
      })
    }
    if (mode.value === 'edit' && view.value?.isCurrent && !draft.is_active) {
      list.push({ key: 'leavingNone', tone: 'hard' })
    }
    if (overlapping.value.length) {
      list.push({
        key: 'overlap',
        code: overlapping.value.map(isolateCode).join(' · '),
        tone: 'warn',
      })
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
        toast.info(
          t('pages.semestersManagement.toasts.switchedOff', { code: isolateCode(previous) }),
        )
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
    part,
    view,
    draft,
    year,
    readOnly,
    closed,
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
    addPeriod,
    removePeriod,
    setPeriodField,
    requestClose,
    discard,
    keepEditing,
    save,
  })
}
