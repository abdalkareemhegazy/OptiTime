import { defineStore } from 'pinia'
import { computed, ref, shallowRef } from 'vue'
import { systemService } from '@/features/system/api/system.service'

/** How long a loaded copy is used before it is asked for again. */
const FRESH_FOR_MS = 5 * 60 * 1000

/**
 * The colleges and their departments, as anyone signed in may read them
 * (`/lookups`).
 *
 * The dropdowns use it to put a department under its college, whatever the
 * page and whoever reads it: the organization screens' own lists need the
 * permissions to manage colleges and departments, these do not. A copy older
 * than a few minutes is asked for again on the next use; the server answers
 * `304` when nothing changed, and the old copy stays shown meanwhile.
 */
export const useLookupsStore = defineStore('lookups', () => {
  const faculties = shallowRef([])
  const departments = shallowRef([])
  const initialized = ref(false)
  let loadedAt = 0
  let loadPromise = null

  const facultyById = computed(
    () => new Map(faculties.value.map((faculty) => [String(faculty.id), faculty])),
  )
  const departmentById = computed(
    () => new Map(departments.value.map((department) => [String(department.id), department])),
  )

  async function refresh() {
    try {
      const data = await systemService.getLookups()
      faculties.value = Array.isArray(data.faculties) ? data.faculties : []
      departments.value = Array.isArray(data.departments) ? data.departments : []
      initialized.value = true
      loadedAt = Date.now()
      return true
    } catch {
      return false
    }
  }

  /** Loads once, and again when the copy is old; never throws. */
  function ensureLoaded() {
    if (initialized.value && Date.now() - loadedAt < FRESH_FOR_MS) return Promise.resolve(true)
    if (!loadPromise) loadPromise = refresh().finally(() => (loadPromise = null))
    return loadPromise
  }

  /** The college a department belongs to, or null. */
  function facultyOfDepartment(departmentId) {
    const department = departmentById.value.get(String(departmentId ?? ''))
    return department ? (facultyById.value.get(String(department.faculty_id ?? '')) ?? null) : null
  }

  return {
    faculties,
    departments,
    initialized,
    facultyById,
    departmentById,
    ensureLoaded,
    refresh,
    facultyOfDepartment,
  }
})
