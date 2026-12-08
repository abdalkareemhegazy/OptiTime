import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { constraintsService } from '@/features/constraints/api/constraints.service'
import {
  DAY_VALUES,
  HARD_RULES,
  SOFT_RULES,
  decorateSettings,
  toApiPayload,
} from '@/features/constraints/lib/constraintCatalogue'

/** What a fresh installation would be given, used by "restore defaults". */
export function defaultSettings() {
  return decorateSettings({
    day_start: '08:00',
    day_end: '16:00',
    step_minutes: 30,
    gap_minutes: 0,
    max_daily_lectures: 4,
    capacity_threshold: 90,
    hard_constraints: HARD_RULES.map((rule) => ({
      key: rule.key,
      // The two limit rules say whether a number is a wall; the rest are walls.
      enabled: !rule.limit,
      stored: true,
    })),
    soft_constraints: SOFT_RULES.map((rule) => ({
      key: rule.key,
      enabled: true,
      weight: 1,
      stored: true,
    })),
    study_days: DAY_VALUES.map((value) => ({
      value,
      enabled: !['fri', 'sat'].includes(value),
    })),
    break_times: [{ key: 'lunch_break', start: '12:00', end: '13:00', enabled: true }],
  })
}

/**
 * The scheduling rules, as one saved settings row.
 *
 * A failed load used to be swallowed and replaced with the built-in defaults,
 * so the page showed rules nobody had saved as though they were live. It now
 * says it could not load, and the page offers to try again.
 */
export const useConstraintsStore = defineStore('constraints', () => {
  const saved = ref(null)
  const initialized = ref(false)
  const loading = ref(false)
  const loadError = ref(false)
  const saving = ref(false)
  let loadPromise = null

  const settings = computed(() => saved.value)

  async function refresh() {
    loading.value = true
    loadError.value = false
    try {
      const raw = await constraintsService.getCurrent()
      if (!raw) throw new Error('empty settings')
      saved.value = decorateSettings(raw)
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

  /**
   * Throws the API error on failure; the caller turns it into a message.
   *
   * @returns {Promise<object>} the settings as the server stored them
   */
  async function save(draft) {
    saving.value = true
    try {
      const raw = await constraintsService.updateCurrent(toApiPayload(draft))
      if (raw) saved.value = decorateSettings(raw)
      return saved.value
    } finally {
      saving.value = false
    }
  }

  function resetCache() {
    saved.value = null
    initialized.value = false
    loadError.value = false
  }

  return {
    settings,
    initialized,
    loading,
    loadError,
    saving,
    refresh,
    ensureInitialized,
    save,
    resetCache,
  }
})
