import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import {
  instructorsService,
  mapApiInstructorToRow,
} from '@/features/instructors/api/instructors.service'
import { useOrganizationStore } from '@/features/organization/model/stores/organization.store'
import { useSpecialitiesStore } from '@/features/specialities/model/stores/specialities.store'

export const useInstructorsStore = defineStore('instructors', () => {
  const instructors = ref([])
  const initialized = ref(false)
  const loading = ref(false)
  const loadError = ref(false)
  let loadPromise = null

  const instructorsCount = computed(() => instructors.value.length)
  const activeInstructorsCount = computed(
    () => instructors.value.filter((row) => row.is_active !== false).length,
  )
  const inactiveInstructorsCount = computed(
    () => instructorsCount.value - activeInstructorsCount.value,
  )

  async function refresh() {
    loading.value = true
    loadError.value = false
    try {
      // The structure and the specializations name what each row belongs to.
      const organization = useOrganizationStore()
      const specialities = useSpecialitiesStore()
      const [rows] = await Promise.all([
        instructorsService.getInstructorsRaw(),
        organization.ensureInitialized(),
        specialities.ensureInitialized(),
      ])
      // Flattened here so every screen reads instructors the same way.
      instructors.value = rows.map((row) =>
        mapApiInstructorToRow(row, organization.faculties ?? []),
      )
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
    instructorsCount,
    activeInstructorsCount,
    inactiveInstructorsCount,
    refresh,
    ensureInitialized,
    saveInstructor,
    removeInstructor,
  }
})
