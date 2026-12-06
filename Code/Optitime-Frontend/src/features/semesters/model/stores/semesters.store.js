import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { semestersService } from '@/features/semesters/api/semesters.service'

function createEmptyDraft() {
  return {
    code: '',
    name: '',
    academic_year: '',
    start_date: '',
    end_date: '',
    is_active: false,
  }
}

/**
 * Semesters, with what each term holds.
 *
 * The timetable board and the management reports read `semesters` and
 * `ensureInitialized` from here, so those keep their names. Failures are thrown
 * rather than swallowed: a load that went wrong used to leave every screen
 * believing there was no semester at all.
 */
export const useSemestersStore = defineStore('semesters', () => {
  const semesters = ref([])
  const initialized = ref(false)
  const loading = ref(false)
  const loadError = ref(false)
  let loadPromise = null

  const semestersCount = computed(() => semesters.value.length)
  const activeSemestersCount = computed(
    () => semesters.value.filter((item) => item.is_active).length,
  )
  const inactiveSemestersCount = computed(() => semestersCount.value - activeSemestersCount.value)
  /** The one term every other screen works inside. */
  const currentSemester = computed(() => semesters.value.find((item) => item.is_active) ?? null)

  async function refresh() {
    loading.value = true
    loadError.value = false
    try {
      semesters.value = await semestersService.getSemesters()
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

  function buildDraftFromSemester(semester) {
    return {
      code: semester?.code ?? '',
      name: semester?.name ?? '',
      academic_year: semester?.academic_year ?? '',
      start_date: semester?.start_date ?? '',
      end_date: semester?.end_date ?? '',
      is_active: semester?.is_active === true,
    }
  }

  /**
   * Throws the API error on failure; the caller turns it into a message.
   *
   * @returns {Promise<object>} the saved row
   */
  async function saveSemester(id, draft) {
    const saved = await semestersService.saveSemester(id, draft)
    // Making one current switches the others off, so every row's state is stale.
    if (saved.is_active) {
      await refresh()
      return semesters.value.find((item) => item.id === saved.id) ?? saved
    }
    semesters.value = id
      ? semesters.value.map((item) => (item.id === id ? saved : item))
      : [...semesters.value, saved]
    return saved
  }

  /**
   * Throws the API error on failure.
   *
   * @returns {Promise<number>} how many other semesters were switched off
   */
  async function makeCurrent(id) {
    const { switchedOff } = await semestersService.makeCurrent(id)
    await refresh()
    return switchedOff
  }

  /** Throws the API error on failure. */
  async function deleteSemester(id) {
    await semestersService.deleteSemester(id)
    semesters.value = semesters.value.filter((item) => item.id !== id)
    return true
  }

  function resetCache() {
    semesters.value = []
    initialized.value = false
    loadError.value = false
  }

  return {
    semesters,
    initialized,
    loading,
    loadError,
    semestersCount,
    activeSemestersCount,
    inactiveSemestersCount,
    currentSemester,
    refresh,
    ensureInitialized,
    createEmptyDraft,
    buildDraftFromSemester,
    saveSemester,
    makeCurrent,
    deleteSemester,
    resetCache,
  }
})
