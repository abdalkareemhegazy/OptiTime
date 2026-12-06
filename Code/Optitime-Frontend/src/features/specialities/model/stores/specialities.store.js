import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { specialitiesService } from '@/features/specialities/api/specialities.service'

function createEmptyDraft() {
  return {
    code: '',
    name_ar: '',
    name_en: '',
    is_active: true,
  }
}

/**
 * Specialities, with the teaching staff standing on each one.
 *
 * The instructors page reads `specialities`, `ensureInitialized` and
 * `createEmptyDraft` from here and adds one without leaving its panel, so those
 * keep their names. Failures are thrown rather than swallowed: a load that went
 * wrong used to leave the page looking like an empty directory for good.
 */
export const useSpecialitiesStore = defineStore('specialities', () => {
  const specialities = ref([])
  const initialized = ref(false)
  const loading = ref(false)
  const loadError = ref(false)
  let loadPromise = null

  const specialitiesCount = computed(() => specialities.value.length)
  const activeSpecialitiesCount = computed(
    () => specialities.value.filter((item) => item.is_active).length,
  )
  const inactiveSpecialitiesCount = computed(
    () => specialitiesCount.value - activeSpecialitiesCount.value,
  )

  async function refresh() {
    loading.value = true
    loadError.value = false
    try {
      specialities.value = await specialitiesService.getSpecialities()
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

  function buildDraftFromSpeciality(speciality) {
    return {
      code: speciality?.code ?? '',
      name_ar: speciality?.name_ar ?? '',
      name_en: speciality?.name_en ?? '',
      is_active: speciality?.is_active !== false,
    }
  }

  /**
   * Throws the API error on failure; the caller turns it into a message.
   *
   * @returns {Promise<object>} the saved row
   */
  async function saveSpeciality(id, draft) {
    const saved = await specialitiesService.saveSpeciality(id, draft)
    specialities.value = id
      ? specialities.value.map((item) => (item.id === id ? saved : item))
      : [...specialities.value, saved]
    return saved
  }

  /** Kept for the instructors panel, which adds a speciality inline. */
  async function createSpecialityFromDraft(draft) {
    const code = String(draft?.code ?? '').trim()
    const nameAr = String(draft?.name_ar ?? '').trim()
    const nameEn = String(draft?.name_en ?? '').trim()
    if (!code || !nameAr || !nameEn) return null
    return saveSpeciality(null, draft)
  }

  async function updateSpecialityFromDraft(specialityId, draft) {
    if (!specialityId) return null
    return saveSpeciality(specialityId, draft)
  }

  /**
   * Throws the API error on failure.
   *
   * @returns {Promise<number>} teaching staff moved to another speciality
   */
  async function deleteSpeciality(specialityId, options = {}) {
    const moved = await specialitiesService.deleteSpeciality(specialityId, options)
    specialities.value = specialities.value.filter((item) => item.id !== specialityId)
    // The staff landed somewhere else, so that row's counts are stale.
    if (moved > 0) await refresh()
    return moved
  }

  function resetCache() {
    specialities.value = []
    initialized.value = false
    loadError.value = false
  }

  return {
    specialities,
    initialized,
    loading,
    loadError,
    specialitiesCount,
    activeSpecialitiesCount,
    inactiveSpecialitiesCount,
    refresh,
    ensureInitialized,
    createEmptyDraft,
    buildDraftFromSpeciality,
    saveSpeciality,
    createSpecialityFromDraft,
    updateSpecialityFromDraft,
    deleteSpeciality,
    resetCache,
  }
})
