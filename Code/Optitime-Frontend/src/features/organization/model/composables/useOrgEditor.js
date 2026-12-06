import { computed, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import { organizationErrorKey } from '@/features/organization/lib/orgErrors'
import {
  CODE_PATTERN,
  DEFAULT_FACULTY_COLOR,
  MAX_GRADUATION_HOURS,
  MAX_STUDY_YEARS,
  codeFromName,
  codeTaken,
} from '@/features/organization/lib/orgStructure'
import { useOrganizationStore } from '@/features/organization/model/stores/organization.store'

const KEY = 'pages.organization.editor'

function emptyDraft() {
  return {
    code: '',
    name_ar: '',
    name_en: '',
    graduation_hours: 0,
    studying_level: 4,
    color: DEFAULT_FACULTY_COLOR,
    icon_url: '',
    is_active: true,
    faculty_id: '',
  }
}

function snapshot(draft) {
  return JSON.stringify(draft)
}

/**
 * State for the editor panel, shared by faculties and departments: `kind` says
 * which one is open, `mode` whether it is being created, edited or only read.
 *
 * Returned as one reactive object so the panel takes it as a single prop.
 */
export function useOrgEditor({ faculties, canUpdateFaculty, canUpdateDepartment }) {
  const store = useOrganizationStore()
  const { t } = useI18n()
  const toast = useToast()

  const open = ref(false)
  const kind = ref('faculty')
  const mode = ref('create')
  const entity = ref(null)
  const draft = reactive(emptyDraft())
  const baseline = ref('')
  const codeTouched = ref(false)
  const attempted = ref(false)
  const saving = ref(false)
  const serverError = ref('')
  const confirmingDiscard = ref(false)

  const isFaculty = computed(() => kind.value === 'faculty')
  const readOnly = computed(() => mode.value === 'view')

  function load(values, nextKind, nextMode, target) {
    kind.value = nextKind
    mode.value = nextMode
    entity.value = target
    Object.assign(draft, emptyDraft(), values)
    baseline.value = snapshot(draft)
    codeTouched.value = nextMode !== 'create'
    attempted.value = false
    serverError.value = ''
    confirmingDiscard.value = false
    open.value = true
  }

  function openCreateFaculty() {
    load({}, 'faculty', 'create', null)
  }

  function openFaculty(faculty) {
    load(
      {
        code: faculty.code,
        name_ar: faculty.name_ar,
        name_en: faculty.name_en,
        graduation_hours: faculty.graduation_hours,
        studying_level: faculty.studying_level,
        color: faculty.color,
        icon_url: faculty.icon_url ?? '',
        is_active: faculty.is_active,
      },
      'faculty',
      canUpdateFaculty.value ? 'edit' : 'view',
      faculty,
    )
  }

  function openCreateDepartment(facultyId) {
    load({ faculty_id: facultyId || faculties.value[0]?.id || '' }, 'department', 'create', null)
  }

  function openDepartment(department) {
    load(
      {
        faculty_id: department.faculty_id,
        code: department.code,
        name_ar: department.name_ar,
        name_en: department.name_en,
        icon_url: department.icon_url ?? '',
        is_active: department.is_active,
      },
      'department',
      canUpdateDepartment.value ? 'edit' : 'view',
      department,
    )
  }

  /** A code from the name, numbered when something already uses it. */
  function suggestCode(name) {
    const base = codeFromName(name)
    if (!base) return ''
    let code = base
    for (let n = 2; codeTaken(faculties.value, kind.value, code, entity.value?.id); n += 1) {
      code = `${base.slice(0, 46)}_${n}`
    }
    return code
  }

  // Until the code is typed by hand it follows the English name.
  watch(
    () => draft.name_en,
    (name) => {
      if (open.value && !codeTouched.value && mode.value === 'create')
        draft.code = suggestCode(name)
    },
  )

  function setField(field, value) {
    if (readOnly.value) return
    if (field === 'code') {
      codeTouched.value = true
      value = String(value)
        .toLowerCase()
        .replace(/[\s_]+/g, '_')
    }
    if (field === 'graduation_hours' || field === 'studying_level') {
      const parsed = Number.parseInt(value, 10)
      value = Number.isNaN(parsed) ? '' : parsed
    }
    draft[field] = value
    serverError.value = ''
  }

  const errors = computed(() => {
    const found = {}
    if (!String(draft.name_ar).trim()) found.name_ar = t(`${KEY}.errors.nameArRequired`)
    if (!String(draft.name_en).trim()) found.name_en = t(`${KEY}.errors.nameEnRequired`)

    const code = String(draft.code).trim()
    if (!code) found.code = t(`${KEY}.errors.codeRequired`)
    else if (code.length < 2 || !CODE_PATTERN.test(code)) found.code = t(`${KEY}.errors.codeFormat`)
    else if (codeTaken(faculties.value, kind.value, code, entity.value?.id)) {
      found.code = t(`${KEY}.errors.codeTaken`)
    }

    if (isFaculty.value) {
      const hours = Number(draft.graduation_hours)
      if (!Number.isInteger(hours) || hours < 0 || hours > MAX_GRADUATION_HOURS) {
        found.graduation_hours = t(`${KEY}.errors.hoursRange`, { max: MAX_GRADUATION_HOURS })
      }
      const years = Number(draft.studying_level)
      if (!Number.isInteger(years) || years < 1 || years > MAX_STUDY_YEARS) {
        found.studying_level = t(`${KEY}.errors.yearsRange`, { max: MAX_STUDY_YEARS })
      }
    } else if (!draft.faculty_id) {
      found.faculty_id = t(`${KEY}.errors.facultyRequired`)
    }

    return found
  })

  // Missing fields are pointed out on the first save; a bad code as it is typed.
  const visibleErrors = computed(() => {
    if (attempted.value) return errors.value
    return draft.code && errors.value.code ? { code: errors.value.code } : {}
  })

  const valid = computed(() => Object.keys(errors.value).length === 0)
  const dirty = computed(() => open.value && snapshot(draft) !== baseline.value)
  // Moving a department is the one change that also moves its courses.
  const movingFaculty = computed(
    () =>
      kind.value === 'department' &&
      mode.value === 'edit' &&
      draft.faculty_id !== entity.value?.faculty_id,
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
    attempted.value = true
    if (!valid.value) return
    if (mode.value === 'edit' && !dirty.value) {
      open.value = false
      return
    }

    saving.value = true
    serverError.value = ''
    try {
      const id = mode.value === 'edit' ? entity.value.id : null
      if (isFaculty.value) await store.saveFaculty(id, draft)
      else await store.saveDepartment(id, draft)
      toast.success(t(`pages.organization.toasts.${mode.value === 'edit' ? 'saved' : 'created'}`))
      open.value = false
    } catch (error) {
      serverError.value = t(organizationErrorKey(error))
    } finally {
      saving.value = false
    }
  }

  return reactive({
    open,
    kind,
    mode,
    entity,
    draft,
    isFaculty,
    readOnly,
    errors: visibleErrors,
    valid,
    dirty,
    movingFaculty,
    saving,
    serverError,
    confirmingDiscard,
    openCreateFaculty,
    openFaculty,
    openCreateDepartment,
    openDepartment,
    setField,
    requestClose,
    discard,
    keepEditing,
    save,
  })
}
