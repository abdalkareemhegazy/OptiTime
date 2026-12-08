import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import { systemService } from '@/features/system/api/system.service'
import { useAuthStore } from '@/store/auth.store'

const KEY = 'system.integrations'

/**
 * The integrations screen: the keys outside systems call in with, and the
 * servers this one calls out to.
 *
 * One rule runs through it. A secret is shown once or never: a key's text
 * exists only in the answer that made it, and an integration's password is
 * only ever reported as set or not. So the screen keeps the new key in memory
 * until somebody dismisses it, and sends a password back only when it was
 * actually typed.
 */
export function useIntegrationsPage() {
  const { t } = useI18n()
  const toast = useToast()
  const authStore = useAuthStore()

  const can = computed(() => authStore.hasPermission('integrations.manage'))

  const keys = ref([])
  const scopes = ref([])
  const integrations = ref([])
  const loading = ref(false)
  const loadError = ref('')
  const working = ref('')

  /** The key just made, held until it is dismissed. There is no second chance. */
  const freshSecret = ref(null)

  async function load() {
    if (!can.value || loading.value) return
    loading.value = true
    loadError.value = ''
    try {
      const [keyList, integrationList] = await Promise.all([
        systemService.getApiKeys(),
        systemService.getIntegrations(),
      ])
      keys.value = keyList.keys
      scopes.value = keyList.scopes
      integrations.value = integrationList
    } catch (error) {
      console.warn('[integrations] could not be loaded', error)
      loadError.value = t(`${KEY}.loadFailed`)
    } finally {
      loading.value = false
    }
  }

  async function createKey(form) {
    if (!can.value || working.value) return false
    working.value = 'create'
    try {
      const made = await systemService.createApiKey({
        name: form.name,
        scopes: form.scopes,
        allowed_ips: form.allowedIps,
        expires_at: form.expiresAt || null,
      })
      freshSecret.value = { name: made.key?.name ?? form.name, secret: made.secret ?? '' }
      keys.value = [made.key, ...keys.value].filter(Boolean)
      toast.success(t(`${KEY}.keys.made`))
      return true
    } catch (error) {
      console.warn('[integrations] the key could not be made', error)
      toast.error(t(`${KEY}.keys.makeFailed`))
      return false
    } finally {
      working.value = ''
    }
  }

  async function revokeKey(id) {
    if (!can.value || working.value) return false
    working.value = id
    try {
      const revoked = await systemService.revokeApiKey(id)
      keys.value = keys.value.map((key) => (key.id === id ? (revoked ?? key) : key))
      toast.success(t(`${KEY}.keys.revoked`))
      return true
    } catch (error) {
      console.warn('[integrations] the key could not be revoked', error)
      toast.error(t(`${KEY}.keys.revokeFailed`))
      return false
    } finally {
      working.value = ''
    }
  }

  async function saveIntegration(key, draft) {
    if (!can.value || working.value) return false
    working.value = key
    try {
      const saved = await systemService.saveIntegration(key, {
        driver: draft.driver,
        is_enabled: draft.is_enabled,
        config: draft.config,
      })
      integrations.value = integrations.value.map((row) => (row.key === key ? (saved ?? row) : row))
      toast.success(t(`${KEY}.saved`))
      return true
    } catch (error) {
      console.warn('[integrations] could not be saved', error)
      // A refusal here is nearly always a missing setting, and the screen
      // marks the fields itself rather than repeating the server's words.
      toast.error(t(`${KEY}.saveFailed`))
      return false
    } finally {
      working.value = ''
    }
  }

  async function testIntegration(key) {
    if (!can.value || working.value) return null
    working.value = key
    try {
      const answer = await systemService.testIntegration(key)
      if (answer?.integration) {
        integrations.value = integrations.value.map((row) =>
          row.key === key ? answer.integration : row,
        )
      }
      return answer
    } catch (error) {
      // A failed test is an answer, not a crash: the server says why, and
      // that is what the screen shows.
      const said = error?.data
      const answer = {
        result: `${said?.result ?? 'failed'}`,
        message: `${said?.message ?? t(`${KEY}.test.failed`)}`,
      }
      return answer
    } finally {
      working.value = ''
    }
  }

  return {
    can,
    keys,
    scopes,
    integrations,
    loading,
    loadError,
    working,
    freshSecret,
    load,
    createKey,
    revokeKey,
    saveIntegration,
    testIntegration,
  }
}
