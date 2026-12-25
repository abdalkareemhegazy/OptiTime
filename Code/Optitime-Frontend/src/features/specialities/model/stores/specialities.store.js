import { defineStore } from 'pinia'
import { shallowRef } from 'vue'
import { useShelf } from '@/api/useShelf'
import { specialitiesService } from '@/features/specialities/api/specialities.service'

const NOTHING = { specialities: [], faculties: [] }

/**
 * The specialities, with who holds each and where they teach, and the
 * colleges their departments are named by.
 *
 * A teacher's file adds one that is missing with `saveSpeciality`.
 */
export const useSpecialitiesStore = defineStore('specialities', () => {
  const specialities = shallowRef([])
  const faculties = shallowRef([])

  const { initialized, loading, loadError, refresh, ensureInitialized } = useShelf(
    specialitiesService.register,
    (answer) => {
      specialities.value = answer.specialities
      faculties.value = answer.faculties
    },
    NOTHING,
  )

  /**
   * Throws the API error on failure; the caller turns it into words.
   *
   * @returns {Promise<object>} the saved one
   */
  async function saveSpeciality(id, draft) {
    const saved = await specialitiesService.save(id, draft)
    await refresh()
    return saved
  }

  /**
   * Throws the API error on failure.
   *
   * @returns {Promise<number>} the teachers moved to another speciality
   */
  async function deleteSpeciality(id, moveTo = '') {
    const moved = await specialitiesService.remove(id, moveTo)
    await refresh()
    return moved
  }

  return {
    specialities,
    faculties,
    initialized,
    loading,
    loadError,
    refresh,
    ensureInitialized,
    saveSpeciality,
    deleteSpeciality,
  }
})
