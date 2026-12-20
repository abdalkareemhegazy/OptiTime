import { defineStore } from 'pinia'
import { computed, shallowRef } from 'vue'
import { useShelf } from '@/api/useShelf'
import { organizationService } from '@/features/organization/api/organization.service'
import { useAuthStore } from '@/store/auth.store'

/**
 * The faculties with their departments, for the pages that file things under
 * them: the rooms, the courses, the people, the timetable. The structure page
 * keeps them (structure.store).
 */
export const useOrganizationStore = defineStore('organization', () => {
  const faculties = shallowRef([])
  // Departments whose faculty is gone; shown so they can be moved, not lost.
  const orphanDepartments = shallowRef([])

  const departments = computed(() => faculties.value.flatMap((faculty) => faculty.departments))

  const { initialized, loading, loadError, refresh, ensureInitialized } = useShelf(
    (get) => {
      const auth = useAuthStore()
      const may = {
        faculties: auth.hasPermission('faculties.view'),
        departments: auth.hasPermission('departments.view'),
      }
      return organizationService.getStructure(may, get)
    },
    (structure) => {
      faculties.value = structure.faculties
      orphanDepartments.value = structure.orphans
    },
    { faculties: [], orphans: [] },
  )

  return {
    faculties,
    departments,
    orphanDepartments,
    initialized,
    loading,
    loadError,
    refresh,
    ensureInitialized,
  }
})
