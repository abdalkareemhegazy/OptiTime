import { computed, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import { apiErrorCode, describeApiError } from '@/lib/apiErrors'
import { systemService } from '@/features/system/api/system.service'
import { useSystemStatusStore } from '@/features/system/model/stores/systemStatus.store'
import { useAuthStore } from '@/store/auth.store'

const KEY = 'system.settings'

/** "2026-09-22T10:00:00Z" → the value a datetime-local input shows, in local time. */
export function toLocalInput(iso) {
  if (!iso) return ''
  const date = new Date(iso)
  if (Number.isNaN(date.getTime())) return ''
  const pad = (n) => String(n).padStart(2, '0')
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`
}

/** A datetime-local value (local time) → ISO with the offset, or '' when empty. */
export function fromLocalInput(value) {
  if (!value) return ''
  const date = new Date(value)
  return Number.isNaN(date.getTime()) ? '' : date.toISOString()
}

function sameValue(a, b) {
  return JSON.stringify(a ?? null) === JSON.stringify(b ?? null)
}

/**
 * The system settings screen: every group as the server describes it, a
 * draft per group, and the maintenance switch.
 */
export function useSystemSettingsPage() {
  const { t } = useI18n()
  const toast = useToast()
  const authStore = useAuthStore()
  const statusStore = useSystemStatusStore()

  const groups = ref([])
  const drafts = reactive({})
  const fieldErrors = reactive({})
  const loading = ref(false)
  const loadError = ref('')
  const savingGroup = ref('')
  const savedGroup = ref('')

  const canManage = computed(() => authStore.hasPermission('settings.manage'))

  const maintenance = ref({})
  const maintenanceDraft = reactive({
    mode: 'off',
    startsAt: '',
    endsAt: '',
    messageAr: '',
    messageEn: '',
  })
  const maintenanceErrors = reactive({})
  const savingMaintenance = ref(false)
  // Until the server has said how things stand, the maintenance controls stay
  // off: acting on an empty draft would close the system with no message, or
  // "reopen" a system that looks open only because nothing has loaded yet.
  const maintenanceReady = ref(false)

  function draftFrom(group) {
    return Object.fromEntries(group.settings.map((s) => [s.key, structuredClone(s.value ?? null)]))
  }

  function setMaintenanceDraft(state) {
    maintenance.value = state
    maintenanceDraft.mode = state.enabled ? 'on' : state.starts_at ? 'window' : 'off'
    maintenanceDraft.startsAt = toLocalInput(state.starts_at)
    maintenanceDraft.endsAt = toLocalInput(state.ends_at)
    maintenanceDraft.messageAr = state.message_ar || ''
    maintenanceDraft.messageEn = state.message_en || ''
  }

  async function load() {
    loading.value = true
    loadError.value = ''
    try {
      const [list, state] = await Promise.all([
        systemService.getSettings(),
        systemService.getMaintenance(),
      ])
      groups.value = list
      for (const group of list) drafts[group.group] = draftFrom(group)
      setMaintenanceDraft(state)
      maintenanceReady.value = true
    } catch (error) {
      loadError.value = describeApiError(error)
    } finally {
      loading.value = false
    }
  }

  function groupOf(name) {
    return groups.value.find((g) => g.group === name)
  }

  function changedKeys(name) {
    const group = groupOf(name)
    if (!group || !drafts[name]) return []
    return group.settings.filter((s) => !sameValue(drafts[name][s.key], s.value)).map((s) => s.key)
  }

  const dirtyGroups = computed(() =>
    Object.fromEntries(groups.value.map((g) => [g.group, changedKeys(g.group).length > 0])),
  )

  const maintenanceDirty = computed(() => {
    const state = maintenance.value
    const mode = state.enabled ? 'on' : state.starts_at ? 'window' : 'off'
    return (
      maintenanceDraft.mode !== mode ||
      (maintenanceDraft.mode !== 'off' &&
        (maintenanceDraft.startsAt !== toLocalInput(state.starts_at) ||
          maintenanceDraft.endsAt !== toLocalInput(state.ends_at) ||
          maintenanceDraft.messageAr !== (state.message_ar || '') ||
          maintenanceDraft.messageEn !== (state.message_en || '')))
    )
  })

  /** Problems the page can see before asking the server. */
  function localProblems(name) {
    const group = groupOf(name)
    const out = {}
    for (const setting of group?.settings ?? []) {
      const value = drafts[name]?.[setting.key]
      if (setting.type === 'int') {
        const number = Number(value)
        if (value === '' || value === null || !Number.isInteger(number)) {
          out[setting.key] = t(`${KEY}.errors.integer`)
        } else if (setting.min !== null && number < setting.min) {
          out[setting.key] = t(`${KEY}.errors.min`, { min: setting.min })
        } else if (setting.max !== null && number > setting.max) {
          out[setting.key] = t(`${KEY}.errors.max`, { max: setting.max })
        }
      }
      if (setting.type === 'email' && value && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(String(value))) {
        out[setting.key] = t(`${KEY}.errors.email`)
      }
      if (setting.type === 'list' && Array.isArray(value) && value.length === 0) {
        out[setting.key] = t(`${KEY}.errors.listEmpty`)
      }
    }
    return out
  }

  function errorsFor(name) {
    return { ...localProblems(name), ...(fieldErrors[name] ?? {}) }
  }

  function discard(name) {
    const group = groupOf(name)
    if (group) drafts[name] = draftFrom(group)
    fieldErrors[name] = {}
  }

  function applyGroup(data) {
    const index = groups.value.findIndex((g) => g.group === data.group)
    if (index >= 0)
      groups.value.splice(index, 1, {
        group: data.group,
        step_up: data.step_up,
        settings: data.settings,
      })
    drafts[data.group] = draftFrom(data)
  }

  function serverFieldErrors(name, error) {
    const bag = error?.data?.errors ?? {}
    const out = {}
    for (const field of Object.keys(bag)) {
      const key = field.replace(/^values\./, '')
      out[key] = t(`${KEY}.errors.invalid`)
    }
    fieldErrors[name] = out
  }

  async function save(name) {
    if (Object.keys(localProblems(name)).length) return
    const keys = changedKeys(name)
    if (!keys.length) return
    const values = Object.fromEntries(
      keys.map((key) => {
        const setting = groupOf(name).settings.find((s) => s.key === key)
        const value = drafts[name][key]
        return [key, setting.type === 'int' ? Number(value) : value]
      }),
    )
    savingGroup.value = name
    fieldErrors[name] = {}
    try {
      const data = await systemService.saveSettings(name, values)
      applyGroup(data)
      savedGroup.value = name
      window.setTimeout(() => {
        if (savedGroup.value === name) savedGroup.value = ''
      }, 2600)
      toast.success(t(`${KEY}.toasts.saved`, { group: t(`${KEY}.groups.${name}.title`) }))
      statusStore.refresh()
    } catch (error) {
      if (apiErrorCode(error) === 'GEN_VALIDATION_FAILED') serverFieldErrors(name, error)
      if (apiErrorCode(error) !== 'AUTH_STEP_UP_REQUIRED') toast.error(describeApiError(error))
    } finally {
      savingGroup.value = ''
    }
  }

  async function resetOne(name, key) {
    try {
      const data = await systemService.resetSettings(name, [key])
      applyGroup(data)
      toast.success(t(`${KEY}.toasts.reset`))
      statusStore.refresh()
    } catch (error) {
      if (apiErrorCode(error) !== 'AUTH_STEP_UP_REQUIRED') toast.error(describeApiError(error))
    }
  }

  function maintenanceProblems() {
    const out = {}
    if (maintenanceDraft.mode === 'window' && !maintenanceDraft.startsAt) {
      out.startsAt = t(`${KEY}.maintenance.errors.startRequired`)
    }
    const ends = maintenanceDraft.endsAt ? new Date(maintenanceDraft.endsAt) : null
    if (maintenanceDraft.mode !== 'off' && ends) {
      if (ends.getTime() <= Date.now()) out.endsAt = t(`${KEY}.maintenance.errors.endPast`)
      else if (
        maintenanceDraft.mode === 'window' &&
        maintenanceDraft.startsAt &&
        ends <= new Date(maintenanceDraft.startsAt)
      ) {
        out.endsAt = t(`${KEY}.maintenance.errors.endBeforeStart`)
      }
    }
    return out
  }

  const maintenanceIssues = computed(() => ({ ...maintenanceProblems(), ...maintenanceErrors }))

  async function saveMaintenance() {
    for (const key of Object.keys(maintenanceErrors)) delete maintenanceErrors[key]
    if (Object.keys(maintenanceProblems()).length) return
    savingMaintenance.value = true
    try {
      const payload = { mode: maintenanceDraft.mode }
      if (maintenanceDraft.mode !== 'off') {
        if (maintenanceDraft.mode === 'window')
          payload.starts_at = fromLocalInput(maintenanceDraft.startsAt)
        if (maintenanceDraft.endsAt) payload.ends_at = fromLocalInput(maintenanceDraft.endsAt)
        payload.message_ar = maintenanceDraft.messageAr.trim()
        payload.message_en = maintenanceDraft.messageEn.trim()
      }
      const state = await systemService.setMaintenance(payload)
      setMaintenanceDraft(state)
      statusStore.applyMaintenance(state)
      toast.success(t(`${KEY}.maintenance.toasts.${maintenanceDraft.mode}`))
    } catch (error) {
      if (apiErrorCode(error) === 'GEN_VALIDATION_FAILED') {
        const bag = error?.data?.errors ?? {}
        if (bag.starts_at) maintenanceErrors.startsAt = t(`${KEY}.errors.invalid`)
        if (bag.ends_at) maintenanceErrors.endsAt = t(`${KEY}.maintenance.errors.endPast`)
      }
      if (apiErrorCode(error) !== 'AUTH_STEP_UP_REQUIRED') toast.error(describeApiError(error))
    } finally {
      savingMaintenance.value = false
    }
  }

  function discardMaintenance() {
    setMaintenanceDraft(maintenance.value)
    for (const key of Object.keys(maintenanceErrors)) delete maintenanceErrors[key]
  }

  const changedCount = computed(() =>
    groups.value.reduce((sum, g) => sum + g.settings.filter((s) => !s.is_default).length, 0),
  )

  const lastChange = computed(() => {
    let latest = null
    for (const group of groups.value) {
      for (const setting of group.settings) {
        if (setting.updated_at && (!latest || setting.updated_at > latest.updated_at))
          latest = setting
      }
    }
    return latest
  })

  return {
    groups,
    drafts,
    loading,
    loadError,
    savingGroup,
    savedGroup,
    canManage,
    dirtyGroups,
    errorsFor,
    load,
    save,
    discard,
    resetOne,
    maintenance,
    maintenanceDraft,
    maintenanceDirty,
    maintenanceIssues,
    maintenanceReady,
    savingMaintenance,
    saveMaintenance,
    discardMaintenance,
    changedCount,
    lastChange,
  }
}
