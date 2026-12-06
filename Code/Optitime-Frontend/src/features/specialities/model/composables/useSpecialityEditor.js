import { computed, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import { CODE_PATTERN, MAX_NAME_LENGTH } from '@/features/specialities/lib/specialityDirectory'
import {
  specialityErrorKey,
  specialityFieldErrors,
} from '@/features/specialities/lib/specialityErrors'
import { useInstructorsStore } from '@/features/instructors/model/stores/instructors.store'
import { useSpecialitiesStore } from '@/features/specialities/model/stores/specialities.store'

const KEY = 'pages.specialitiesManagement.editor'

function snapshot(draft) {
  return JSON.stringify(draft)
}

/**
 * State for the speciality panel, returned as one reactive object.
 *
 * Switching a speciality off is the quiet change worth watching: nobody new can
 * be put under it afterwards, so the panel says how many people are already
 * there before the change is saved.
 */
export function useSpecialityEditor({ specialities, canUpdate }) {
  const store = useSpecialitiesStore()
  const instructorsStore = useInstructorsStore()
  const { t } = useI18n()
  const toast = useToast()

  const open = ref(false)
  const mode = ref('create')
  const view = ref(null)
  const draft = reactive({ code: '', name_ar: '', name_en: '', is_active: true })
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
    load({ code: '', name_ar: '', name_en: '', is_active: true }, 'create', null)
  }

  function openSpeciality(target) {
    const row = target.row
    load(
      {
        code: row.code,
        name_ar: row.name_ar,
        name_en: row.name_en,
        is_active: row.is_active !== false,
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

  /* ---- Checks -------------------------------------------------------------------- */

  const errors = computed(() => {
    const found = {}
    const code = String(draft.code || '').trim()
    if (!code) found.code = t(`${KEY}.errors.codeRequired`)
    else if (!CODE_PATTERN.test(code)) found.code = t(`${KEY}.errors.codeFormat`)
    else if (
      (specialities.value || []).some(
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

  /** The people already standing on the speciality being edited. */
  const staff = computed(() => ({
    instructors: view.value?.instructors ?? 0,
    active: view.value?.activeInstructors ?? 0,
    sections: view.value?.sections ?? 0,
    lectures: view.value?.lectures ?? 0,
  }))

  /**
   * switchingOff   — it carries staff and is being switched off, which strands them
   * stranded       — it was already switched off with staff under it
   * allStaffOff    — everyone under it has a switched-off account
   * emptyHeading   — nobody teaches under it yet
   */
  const notices = computed(() => {
    const list = []
    const wasActive = view.value?.isActive !== false
    if (mode.value === 'edit' && wasActive && !draft.is_active && staff.value.instructors > 0) {
      list.push({ key: 'switchingOff', count: staff.value.instructors, tone: 'warn' })
    }
    if (mode.value !== 'create' && !wasActive && staff.value.instructors > 0 && !draft.is_active) {
      list.push({ key: 'stranded', count: staff.value.instructors, tone: 'hard' })
    }
    if (staff.value.instructors > 0 && staff.value.active === 0) {
      list.push({ key: 'allStaffOff', count: staff.value.instructors, tone: 'info' })
    }
    if (mode.value === 'edit' && staff.value.instructors === 0) {
      list.push({ key: 'emptyHeading', tone: 'info' })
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
      await store.saveSpeciality(mode.value === 'edit' ? view.value.id : null, draft)
      toast.success(
        t(`pages.specialitiesManagement.toasts.${mode.value === 'edit' ? 'saved' : 'created'}`),
      )
      // A speciality switched off changes what the instructor panel may offer.
      if (instructorsStore.initialized) instructorsStore.refresh()
      open.value = false
    } catch (error) {
      serverError.value = t(specialityErrorKey(error))
      serverFields.value = specialityFieldErrors(error)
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
    staff,
    notices,
    errors: visibleErrors,
    valid,
    dirty,
    saving,
    serverError,
    confirmingDiscard,
    openCreate,
    openSpeciality,
    setField,
    requestClose,
    discard,
    keepEditing,
    save,
  })
}
