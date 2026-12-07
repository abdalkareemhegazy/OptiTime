import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { useOrganizationStore } from '@/features/organization/model/stores/organization.store'
import {
  mapApiStudentToRow,
  studentsService,
  toApiPayload,
} from '@/features/students/api/students.service'

export const useStudentsStore = defineStore('students', () => {
  const students = ref([])
  const initialized = ref(false)
  const loading = ref(false)
  const loadError = ref(false)
  let loadPromise = null

  const studentsCount = computed(() => students.value.length)
  const activeStudentsCount = computed(
    () => students.value.filter((row) => row.is_active !== false).length,
  )
  const inactiveStudentsCount = computed(() => studentsCount.value - activeStudentsCount.value)

  async function refresh() {
    loading.value = true
    loadError.value = false
    try {
      // The structure names the faculty each student belongs to, and carries the
      // graduation hours their progress is measured against.
      const organization = useOrganizationStore()
      const [rows] = await Promise.all([
        studentsService.getStudentsRaw(),
        organization.ensureInitialized(),
      ])
      students.value = rows.map((row) => mapApiStudentToRow(row, organization.faculties ?? []))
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

  /** Throws the API error on failure; the caller turns it into a message. */
  async function saveStudent(id, draft) {
    const payload = toApiPayload(draft, { creating: !id })
    const saved = id
      ? await studentsService.updateStudent(id, payload)
      : await studentsService.createStudent(payload)
    await refresh()
    return saved
  }

  async function removeStudent(id) {
    await studentsService.deleteStudent(id)
    await refresh()
  }

  return {
    students,
    initialized,
    loading,
    loadError,
    studentsCount,
    activeStudentsCount,
    inactiveStudentsCount,
    refresh,
    ensureInitialized,
    saveStudent,
    removeStudent,
  }
})
