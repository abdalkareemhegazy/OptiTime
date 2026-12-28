import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { useToast } from 'vue-toastification'
import { useTermPage } from '@/lib/useTermPage'
import { sectionsService } from '@/features/sections/api/sections.service'
import {
  actionError,
  countsByFilter,
  decorateSection,
  departmentsOf,
  fieldErrors,
  groupByCourse,
  KEY,
  loadErrorKey,
} from '@/features/sections/lib/sections'
import { countKey } from '@/lib/countKey'
import { useAuthStore } from '@/store/auth.store'

/**
 * A term's sections (Phase 6, step 4), for whoever prepares them or follows
 * them: the offered courses with their sections, the planned ones made in a
 * go or last term's copied, and one section's details, teachers and status
 * in a side panel.
 */
export function useSectionsPage() {
  const authStore = useAuthStore()
  const route = useRoute()
  const router = useRouter()
  const { t, locale } = useI18n()
  const toast = useToast()

  const { data, loading, turning, failed, error, reload, asked, switchTerm } = useTermPage(
    (semesterId, get) => sectionsService.overview(semesterId, get),
  )
  const loadError = computed(() => (failed.value ? loadErrorKey(error.value) : ''))
  const busy = ref('')

  const filter = ref('all')
  const component = ref('')
  const department = ref('')
  const query = ref(String(route.query.course ?? ''))

  const can = computed(() => ({
    create: Boolean(data.value?.can?.create) && authStore.hasPermission('sections.create'),
    update: Boolean(data.value?.can?.update) && authStore.hasPermission('sections.update'),
    delete: Boolean(data.value?.can?.delete) && authStore.hasPermission('sections.delete'),
  }))
  const term = computed(() => data.value?.term ?? null)
  const terms = computed(() => data.value?.terms ?? [])
  const counts = computed(() => data.value?.counts ?? {})
  const closed = computed(() => term.value?.status === 'closed')
  const sections = computed(() =>
    (data.value?.sections ?? []).map((row) => decorateSection(row, locale.value)),
  )
  const chipCounts = computed(() => countsByFilter(sections.value))
  const departments = computed(() => departmentsOf(data.value?.courses ?? [], locale.value))
  const courses = computed(() =>
    groupByCourse(
      data.value?.courses ?? [],
      sections.value,
      {
        filter: filter.value,
        component: component.value,
        department: department.value,
        query: query.value,
      },
      locale.value,
    ),
  )
  /** How many sections the offerings planned and do not have, all told. */
  const missing = computed(() =>
    (data.value?.courses ?? []).reduce(
      (sum, row) => sum + (row.missing?.theory ?? 0) + (row.missing?.lab ?? 0),
      0,
    ),
  )
  /** Offered courses with no section at all, which last term's can be copied into. */
  const copyable = computed(() => (data.value?.courses ?? []).filter((row) => row.copyable).length)

  watch(asked, () => {
    filter.value = 'all'
    component.value = ''
    department.value = ''
  })

  function clearFilters() {
    filter.value = 'all'
    component.value = ''
    department.value = ''
    query.value = ''
  }

  /* ---- In a go: the planned sections, or last term's ------------------------------------------ */

  /** `plan` or `copy`, for every course in reach or the one named. */
  async function batch(kind, offeringId = null) {
    if (!term.value || busy.value) return
    busy.value = `${kind}:${offeringId ?? 'all'}`
    try {
      const result = await sectionsService.batch(
        kind,
        term.value.id,
        offeringId ? [offeringId] : null,
      )
      const made = Number(result.sections) || 0
      if (!made) {
        toast.info(t(`${KEY}.toasts.${kind}Nothing`))
      } else {
        toast.success(t(countKey(`${KEY}.toasts.made`, made), { count: made }))
      }
      await reload()
    } catch (error) {
      toast.error(actionError(error, kind))
    } finally {
      busy.value = ''
    }
  }

  /** A new section of an offered course, opened at once. */
  async function addSection(offeringId, kind = 'theory') {
    if (!term.value || busy.value) return
    busy.value = `add:${offeringId}`
    try {
      const section = await sectionsService.create(offeringId, { component: kind })
      toast.success(t(`${KEY}.toasts.added`, { name: section.section_name ?? '' }))
      await reload()
      openSection(section.id)
    } catch (error) {
      toast.error(actionError(error, 'add'))
    } finally {
      busy.value = ''
    }
  }

  /* ---- One section ------------------------------------------------------------------------------ */

  const panel = ref({ open: false, loading: false, error: '', section: null, busy: '' })
  const form = ref({})
  const formErrors = ref({})
  const teachers = ref([])
  const teacherError = ref('')
  /** The details as last filled from the server, to tell whether they were edited. */
  const fieldsFilled = ref('')

  const panelSection = computed(() =>
    panel.value.section ? decorateSection(panel.value.section, locale.value) : null,
  )

  function fillFields(section) {
    form.value = {
      section_name: section.section_name ?? '',
      section_number: section.section_number ?? '',
      component: section.component ?? 'theory',
      capacity: section.capacity ?? 1,
      parent_section_id: section.parent?.id ?? '',
      delivery_mode: section.delivery_mode ?? 'in_person',
      language: section.language ?? 'ar',
      programs: [...(section.restrictions?.programs ?? [])],
      levels: [...(section.restrictions?.levels ?? [])],
      gender: section.restrictions?.gender ?? '',
      meetings_per_week: section.meetings_per_week ?? '',
      meeting_minutes: section.meeting_minutes ?? '',
      notes: section.notes ?? '',
    }
    fieldsFilled.value = JSON.stringify(form.value)
    formErrors.value = {}
  }

  function fillTeachers(section) {
    teachers.value = (section.teachers ?? []).map((teacher) => ({
      instructor_id: teacher.instructor_id,
      name: teacher.name,
      name_en: teacher.name_en,
      role: teacher.role,
      load_share: Number(teacher.load_share) || 1,
      qualified: teacher.qualified,
      hours: teacher.hours,
      max_hours: teacher.max_hours,
    }))
    teacherError.value = ''
  }

  async function openSection(id) {
    panel.value = { open: true, loading: true, error: '', section: null, busy: '' }
    picker.value = { query: '', loading: false, results: [] }
    try {
      const section = await sectionsService.show(id)
      if (panel.value.open) {
        panel.value = { ...panel.value, loading: false, section }
        fillFields(section)
        fillTeachers(section)
      }
    } catch (error) {
      panel.value = { ...panel.value, loading: false, error: loadErrorKey(error) }
    }
  }

  function closeSection() {
    panel.value = { ...panel.value, open: false }
    if (route.query.section) {
      const next = { ...route.query }
      delete next.section
      router.replace({ query: next })
    }
  }

  function setField(field, value) {
    form.value = { ...form.value, [field]: value }
    if (formErrors.value[field]) {
      const next = { ...formErrors.value }
      delete next[field]
      formErrors.value = next
    }
  }

  const fieldsDirty = computed(
    () => Boolean(panel.value.section) && JSON.stringify(form.value) !== fieldsFilled.value,
  )

  /** The fields as typed, as the server takes them; or the reasons they are not ready. */
  function fieldsToSave() {
    const value = form.value
    const saved = panel.value.section ?? {}
    const number = String(value.section_number ?? '').trim()
    // A new component starts its own numbering, unless a number was typed for it.
    const renumber =
      value.component !== saved.component && number === String(saved.section_number ?? '')
    const errors = {}
    const capacity = Number(value.capacity)
    if (!String(value.section_name ?? '').trim()) errors.section_name = 'required'
    if (!Number.isInteger(capacity) || capacity < 1 || capacity > 1000) errors.capacity = 'range'
    if (value.section_number && !/^[A-Za-z0-9]{1,5}$/.test(String(value.section_number))) {
      errors.section_number = 'format'
    }
    for (const field of ['meetings_per_week', 'meeting_minutes']) {
      const raw = value[field]
      if (raw === '' || raw === null) continue
      const n = Number(raw)
      const [min, max] = field === 'meetings_per_week' ? [1, 12] : [15, 480]
      if (!Number.isInteger(n) || n < min || n > max) errors[field] = 'range'
    }
    if (Object.keys(errors).length) return { errors }
    const blank = (raw) => (raw === '' || raw === null ? null : Number(raw))
    return {
      fields: {
        section_name: String(value.section_name).trim(),
        section_number: renumber ? null : number || null,
        component: value.component,
        capacity,
        parent_section_id: value.component === 'theory' ? null : value.parent_section_id || null,
        delivery_mode: value.delivery_mode,
        language: value.language,
        restrictions: {
          programs: value.programs,
          levels: value.levels,
          gender: value.gender || null,
        },
        meetings_per_week: blank(value.meetings_per_week),
        meeting_minutes: blank(value.meeting_minutes),
        notes: String(value.notes ?? '').trim() || null,
      },
    }
  }

  /**
   * The panel after a change: the part just saved filled again from the
   * server, and the other parts too unless they hold edits not yet saved.
   */
  async function afterChange(section, message, saved = '') {
    toast.success(message)
    const keepFields = saved !== 'fields' && fieldsDirty.value
    const keepTeachers = saved !== 'teachers' && teachersDirty.value
    panel.value = { ...panel.value, busy: '', section }
    if (!keepFields) fillFields(section)
    if (!keepTeachers) fillTeachers(section)
    await reload()
  }

  async function saveFields() {
    const section = panel.value.section
    if (!section || panel.value.busy) return
    const checked = fieldsToSave()
    if (checked.errors) {
      formErrors.value = checked.errors
      return
    }
    panel.value = { ...panel.value, busy: 'save' }
    try {
      const result = await sectionsService.update(section.id, checked.fields)
      const removed = result.removed
      await afterChange(
        result.section,
        removed
          ? t(countKey(`${KEY}.toasts.savedRemoved`, removed), { count: removed })
          : t(`${KEY}.toasts.saved`, { name: result.section.section_name ?? '' }),
        'fields',
      )
    } catch (error) {
      panel.value = { ...panel.value, busy: '' }
      const fields = fieldErrors(error)
      if (Object.keys(fields).length) {
        formErrors.value = fields
      } else {
        toast.error(actionError(error, 'save'))
      }
    }
  }

  /* ---- Its teachers ---------------------------------------------------------------------------- */

  const picker = ref({ query: '', loading: false, results: [] })
  let pickerTimer = 0
  let pickerRun = 0

  async function searchTeachers(text) {
    const section = panel.value.section
    if (!section) return
    const run = ++pickerRun
    picker.value = { ...picker.value, loading: true }
    try {
      const results = await sectionsService.teacherOptions(section.id, text.trim())
      if (run === pickerRun) picker.value = { ...picker.value, loading: false, results }
    } catch {
      if (run === pickerRun) picker.value = { ...picker.value, loading: false, results: [] }
    }
  }

  function setPickerQuery(text) {
    picker.value = { ...picker.value, query: text }
    window.clearTimeout(pickerTimer)
    pickerTimer = window.setTimeout(() => searchTeachers(text), 250)
  }

  onBeforeUnmount(() => window.clearTimeout(pickerTimer))

  function addTeacher(option) {
    if (teachers.value.some((teacher) => teacher.instructor_id === option.id)) return
    teachers.value = [
      ...teachers.value,
      {
        instructor_id: option.id,
        name: option.name,
        name_en: option.name_en,
        role: teachers.value.some((teacher) => teacher.role === 'primary')
          ? 'co_instructor'
          : 'primary',
        load_share: 1,
        qualified: option.qualified,
        hours: option.hours,
        max_hours: option.max_hours,
      },
    ]
    teacherError.value = ''
  }

  function setTeacher(index, field, value) {
    teachers.value = teachers.value.map((teacher, i) => {
      if (i === index) return { ...teacher, [field]: value }
      // One primary teacher: naming another moves the one before to co-instructor.
      if (field === 'role' && value === 'primary' && teacher.role === 'primary') {
        return { ...teacher, role: 'co_instructor' }
      }
      return teacher
    })
    teacherError.value = ''
  }

  function removeTeacher(index) {
    teachers.value = teachers.value.filter((_, i) => i !== index)
    teacherError.value = ''
  }

  const teachersDirty = computed(() => {
    const section = panel.value.section
    if (!section) return false
    const before = (section.teachers ?? []).map(
      (t) => `${t.instructor_id}|${t.role}|${Number(t.load_share)}`,
    )
    const after = teachers.value.map((t) => `${t.instructor_id}|${t.role}|${Number(t.load_share)}`)
    return before.join(',') !== after.join(',')
  })

  async function saveTeachers() {
    const section = panel.value.section
    if (!section || panel.value.busy) return
    if (teachers.value.length && !teachers.value.some((teacher) => teacher.role === 'primary')) {
      teacherError.value = t(`${KEY}.panel.teachers.needPrimary`)
      return
    }
    panel.value = { ...panel.value, busy: 'teachers' }
    try {
      const result = await sectionsService.setTeachers(
        section.id,
        teachers.value.map((teacher) => ({
          instructor_id: teacher.instructor_id,
          role: teacher.role,
          load_share: Math.round(Number(teacher.load_share) * 100) / 100,
        })),
      )
      const parts = [t(`${KEY}.toasts.teachersSaved`)]
      if (result.moved)
        parts.push(t(countKey(`${KEY}.toasts.moved`, result.moved), { count: result.moved }))
      if (result.removed)
        parts.push(t(countKey(`${KEY}.toasts.removed`, result.removed), { count: result.removed }))
      await afterChange(result.section, parts.join(' '), 'teachers')
    } catch (error) {
      panel.value = { ...panel.value, busy: '' }
      teacherError.value = actionError(error, 'teachers')
    }
  }

  /* ---- Where it stands ------------------------------------------------------------------------ */

  /** Planned, open or closed for registration; cancelling has its own way. */
  async function setStatus(status) {
    const section = panel.value.section
    if (!section || panel.value.busy || section.status === status) return
    panel.value = { ...panel.value, busy: 'status' }
    try {
      const result = await sectionsService.update(section.id, { status })
      await afterChange(
        result.section,
        t(`${KEY}.toasts.status.${status}`, { name: result.section.section_name ?? '' }),
      )
    } catch (error) {
      panel.value = { ...panel.value, busy: '' }
      toast.error(actionError(error, 'status'))
    }
  }

  /* ---- Cancelling, restoring, deleting -------------------------------------------------------- */

  const cancelDialog = ref({ open: false, reason: '', error: '' })
  const askDelete = ref(false)

  function askCancel() {
    cancelDialog.value = { open: true, reason: '', error: '' }
  }

  async function confirmCancel() {
    const section = panel.value.section
    const reason = cancelDialog.value.reason.trim()
    if (!section) return
    if (!reason) {
      cancelDialog.value = { ...cancelDialog.value, error: t(`${KEY}.cancelDialog.needReason`) }
      return
    }
    cancelDialog.value = { ...cancelDialog.value, open: false }
    panel.value = { ...panel.value, busy: 'cancel' }
    try {
      const result = await sectionsService.cancel(section.id, reason)
      await afterChange(
        result.section,
        result.removed
          ? t(countKey(`${KEY}.toasts.cancelledRemoved`, result.removed), { count: result.removed })
          : t(`${KEY}.toasts.cancelled`, { name: result.section.section_name ?? '' }),
      )
    } catch (error) {
      panel.value = { ...panel.value, busy: '' }
      toast.error(actionError(error, 'cancel'))
    }
  }

  async function restore() {
    const section = panel.value.section
    if (!section || panel.value.busy) return
    panel.value = { ...panel.value, busy: 'restore' }
    try {
      const saved = await sectionsService.restore(section.id)
      await afterChange(saved, t(`${KEY}.toasts.restored`, { name: saved.section_name ?? '' }))
    } catch (error) {
      panel.value = { ...panel.value, busy: '' }
      toast.error(actionError(error, 'restore'))
    }
  }

  async function remove() {
    askDelete.value = false
    const section = panel.value.section
    if (!section || panel.value.busy) return
    panel.value = { ...panel.value, busy: 'delete' }
    try {
      const removed = await sectionsService.remove(section.id)
      toast.success(
        removed
          ? t(countKey(`${KEY}.toasts.deletedRemoved`, removed), { count: removed })
          : t(`${KEY}.toasts.deleted`, { name: section.section_name ?? '' }),
      )
      panel.value = { open: false, loading: false, error: '', section: null, busy: '' }
      await reload()
    } catch (error) {
      panel.value = { ...panel.value, busy: '' }
      toast.error(actionError(error, 'delete'))
    }
  }

  return {
    loading,
    turning,
    loadError,
    data,
    term,
    terms,
    counts,
    closed,
    can,
    busy,
    sections,
    courses,
    chipCounts,
    departments,
    missing,
    copyable,
    filter,
    component,
    department,
    query,
    reload,
    switchTerm,
    clearFilters,
    batch,
    addSection,
    panel,
    panelSection,
    form,
    formErrors,
    teachers,
    teacherError,
    teachersDirty,
    fieldsDirty,
    picker,
    openSection,
    closeSection,
    setField,
    saveFields,
    setPickerQuery,
    searchTeachers,
    addTeacher,
    setTeacher,
    removeTeacher,
    saveTeachers,
    setStatus,
    cancelDialog,
    askCancel,
    confirmCancel,
    restore,
    askDelete,
    remove,
  }
}
