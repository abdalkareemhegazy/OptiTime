import { computed, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import {
  daysBetween,
  normalizeYearCode,
  suggestYear,
  toDay,
} from '@/features/semesters/lib/semesterCalendar'
import {
  detailsFrom,
  semesterErrorKey,
  semesterFieldErrors,
} from '@/features/semesters/lib/semesterErrors'
import { useSemestersStore } from '@/features/semesters/model/stores/semesters.store'
import { isolateCode } from '@/lib/semesters'

const KEY = 'pages.semestersManagement.yearEditor'
const MAX_DAYS = 730

function snapshot(draft) {
  return JSON.stringify(draft)
}

/**
 * A year being made or changed, as AppFilePanel reads it: its code and days.
 * Making it current and deleting it are presses on the year (useTermActions).
 *
 * Years do not share days, and a year keeps its semesters inside it; both are
 * checked here as they are typed, and the server's word on them (which year it
 * overlaps, which semesters would fall outside) is shown in full.
 */
export function useAcademicYearEditor({ years, semesters, today, can }) {
  const store = useSemestersStore()
  const { t } = useI18n()
  const toast = useToast()

  const open = ref(false)
  const mode = ref('create')
  const target = ref(null)
  const draft = reactive({ code: '', starts_on: '', ends_on: '' })
  const baseline = ref('')
  const attempted = ref(false)
  const saving = ref(false)
  const serverError = ref('')
  const serverFields = ref({})
  const serverDetails = ref({})
  const confirmingDiscard = ref(false)

  const readOnly = computed(() =>
    mode.value === 'create' ? !can.createYear.value : !can.updateYear.value,
  )

  function reset() {
    attempted.value = false
    serverError.value = ''
    serverFields.value = {}
    serverDetails.value = {}
    confirmingDiscard.value = false
  }

  function openCreate() {
    mode.value = 'create'
    target.value = null
    Object.assign(draft, suggestYear(years.value || [], today.value))
    baseline.value = snapshot(draft)
    reset()
    open.value = true
  }

  function openYear(year) {
    mode.value = 'edit'
    target.value = year
    Object.assign(draft, { code: year.code, starts_on: year.starts_on, ends_on: year.ends_on })
    baseline.value = snapshot(draft)
    reset()
    open.value = true
  }

  function setField(field, value) {
    if (readOnly.value) return
    draft[field] = value
    serverError.value = ''
    if (serverFields.value[field]) {
      const next = { ...serverFields.value }
      delete next[field]
      serverFields.value = next
    }
  }

  /** "2026-2027" is accepted and written the one way on leaving the field. */
  function tidyCode() {
    const normalized = normalizeYearCode(draft.code)
    if (normalized) draft.code = normalized
  }

  const semestersIn = computed(() =>
    (semesters.value || []).filter(
      (row) => target.value && row.academic_year_id === target.value.id,
    ),
  )

  const errors = computed(() => {
    const found = {}
    const code = normalizeYearCode(draft.code)
    if (!String(draft.code || '').trim()) found.code = t(`${KEY}.errors.codeRequired`)
    else if (!code) found.code = t(`${KEY}.errors.codeFormat`)
    else if ((years.value || []).some((row) => row.id !== target.value?.id && row.code === code)) {
      found.code = t(`${KEY}.errors.codeTaken`)
    }

    if (!toDay(draft.starts_on)) found.starts_on = t(`${KEY}.errors.dateRequired`)
    if (!toDay(draft.ends_on)) found.ends_on = t(`${KEY}.errors.dateRequired`)
    if (!found.starts_on && !found.ends_on) {
      if (draft.ends_on <= draft.starts_on) found.ends_on = t(`${KEY}.errors.endBeforeStart`)
      else if (daysBetween(draft.starts_on, draft.ends_on) > MAX_DAYS) {
        found.ends_on = t(`${KEY}.errors.tooLong`)
      } else {
        const overlap = (years.value || []).find(
          (row) =>
            row.id !== target.value?.id &&
            row.starts_on <= draft.ends_on &&
            row.ends_on >= draft.starts_on,
        )
        if (overlap) found.starts_on = t(`${KEY}.errors.overlaps`, { code: overlap.code })
        const outside = semestersIn.value
          .filter((row) => row.start_date < draft.starts_on || row.end_date > draft.ends_on)
          .map((row) => row.code)
        if (!overlap && outside.length) {
          found.starts_on = t(`${KEY}.errors.semestersOutside`, {
            codes: outside.map(isolateCode).join(' · '),
          })
        }
      }
    }
    return found
  })

  const serverErrors = computed(() => {
    const details = serverDetails.value
    return Object.fromEntries(
      Object.entries(serverFields.value).map(([field, key]) => [
        field,
        t(key, {
          code: details.overlaps ?? '',
          codes: (details.semesters_outside ?? []).map(isolateCode).join(' · '),
        }),
      ]),
    )
  })

  const visibleErrors = computed(() => ({
    ...serverErrors.value,
    ...(attempted.value ? errors.value : {}),
  }))

  const valid = computed(() => Object.keys(errors.value).length === 0)
  const dirty = computed(() => open.value && snapshot(draft) !== baseline.value)
  const length = computed(() =>
    toDay(draft.starts_on) && toDay(draft.ends_on)
      ? daysBetween(draft.starts_on, draft.ends_on) + 1
      : 0,
  )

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
    tidyCode()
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
      await store.saveYear(mode.value === 'edit' ? target.value.id : null, draft)
      toast.success(
        t(`${KEY}.toasts.${mode.value === 'edit' ? 'saved' : 'created'}`, { code: draft.code }),
      )
      open.value = false
    } catch (error) {
      serverDetails.value = detailsFrom(error)
      serverFields.value = semesterFieldErrors(error)
      serverError.value = t(semesterErrorKey(error), {
        code: serverDetails.value.overlaps ?? '',
        codes: (serverDetails.value.semesters_outside ?? []).map(isolateCode).join(' · '),
      })
    } finally {
      saving.value = false
    }
  }

  return reactive({
    open,
    mode,
    target,
    draft,
    readOnly,
    errors: visibleErrors,
    valid,
    dirty,
    length,
    saving,
    serverError,
    confirmingDiscard,
    openCreate,
    openYear,
    setField,
    tidyCode,
    requestClose,
    discard,
    keepEditing,
    save,
  })
}
