import { computed, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { passwordProblem } from '@/features/account/lib/passwordRules'
import { useToast } from 'vue-toastification'
import { yearAt } from '@/features/programs/lib/programRules'
import { studentsService } from '@/features/students/api/students.service'
import {
  detailProblems,
  detailsFromApi,
  emptyDetails,
  FIELD_TABS,
  LIMITS,
  PHONE_PATTERN,
} from '@/features/students/lib/studentDetails'
import {
  EMAIL_PATTERN,
  MAX_COMPLETED_HOURS,
  MAX_YEAR_LEVEL,
  STUDY_STATUSES,
  UNIVERSITY_NUMBER_PATTERN,
} from '@/features/students/lib/studentDirectory'
import { studentErrorKey } from '@/features/students/lib/studentErrors'
import { useSystemStatusStore } from '@/features/system/model/stores/systemStatus.store'
import { westernDigits } from '@/lib/digits'

const KEY = 'pages.studentsManagement.editor'

/** The panel's three parts: account and studies, the person, the certificate. */
const TABS = ['study', 'personal', 'certificate']
const TAB_ICONS = {
  study: 'bi bi-mortarboard',
  personal: 'bi bi-person-vcard',
  certificate: 'bi bi-award',
}

function tabOf(field) {
  return FIELD_TABS[field] ?? (field.startsWith('id_document') ? 'personal' : 'study')
}

/** The server's reasons for a field of the record, as the screen says them. */
const SERVER_REASONS = {
  future: 'future',
  too_young: 'too_young',
  too_old: 'too_old',
  before_birth: 'before_birth',
  over_max: 'over_max',
  taken: 'taken',
}

function emptyDraft() {
  return {
    name: '',
    name_en: '',
    email: '',
    phone: '',
    password: '',
    university_number: '',
    completed_hours: 0,
    year_level: 1,
    study_status: 'regular',
    faculty_id: '',
    department_id: '',
    program_id: '',
    is_active: true,
    ...emptyDetails(),
  }
}

function snapshot(draft) {
  return JSON.stringify(draft)
}

/**
 * State for the student panel, returned as one reactive object.
 *
 * The panel measures the draft against the student's programme — how many
 * hours graduate, how many years it counts, and the hours each year begins
 * at — so a year past the end of the programme or hours beyond the degree are
 * caught while typing rather than after a timetable fails, and the year their
 * hours put them in can be taken in one click. Someone who cannot read the
 * programmes sees the faculty's numbers instead. `onSaved` is called once the
 * student was.
 */
export function useStudentEditor({ faculties, programs, canUpdate, onSaved }) {
  const systemStatus = useSystemStatusStore()
  const { t } = useI18n()
  const toast = useToast()

  /** The country "local" means: the institution's own. */
  const homeCountry = computed(() => systemStatus.institutionCountry)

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

  const tab = ref('study')
  const detailsLoading = ref(false)
  const detailsFailed = ref(false)
  /** The identity document already kept: its kind and last four characters, never the number. */
  const documentOnFile = ref(null)
  /** Until a person picks local or international, the nationality suggests it. */
  const residencyChosen = ref(false)
  /** Reasons the server gave for fields of the record, shown beside them. */
  const serverErrors = ref({})
  let baselineDraft = {}

  const readOnly = computed(() => mode.value === 'view')

  const departmentOptions = computed(() => {
    const list = faculties.value || []
    if (draft.faculty_id) {
      const faculty = list.find((item) => item.id === draft.faculty_id)
      return (faculty?.departments ?? []).map((department) => ({
        id: department.id,
        entity: department,
        faculty,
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

  const programList = computed(() => programs?.value || [])
  const programsKnown = computed(() => programList.value.length > 0)

  /** The department's programmes: the open ones, and the student's own even if closed. */
  const programOptions = computed(() =>
    programList.value
      .filter(
        (row) =>
          row.department_id === draft.department_id &&
          (row.is_active !== false || row.id === draft.program_id),
      )
      .sort((a, b) => String(a.code).localeCompare(String(b.code))),
  )
  const openPrograms = computed(() => programOptions.value.filter((row) => row.is_active !== false))
  const chosenProgram = computed(
    () => programList.value.find((row) => row.id === draft.program_id) || null,
  )

  /** What the draft is measured against: the programme, or else the faculty. */
  const programme = computed(() => {
    const program = chosenProgram.value
    if (program) {
      const thresholds = (program.level_thresholds || []).map(Number)
      return {
        graduationHours: Number(program.total_credit_hours) || 0,
        years: thresholds.length || Math.ceil((Number(program.duration_semesters) || 0) / 2),
        thresholds,
        program,
      }
    }
    const faculty = (faculties.value || []).find((item) => item.id === draft.faculty_id)
    if (!faculty) return { graduationHours: 0, years: 0, thresholds: [], program: null }
    return {
      graduationHours: Number(faculty.graduation_hours) || 0,
      years: Number(faculty.studying_level) || 0,
      thresholds: [],
      program: null,
    }
  })

  /** The year the hours put the student in, when their programme says. */
  const suggestedYear = computed(() =>
    programme.value.thresholds.length
      ? yearAt(programme.value.thresholds, draft.completed_hours)
      : 0,
  )

  /**
   * Keeps the programme in step with the department: kept while it still
   * belongs there, otherwise the department's only open one, or none so a
   * person chooses among several.
   */
  function placeProgram() {
    if (!programsKnown.value) return
    const fits = programList.value.some(
      (row) => row.id === draft.program_id && row.department_id === draft.department_id,
    )
    if (fits) return
    const open = programList.value.filter(
      (row) => row.department_id === draft.department_id && row.is_active !== false,
    )
    draft.program_id = open.length === 1 ? open[0].id : ''
  }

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
    baselineDraft = JSON.parse(snapshot(draft))
    baseline.value = snapshot(draft)
    attempted.value = false
    serverError.value = ''
    serverErrors.value = {}
    confirmingDiscard.value = false
    passwordShown.value = false
    tab.value = 'study'
    documentOnFile.value = null
    residencyChosen.value = false
    detailsFailed.value = false
    open.value = true
  }

  function openCreate() {
    load({}, 'create', null)
  }

  /** The student's whole record, read when their panel opens; the list carries only a summary. */
  async function fetchDetails(id) {
    detailsLoading.value = true
    detailsFailed.value = false
    try {
      const data = await studentsService.getStudent(id)
      if (!open.value || view.value?.id !== id) return
      const fields = detailsFromApi(data.details)
      Object.assign(draft, fields)
      // What was read is where the panel starts: only changes after it are unsaved.
      baselineDraft = { ...baselineDraft, ...fields }
      baseline.value = snapshot(baselineDraft)
      documentOnFile.value = data.details?.id_document ?? null
      residencyChosen.value = Boolean(fields.residency)
    } catch {
      if (open.value && view.value?.id === id) detailsFailed.value = true
    } finally {
      detailsLoading.value = false
    }
  }

  function retryDetails() {
    if (view.value?.id) fetchDetails(view.value.id)
  }

  function applySuggestedYear() {
    if (readOnly.value || !suggestedYear.value) return
    draft.year_level = suggestedYear.value
    serverError.value = ''
  }

  function openStudent(target) {
    load(
      {
        name: target.name,
        name_en: target.nameEn ?? '',
        phone: target.phone ?? '',
        email: target.email,
        password: '',
        university_number: target.universityNumber,
        completed_hours: target.completedHours,
        year_level: target.yearLevel || 1,
        study_status: target.studyStatus,
        faculty_id: target.facultyId,
        department_id: target.departmentId,
        program_id: target.programId || '',
        is_active: target.isActive,
      },
      canUpdate.value ? 'edit' : 'view',
      target,
    )
    fetchDetails(target.id)
  }

  function setField(field, value) {
    if (readOnly.value) return
    if (serverErrors.value[field]) {
      const rest = { ...serverErrors.value }
      delete rest[field]
      serverErrors.value = rest
    }
    if (field === 'nationality') {
      draft.nationality = value
      // Suggested until somebody chooses: the institution's own country is local.
      if (!residencyChosen.value && value) {
        draft.residency = value === homeCountry.value ? 'local' : 'international'
      }
      if (value && !draft.address_country) draft.address_country = value
      if (value && !draft.certificate_country) draft.certificate_country = value
      serverError.value = ''
      return
    }
    if (field === 'residency') residencyChosen.value = true
    if (field === 'id_document_number' && value) draft.id_document_clear = false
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
      placeProgram()
      serverError.value = ''
      return
    }
    if (field === 'department_id') {
      draft.department_id = value
      const parent = (faculties.value || []).find((faculty) =>
        (faculty.departments ?? []).some((department) => department.id === value),
      )
      if (parent) draft.faculty_id = parent.id
      placeProgram()
      serverError.value = ''
      return
    }
    if (field === 'program_id') {
      draft.program_id = value
      // The department follows the programme.
      const program = programList.value.find((row) => row.id === value)
      if (program && program.department_id !== draft.department_id) {
        draft.department_id = program.department_id
        const parent = (faculties.value || []).find((faculty) =>
          (faculty.departments ?? []).some((department) => department.id === program.department_id),
        )
        if (parent) draft.faculty_id = parent.id
      }
      serverError.value = ''
      return
    }
    draft[field] = value
    serverError.value = ''
  }

  function toggleReveal() {
    if (draft.password) passwordShown.value = !passwordShown.value
  }

  /** Marks the kept document for removal on saving (undone with keepDocument). */
  function clearDocument() {
    if (readOnly.value) return
    draft.id_document_clear = true
    draft.id_document_number = ''
  }

  function keepDocument() {
    draft.id_document_clear = false
  }

  /** The record's mistakes as reasons; what is merely missing waits for a save. */
  const detailCodes = computed(() =>
    detailProblems(draft, { today: new Date(), documentOnFile: documentOnFile.value }),
  )

  /** The record's mistakes, said in words, with the limits they break. */
  const detailErrors = computed(() => {
    const today = new Date()
    const birthYear = Number(String(draft.date_of_birth).slice(0, 4)) || 0
    const values = {
      min: LIMITS.minAge,
      max: LIMITS.maxAge,
      from: LIMITS.firstCertificateYear,
      to: today.getFullYear(),
      year: birthYear + LIMITS.certificateMinAge,
      scale: LIMITS.maxScore,
    }
    const found = {}
    for (const [field, code] of Object.entries(detailCodes.value)) {
      found[field] = t(`${KEY}.details.errors.${code}`, values)
    }
    const phone = westernDigits(draft.phone).trim()
    if (phone && !PHONE_PATTERN.test(phone)) found.phone = t(`${KEY}.details.errors.phone`)
    return found
  })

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

    // With several open programmes in the department, which one is a person's call.
    if (programsKnown.value && draft.department_id && !draft.program_id) {
      if (openPrograms.value.length > 1) found.program_id = t(`${KEY}.errors.programRequired`)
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
    } else if (chosenProgram.value && programme.value.years > 0 && year > programme.value.years) {
      // The server refuses it too: a programme counts so many years.
      found.year_level = t(`${KEY}.errors.yearBeyondProgramme`, { years: programme.value.years })
    }

    if (!STUDY_STATUSES.includes(draft.study_status)) {
      found.study_status = t(`${KEY}.errors.statusInvalid`)
    }

    if (mode.value === 'create' && !draft.password) {
      found.password = t(`${KEY}.errors.passwordRequired`)
    } else if (draft.password) {
      const problem = passwordProblem(t, draft.password)
      if (problem) found.password = problem
    }

    return { ...detailErrors.value, ...found }
  })

  // Missing fields are pointed out on the first save; a malformed address, and
  // the record's mistakes, as typed; the server's reasons until the field changes.
  const visibleErrors = computed(() => {
    const asTyped = Object.fromEntries(
      Object.entries(detailErrors.value).filter(
        ([field]) => detailCodes.value[field] !== 'required',
      ),
    )
    const shown = attempted.value
      ? errors.value
      : {
          ...asTyped,
          ...(draft.email && errors.value.email ? { email: errors.value.email } : {}),
        }
    return { ...serverErrors.value, ...shown }
  })

  /** Each tab, with whether it holds something to fix or an unsaved change. */
  const tabs = computed(() =>
    TABS.map((id) => ({
      id,
      icon: TAB_ICONS[id],
      problem: Object.keys(visibleErrors.value).some((field) => tabOf(field) === id),
      dirty: Object.keys(draft).some(
        (field) =>
          tabOf(field) === id && String(draft[field] ?? '') !== String(baselineDraft[field] ?? ''),
      ),
    })),
  )

  function setTab(id) {
    if (TABS.includes(id)) tab.value = id
  }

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
    if (
      !chosenProgram.value &&
      programme.value.years > 0 &&
      Number.isInteger(year) &&
      year > programme.value.years
    ) {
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

  /** The server's field reasons for the record, in words; empty when it refused something else. */
  function recordRefusals(error) {
    const fields = error?.status === 422 ? (error.data?.errors ?? {}) : {}
    const found = {}
    for (const [field, reasons] of Object.entries(fields)) {
      if (tabOf(field) === 'study' && !['name_en', 'phone'].includes(field)) continue
      const code = String(Array.isArray(reasons) ? reasons[0] : reasons)
      let key = SERVER_REASONS[code] ?? 'invalid'
      if (code === 'format')
        key = draft.id_document_type === 'passport' ? 'format_passport' : 'format_national'
      if (code === 'required') {
        key =
          { certificate_score_max: 'required', id_document_type: 'type_required' }[field] ??
          'number_required'
      }
      if (field === 'phone' || field === 'guardian_phone') key = 'phone'
      found[field] = t(`${KEY}.details.errors.${key}`, {
        min: LIMITS.minAge,
        max: LIMITS.maxAge,
        year: (Number(String(draft.date_of_birth).slice(0, 4)) || 0) + LIMITS.certificateMinAge,
      })
    }
    return found
  }

  async function save() {
    if (readOnly.value || saving.value) return
    attempted.value = true
    if (!valid.value) {
      // Straight to the first part with something to fix.
      const first = Object.keys(errors.value)[0]
      if (first) tab.value = tabOf(first)
      return
    }
    if (mode.value === 'edit' && !dirty.value) {
      open.value = false
      return
    }

    saving.value = true
    serverError.value = ''
    try {
      await studentsService.saveStudent(mode.value === 'edit' ? view.value.id : null, draft, {
        documentOnFile: documentOnFile.value,
      })
      toast.success(
        t(`pages.studentsManagement.toasts.${mode.value === 'edit' ? 'saved' : 'created'}`),
      )
      open.value = false
      onSaved()
    } catch (error) {
      const refused = recordRefusals(error)
      if (Object.keys(refused).length) {
        serverErrors.value = refused
        tab.value = tabOf(Object.keys(refused)[0])
        serverError.value = t(`${KEY}.details.errors.fixMarked`)
      } else {
        serverError.value = t(studentErrorKey(error))
      }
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
    programsKnown,
    programOptions,
    chosenProgram,
    suggestedYear,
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
    tab,
    tabs,
    setTab,
    homeCountry,
    detailsLoading,
    detailsFailed,
    retryDetails,
    documentOnFile,
    clearDocument,
    keepDocument,
    openCreate,
    openStudent,
    setField,
    toggleReveal,
    applySuggestedYear,
    requestClose,
    discard,
    keepEditing,
    save,
  })
}
