import { computed, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { passwordMeetsRules, passwordMinLength } from '@/features/account/lib/passwordRules'
import { useToast } from 'vue-toastification'
import { EMAIL_PATTERN, MAX_WEEKLY_HOURS } from '@/features/instructors/lib/instructorDirectory'
import { instructorErrorKey } from '@/features/instructors/lib/instructorErrors'
import { useInstructorsStore } from '@/features/instructors/model/stores/instructors.store'

const KEY = 'pages.instructorsManagement.editor'

function emptyDraft() {
  return {
    name: '',
    email: '',
    password: '',
    specialization_id: '',
    min_work_hours_per_week: 0,
    max_work_hours_per_week: 20,
    faculty_id: '',
    department_id: '',
    is_active: true,
  }
}

function snapshot(draft) {
  return JSON.stringify(draft)
}

/**
 * State for the instructor panel, returned as one reactive object.
 *
 * The weekly maximum is the value that decides whether a timetable can be
 * built at all, so the panel compares it with what the instructor already
 * teaches and says plainly when the new value is below that.
 */
export function useInstructorEditor({ specializations, faculties, canUpdate }) {
  const store = useInstructorsStore()
  const { t } = useI18n()
  const toast = useToast()

  const open = ref(false)
  const mode = ref('create')
  const view = ref(null)
  const draft = reactive(emptyDraft())
  const baseline = ref('')
  const attempted = ref(false)
  const saving = ref(false)
  const serverError = ref('')
  const confirmingDiscard = ref(false)
  const passwordShown = ref(false)

  const readOnly = computed(() => mode.value === 'view')

  const departmentOptions = computed(() => {
    const list = faculties.value || []
    if (draft.faculty_id) {
      const faculty = list.find((item) => item.id === draft.faculty_id)
      return (faculty?.departments ?? []).map((department) => ({
        id: department.id,
        entity: department,
      }))
    }
    return list.flatMap((faculty) =>
      (faculty.departments ?? []).map((department) => ({
        id: department.id,
        entity: department,
        faculty,
      })),
    )
  })

  /**
   * A speciality that is switched off is no longer offered to anybody new, and
   * the server refuses it. The one this instructor already sits under stays on
   * the list, so their panel can still be saved without moving them first.
   */
  const specializationOptions = computed(() =>
    (specializations.value || []).filter(
      (item) => item.is_active !== false || item.id === draft.specialization_id,
    ),
  )

  function load(values, nextMode, target) {
    mode.value = nextMode
    view.value = target
    Object.assign(draft, emptyDraft(), values)
    baseline.value = snapshot(draft)
    attempted.value = false
    serverError.value = ''
    confirmingDiscard.value = false
    passwordShown.value = false
    open.value = true
  }

  function openCreate() {
    load({ specialization_id: specializationOptions.value[0]?.id ?? '' }, 'create', null)
  }

  function openInstructor(target) {
    load(
      {
        name: target.name,
        email: target.email,
        password: '',
        specialization_id: target.specializationId,
        min_work_hours_per_week: target.minHours,
        max_work_hours_per_week: target.maxHours,
        faculty_id: target.facultyId,
        department_id: target.departmentId,
        is_active: target.isActive,
      },
      canUpdate.value ? 'edit' : 'view',
      target,
    )
  }

  function setField(field, value) {
    if (readOnly.value) return
    if (field === 'min_work_hours_per_week' || field === 'max_work_hours_per_week') {
      const parsed = Number.parseInt(value, 10)
      value = Number.isNaN(parsed) ? '' : parsed
    }
    if (field === 'faculty_id') {
      draft.faculty_id = value
      // Keep the department only while it still belongs to the chosen faculty.
      if (!departmentOptions.value.some((option) => option.id === draft.department_id))
        draft.department_id = ''
      serverError.value = ''
      return
    }
    if (field === 'department_id') {
      draft.department_id = value
      const parent = (faculties.value || []).find((faculty) =>
        (faculty.departments ?? []).some((department) => department.id === value),
      )
      if (parent) draft.faculty_id = parent.id
      serverError.value = ''
      return
    }
    draft[field] = value
    serverError.value = ''
  }

  function toggleReveal() {
    if (draft.password) passwordShown.value = !passwordShown.value
  }

  /** A new specialization was just created elsewhere: select it here. */
  function useSpecialization(id) {
    if (id) setField('specialization_id', id)
  }

  const errors = computed(() => {
    const found = {}
    if (!draft.name.trim()) found.name = t(`${KEY}.errors.nameRequired`)
    const email = draft.email.trim()
    if (!email) found.email = t(`${KEY}.errors.emailRequired`)
    else if (!EMAIL_PATTERN.test(email)) found.email = t(`${KEY}.errors.emailFormat`)
    if (!draft.specialization_id)
      found.specialization_id = t(`${KEY}.errors.specializationRequired`)

    const min = Number(draft.min_work_hours_per_week)
    const max = Number(draft.max_work_hours_per_week)
    if (!Number.isInteger(min) || min < 0 || min > MAX_WEEKLY_HOURS) {
      found.min_work_hours_per_week = t(`${KEY}.errors.hoursRange`, { max: MAX_WEEKLY_HOURS })
    }
    if (!Number.isInteger(max) || max < 1 || max > MAX_WEEKLY_HOURS) {
      found.max_work_hours_per_week = t(`${KEY}.errors.hoursRange`, { max: MAX_WEEKLY_HOURS })
    } else if (Number.isInteger(min) && min > max) {
      found.max_work_hours_per_week = t(`${KEY}.errors.hoursOrder`)
    }

    if (mode.value === 'create' && !draft.password)
      found.password = t(`${KEY}.errors.passwordRequired`)
    else if (draft.password && !passwordMeetsRules(draft.password)) {
      found.password = t(`${KEY}.errors.passwordRules`, { count: passwordMinLength() })
    }
    return found
  })

  // Missing fields are pointed out on the first save; a malformed email as typed.
  const visibleErrors = computed(() => {
    if (attempted.value) return errors.value
    return draft.email && errors.value.email ? { email: errors.value.email } : {}
  })

  const valid = computed(() => Object.keys(errors.value).length === 0)
  const dirty = computed(() => open.value && snapshot(draft) !== baseline.value)

  /**
   * The maximum is about to be set below what this instructor already teaches,
   * which no timetable can satisfy.
   */
  const belowCurrentLoad = computed(() => {
    if (mode.value !== 'edit' || !view.value) return 0
    const max = Number(draft.max_work_hours_per_week)
    if (!Number.isInteger(max) || max < 1) return 0
    return view.value.plannedHours > max ? Math.round((view.value.plannedHours - max) * 10) / 10 : 0
  })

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
    try {
      await store.saveInstructor(mode.value === 'edit' ? view.value.id : null, draft)
      toast.success(
        t(`pages.instructorsManagement.toasts.${mode.value === 'edit' ? 'saved' : 'created'}`),
      )
      open.value = false
    } catch (error) {
      serverError.value = t(instructorErrorKey(error))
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
    specializationOptions,
    departmentOptions,
    errors: visibleErrors,
    valid,
    dirty,
    belowCurrentLoad,
    saving,
    serverError,
    confirmingDiscard,
    passwordShown,
    openCreate,
    openInstructor,
    setField,
    toggleReveal,
    useSpecialization,
    requestClose,
    discard,
    keepEditing,
    save,
  })
}
