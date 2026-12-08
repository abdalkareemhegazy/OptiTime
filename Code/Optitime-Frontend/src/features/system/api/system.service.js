import { apiBlob, apiJson } from '@/api/client'

/**
 * The system screens' calls: settings, maintenance, health, background work,
 * backups, the public status, and reference data.
 */
export const systemService = {
  /** What anyone may know before signing in (never raises the maintenance screen). */
  async getStatus() {
    const { data } = await apiJson('/system/status', {
      skipLoading: true,
      skipAuthRedirect: true,
      skipMaintenance: true,
    })
    return data ?? {}
  },

  async getSettings() {
    const { data } = await apiJson('/admin/settings')
    return Array.isArray(data?.groups) ? data.groups : []
  },

  async saveSettings(group, values) {
    const { data } = await apiJson(`/admin/settings/${encodeURIComponent(group)}`, {
      method: 'PUT',
      json: { values },
    })
    return data
  },

  async resetSettings(group, keys = []) {
    const { data } = await apiJson(`/admin/settings/${encodeURIComponent(group)}/reset`, {
      method: 'POST',
      json: keys.length ? { keys } : {},
    })
    return data
  },

  async getMaintenance() {
    const { data } = await apiJson('/admin/maintenance')
    return data ?? {}
  },

  /** @param {{ mode: 'on'|'window'|'off', starts_at?: string, ends_at?: string, message_ar?: string, message_en?: string }} payload */
  async setMaintenance(payload) {
    const { data } = await apiJson('/admin/maintenance', { method: 'POST', json: payload })
    return data ?? {}
  },

  async getHealth() {
    const { data } = await apiJson('/admin/health', { skipLoading: true })
    return data ?? {}
  },

  async runHealth() {
    const { data } = await apiJson('/admin/health/run', { method: 'POST' })
    return data ?? {}
  },

  async getQueues() {
    const { data } = await apiJson('/admin/queues', { skipLoading: true })
    return data ?? {}
  },

  async retryJobs(ids) {
    const { data } = await apiJson('/admin/queues/retry', {
      method: 'POST',
      json: ids === 'all' ? { all: true } : { ids },
    })
    return data
  },

  async forgetJobs(ids) {
    const { data } = await apiJson('/admin/queues/forget', {
      method: 'POST',
      json: ids === 'all' ? { all: true } : { ids },
    })
    return data
  },

  async getBackups() {
    const { data } = await apiJson('/admin/backups')
    return {
      backups: Array.isArray(data?.backups) ? data.backups : [],
      restores: Array.isArray(data?.restores) ? data.restores : [],
    }
  },

  async createBackup(type) {
    const { data } = await apiJson('/admin/backups', { method: 'POST', json: { type } })
    return data
  },

  async downloadBackup(backup) {
    return apiBlob(`/admin/backups/${encodeURIComponent(backup.id)}/download`, {
      fileName: backup.file_name,
    })
  },

  async deleteBackup(id) {
    await apiJson(`/admin/backups/${encodeURIComponent(id)}`, { method: 'DELETE' })
  },

  async restoreBackup(id, notes = '') {
    const { data } = await apiJson(`/admin/backups/${encodeURIComponent(id)}/restore`, {
      method: 'POST',
      json: notes ? { notes } : {},
    })
    return data
  },

  async getLookups() {
    const { data } = await apiJson('/lookups', { skipLoading: true })
    return data ?? {}
  },

  /* ---- Systems outside this one --------------------------------------------- */

  async getApiKeys() {
    const { data } = await apiJson('/admin/api-keys')
    return {
      keys: Array.isArray(data?.keys) ? data.keys : [],
      scopes: Array.isArray(data?.scopes) ? data.scopes : [],
    }
  },

  /**
   * Makes a key. The answer holds its text, which exists nowhere else and is
   * never shown again — the screen has to put it in front of somebody now.
   */
  async createApiKey(payload) {
    const { data } = await apiJson('/admin/api-keys', { method: 'POST', json: payload })
    return data ?? {}
  },

  async revokeApiKey(id) {
    const { data } = await apiJson(`/admin/api-keys/${encodeURIComponent(id)}`, {
      method: 'DELETE',
    })
    return data?.key ?? null
  },

  async getIntegrations() {
    const { data } = await apiJson('/admin/integrations')
    return Array.isArray(data?.integrations) ? data.integrations : []
  },

  async saveIntegration(key, payload) {
    const { data } = await apiJson(`/admin/integrations/${encodeURIComponent(key)}`, {
      method: 'PUT',
      json: payload,
    })
    return data ?? null
  },

  async testIntegration(key) {
    const { data } = await apiJson(`/admin/integrations/${encodeURIComponent(key)}/test`, {
      method: 'POST',
    })
    return data ?? null
  },
}
