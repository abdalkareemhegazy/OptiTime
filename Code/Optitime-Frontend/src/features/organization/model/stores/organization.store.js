import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { organizationService } from '@/features/organization/api/organization.service'
import { DEFAULT_FACULTY_COLOR, safeColor } from '@/features/organization/lib/orgStructure'

export const useOrganizationStore = defineStore('organization', () => {
  const faculties = ref([])
  // Departments whose faculty is gone; shown so they can be moved, not lost.
  const orphanDepartments = ref([])
  const initialized = ref(false)
  const loading = ref(false)
  const loadError = ref(false)
  let loadPromise = null

  const departments = computed(() => faculties.value.flatMap((faculty) => faculty.departments))

  async function refresh() {
    loading.value = true
    loadError.value = false
    try {
      const structure = await organizationService.getStructure()
      faculties.value = structure.faculties
      orphanDepartments.value = structure.orphans
      initialized.value = true
      return true
    } catch {
      loadError.value = true
      return false
    } finally {
      loading.value = false
    }
  }

  function ensureInitialized() {
    if (initialized.value) return Promise.resolve(true)
    if (!loadPromise) loadPromise = refresh().finally(() => (loadPromise = null))
    return loadPromise
  }

  function facultyPayload(draft) {
    return {
      code: draft.code.trim().toLowerCase(),
      name_ar: draft.name_ar.trim(),
      name_en: draft.name_en.trim(),
      graduation_hours: Number(draft.graduation_hours) || 0,
      studying_level: Number(draft.studying_level) || 1,
      color: safeColor(draft.color),
      icon_url: draft.icon_url || '',
      is_active: Boolean(draft.is_active),
    }
  }

  function departmentPayload(draft) {
    return {
      faculty_id: draft.faculty_id,
      code: draft.code.trim().toLowerCase(),
      name_ar: draft.name_ar.trim(),
      name_en: draft.name_en.trim(),
      icon_url: draft.icon_url || '',
      is_active: Boolean(draft.is_active),
    }
  }

  /**
   * Each of these throws the API error on failure, for the caller to turn into
   * a message, and reloads afterwards so the counts stay honest.
   */
  async function saveFaculty(id, draft) {
    const payload = facultyPayload(draft)
    const saved = id
      ? await organizationService.updateFaculty(id, payload)
      : await organizationService.createFaculty(payload)
    await refresh()
    return saved
  }

  async function saveDepartment(id, draft) {
    const payload = departmentPayload(draft)
    const saved = id
      ? await organizationService.updateDepartment(id, payload)
      : await organizationService.createDepartment(payload)
    await refresh()
    return saved
  }

  /**
   * Blank drafts and one-step creation, used by the short forms on the
   * instructor and user pages. They return the created row, or false when the
   * draft is missing a name or a code.
   */
  function createEmptyFacultyDraft() {
    return {
      code: '',
      name_ar: '',
      name_en: '',
      graduation_hours: 0,
      studying_level: 4,
      color: DEFAULT_FACULTY_COLOR,
      icon_url: '',
      is_active: true,
    }
  }

  function createEmptyDepartmentDraft() {
    return { code: '', name_ar: '', name_en: '', icon_url: '', is_active: true }
  }

  function isComplete(draft) {
    return Boolean(
      String(draft.code).trim() && String(draft.name_ar).trim() && String(draft.name_en).trim(),
    )
  }

  async function createFacultyFromDraft(draft) {
    if (!isComplete(draft)) return false
    return saveFaculty(null, draft)
  }

  async function createDepartmentFromDraft(facultyId, draft) {
    if (!facultyId || !isComplete(draft)) return false
    return saveDepartment(null, { ...draft, faculty_id: facultyId })
  }

  async function removeFaculty(id) {
    await organizationService.deleteFaculty(id)
    await refresh()
  }

  async function removeDepartment(id) {
    await organizationService.deleteDepartment(id)
    await refresh()
  }

  return {
    faculties,
    departments,
    orphanDepartments,
    initialized,
    loading,
    loadError,
    refresh,
    ensureInitialized,
    saveFaculty,
    saveDepartment,
    createEmptyFacultyDraft,
    createEmptyDepartmentDraft,
    createFacultyFromDraft,
    createDepartmentFromDraft,
    removeFaculty,
    removeDepartment,
  }
})
