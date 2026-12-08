import { computed, ref } from 'vue'
import { defineStore } from 'pinia'
import { systemService } from '@/features/system/api/system.service'

const REFRESH_MS = 5 * 60 * 1000

/**
 * What the server tells anyone, signed in or not (`/system/status`): the
 * public settings (institution name, the password rule, upload limits) and
 * whether the system is, or soon will be, closed for maintenance.
 *
 * Read once at start-up and every few minutes after; a GEN_MAINTENANCE
 * refusal from any request updates it at once.
 */
export const useSystemStatusStore = defineStore('systemStatus', () => {
  const settings = ref({})
  const maintenance = ref({ active: false, scheduled: false })
  const loadedAt = ref(0)
  /** False when the last attempt could not reach the server at all. */
  const reachable = ref(true)
  let timer = null

  const passwordMinLength = computed(
    () => Number(settings.value['security.password_min_length']) || 8,
  )
  const maintenanceActive = computed(() => Boolean(maintenance.value.active))
  const maintenanceScheduled = computed(() => Boolean(maintenance.value.scheduled))

  function institutionName(locale) {
    const ar = String(settings.value['app.institution_name_ar'] || '')
    const en = String(settings.value['app.institution_name_en'] || '')
    return locale === 'en' ? en || ar : ar || en
  }

  function maintenanceMessage(locale) {
    const ar = String(maintenance.value.message_ar || '')
    const en = String(maintenance.value.message_en || '')
    return locale === 'en' ? en || ar : ar || en
  }

  async function refresh() {
    try {
      const data = await systemService.getStatus()
      settings.value = data.settings ?? {}
      maintenance.value = data.maintenance ?? { active: false, scheduled: false }
      loadedAt.value = Date.now()
      reachable.value = true
    } catch (error) {
      // The status is a courtesy: without it the screens use their defaults.
      // No status code means the request never got an answer.
      reachable.value = Boolean(error?.status)
    }
    return maintenance.value
  }

  /** Called when a request was turned away for maintenance. */
  function markClosed(details = {}) {
    maintenance.value = {
      ...maintenance.value,
      active: true,
      scheduled: false,
      ends_at: details.ends_at ?? maintenance.value.ends_at ?? null,
      message_ar: details.message_ar ?? maintenance.value.message_ar ?? '',
      message_en: details.message_en ?? maintenance.value.message_en ?? '',
    }
  }

  function applyMaintenance(state) {
    maintenance.value = { ...maintenance.value, ...state }
  }

  function startPolling() {
    if (timer || typeof window === 'undefined') return
    timer = window.setInterval(refresh, REFRESH_MS)
    window.addEventListener('focus', onFocus)
  }

  function onFocus() {
    if (Date.now() - loadedAt.value > 60 * 1000) refresh()
  }

  return {
    settings,
    maintenance,
    passwordMinLength,
    maintenanceActive,
    maintenanceScheduled,
    reachable,
    institutionName,
    maintenanceMessage,
    refresh,
    markClosed,
    applyMaintenance,
    startPolling,
  }
})
