import { defineStore } from 'pinia'
import { shallowRef } from 'vue'
import { useShelf } from '@/api/useShelf'
import {
  instructorsService,
  mapApiInstructorToRow,
} from '@/features/instructors/api/instructors.service'
import { useOrganizationStore } from '@/features/organization/model/stores/organization.store'
import { useSpecialitiesStore } from '@/features/specialities/model/stores/specialities.store'
import { codeText } from '@/lib/names'

export const useInstructorsStore = defineStore('instructors', () => {
  const instructors = shallowRef([])

  const { initialized, loading, loadError, refresh, ensureInitialized } = useShelf(
    async (get) => {
      // The structure and the specializations name what each row belongs to.
      const organization = useOrganizationStore()
      const specialities = useSpecialitiesStore()
      const [rows] = await Promise.all([
        instructorsService.getInstructorsRaw(get),
        organization.ensureInitialized(),
        specialities.ensureInitialized(),
      ])
      const names = {
        facultyOf: new Map(
          organization.faculties.flatMap((faculty) =>
            (faculty.departments ?? []).map((department) => [department.id, faculty.id]),
          ),
        ),
        specialities: new Map(specialities.specialities.map((item) => [item.id, item])),
      }
      return rows.map((row) => mapApiInstructorToRow(row, names))
    },
    (rows) => (instructors.value = rows),
  )

  function payloadFrom(draft, { includePassword }) {
    const payload = {
      full_name: draft.name.trim(),
      email: draft.email.trim().toLowerCase(),
      specialization_id: draft.specialization_id,
      min_work_hours_per_week: Number(draft.min_work_hours_per_week) || 0,
      max_work_hours_per_week: Number(draft.max_work_hours_per_week) || 0,
      department_id: draft.department_id || null,
      is_active: Boolean(draft.is_active),
    }
    if (includePassword && draft.password) payload.password = draft.password
    // Left blank, the server issues the next number (or keeps the one it has).
    const number = codeText(draft.employee_number)
    if (number) payload.employee_number = number
    return payload
  }

  /** Throws the API error on failure; the caller turns it into a message. */
  async function saveInstructor(id, draft) {
    const payload = payloadFrom(draft, { includePassword: !id || Boolean(draft.password) })
    const saved = id
      ? await instructorsService.updateInstructor(id, payload)
      : await instructorsService.createInstructor(payload)
    await refresh()
    return saved
  }

  async function removeInstructor(id) {
    await instructorsService.deleteInstructor(id)
    await refresh()
  }

  return {
    instructors,
    initialized,
    loading,
    loadError,
    refresh,
    ensureInitialized,
    saveInstructor,
    removeInstructor,
  }
})
