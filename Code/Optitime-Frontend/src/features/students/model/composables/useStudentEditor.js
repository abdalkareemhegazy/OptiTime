import { computed, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { passwordMeetsRules, passwordMinLength } from '@/features/account/lib/passwordRules'
import { useToast } from 'vue-toastification'
import {
  EMAIL_PATTERN,
  MAX_COMPLETED_HOURS,
  MAX_YEAR_LEVEL,
  STUDY_STATUSES,
  UNIVERSITY_NUMBER_PATTERN,
} from '@/features/students/lib/studentDirectory'
import { studentErrorKey } from '@/features/students/lib/studentErrors'
import { useStudentsStore } from '@/features/students/model/stores/students.store'

const KEY = 'pages.studentsManagement.editor'

function emptyDraft() {
  return {
    name: '',
    email: '',
    password: '',
    university_number: '',
    completed_hours: 0,
    year_level: 1,
    study_status: 'regular',
    faculty_id: '',
    department_id: '',
    is_active: true,
  }
}

function snapshot(draft) {
  return JSON.stringify(draft)
}

/**
 * State for the student panel, returned as one reactive object.
 *
 * The panel measures the draft against the programme the chosen faculty
 * defines — how many hours graduate, and how many years the degree runs — so a
 * year past the end of the programme or hours beyond the degree are caught
 * while typing rather than after a timetable fails.
 */
export function useStudentEditor({ faculties, canUpdate }) {
  const store = useStudentsStore()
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

  /** The programme the chosen faculty defines, which the draft is measured against. */
  const programme = computed(() => {
    const faculty = (faculties.value || []).find((item) => item.id === draft.faculty_id)
    if (!faculty) return { graduationHours: 0, years: 0 }
    return {
      graduationHours: Number(faculty.graduation_hours) || 0,
      years: Number(faculty.studying_level) || 0,
    }
  })

  const progress = computed(() => {
    const target = programme.value.graduationHours
    if (!target) return null
    const hours = Number(draft.completed_hours) || 0
    return {
      hours,
      target,
      ratio: Math.min(1, hours / target),
      percent: Math.round(Math.min(1, hours / target) * 100),
      remaining: Math.max(0, target - hours),
    }
  })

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
    load({}, 'create', null)
  }

  function openStudent(target) {
    load(
      {
        name: target.name,
        email: target.email,
        password: '',
        university_number: target.universityNumber,
        completed_hours: target.completedHours,
        year_level: target.yearLevel || 1,
        study_status: target.studyStatus,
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
    if (field === 'completed_hours' || field === 'year_level') {
      const parsed = Number.parseInt(value, 10)
      value = Number.isNaN(parsed) ? '' : parsed
    }
    if (field === 'faculty_id') {
      draft.faculty_id = value
      // Keep the department only while it still belongs to the chosen faculty.
      if (!departmentOptions.value.some((option) => option.id === draft.department_id)) {
        draft.department_id = ''
      }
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

  const errors = computed(() => {
    const found = {}
    if (!draft.name.trim()) found.name = t(`${KEY}.errors.nameRequired`)

    const email = draft.email.trim()
    if (!email) found.email = t(`${KEY}.errors.emailRequired`)
    else if (!EMAIL_PATTERN.test(email)) found.email = t(`${KEY}.errors.emailFormat`)

    const number = draft.university_number.trim()
    if (number && !UNIVERSITY_NUMBER_PATTERN.test(number)) {
      found.university_number = t(`${KEY}.errors.numberFormat`)
    }

    // A regular student is only ever scheduled through their department.
    if (draft.study_status === 'regular' && !draft.department_id) {
      found.department_id = t(`${KEY}.errors.departmentRequired`)
    }

    const hours = Number(draft.completed_hours)
    if (!Number.isInteger(hours) || hours < 0 || hours > MAX_COMPLETED_HOURS) {
      found.completed_hours = t(`${KEY}.errors.hoursRange`, { max: MAX_COMPLETED_HOURS })
    } else if (programme.value.graduationHours > 0 && hours > programme.value.graduationHours) {
      found.completed_hours = t(`${KEY}.errors.hoursBeyondDegree`, {
        max: programme.value.graduationHours,
      })
    }

    const year = Number(draft.year_level)
    if (!Number.isInteger(year) || year < 1 || year > MAX_YEAR_LEVEL) {
      found.year_level = t(`${KEY}.errors.yearRange`, { max: MAX_YEAR_LEVEL })
    }

    if (!STUDY_STATUSES.includes(draft.study_status)) {
      found.study_status = t(`${KEY}.errors.statusInvalid`)
    }

    if (mode.value === 'create' && !draft.password) {
      found.password = t(`${KEY}.errors.passwordRequired`)
    } else if (draft.password && !passwordMeetsRules(draft.password)) {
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
   * Things worth saying that are not mistakes.
   *
   * offProgramme — the year is past the length of this faculty's degree, so no
   *                course year range will ever cover them
   * finished     — every hour of the degree is done, but the record still says
   *                they are studying
   * losesSeats   — the change takes them off every timetable they sit on
   */
  const notices = computed(() => {
    const list = []
    const year = Number(draft.year_level)
    if (programme.value.years > 0 && Number.isInteger(year) && year > programme.value.years) {
      list.push({ key: 'offProgramme', years: programme.value.years })
    }
    if (
      draft.study_status === 'regular' &&
      programme.value.graduationHours > 0 &&
      Number(draft.completed_hours) >= programme.value.graduationHours
    ) {
      list.push({ key: 'finished', hours: programme.value.graduationHours })
    }
    const seated = view.value?.sessions ?? 0
    const leaving = draft.study_status !== 'regular' || !draft.is_active
    if (mode.value === 'edit' && seated > 0 && leaving && view.value?.placement === 'ready') {
      list.push({ key: 'losesSeats', count: seated })
    }
    return list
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
      await store.saveStudent(mode.value === 'edit' ? view.value.id : null, draft)
      toast.success(
        t(`pages.studentsManagement.toasts.${mode.value === 'edit' ? 'saved' : 'created'}`),
      )
      open.value = false
    } catch (error) {
      serverError.value = t(studentErrorKey(error))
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
    departmentOptions,
    programme,
    progress,
    notices,
    errors: visibleErrors,
    valid,
    dirty,
    saving,
    serverError,
    confirmingDiscard,
    passwordShown,
    openCreate,
    openStudent,
    setField,
    toggleReveal,
    requestClose,
    discard,
    keepEditing,
    save,
  })
}
