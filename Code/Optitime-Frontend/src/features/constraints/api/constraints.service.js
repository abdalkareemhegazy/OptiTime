import { apiJson } from '@/api/client'
import { read } from '@/api/fresh'

/**
 * The one settings row the generator reads. There is a single row for the whole
 * installation, not one per semester, whatever the old screen's wording said.
 */
export const constraintsService = {
  async getCurrent(get = read) {
    const data = await get('/admin/schedule-settings/current')
    return data && typeof data === 'object' ? data : null
  },

  /** @returns {Promise<object>} the saved settings, as the server stored them */
  async updateCurrent(payload) {
    const { data } = await apiJson('/admin/schedule-settings/current', {
      method: 'PUT',
      json: payload,
    })
    return data && typeof data === 'object' ? data : null
  },

  /**
   * The rules that belong to one thing, with the catalogue that says which
   * rules exist and what each may be attached to. The catalogue comes from the
   * server so the screen can never offer a rule the solver does not read.
   */
  async getScopedRules(get = read) {
    const data = await get('/admin/scheduling-constraints')
    return {
      rules: Array.isArray(data?.rules) ? data.rules : [],
      catalogue: data?.catalogue && typeof data.catalogue === 'object' ? data.catalogue : {},
      scopes: Array.isArray(data?.scopes) ? data.scopes : [],
    }
  },

  /** The shape of each teaching day: when it is open, and for what. */
  async getTimeSlots(get = read) {
    const data = await get('/admin/time-slots')
    return data && typeof data === 'object' ? data : { slots: [] }
  },

  async updateTimeSlots(slots) {
    const { data } = await apiJson('/admin/time-slots', { method: 'PUT', json: { slots } })
    return data && typeof data === 'object' ? data : { slots: [] }
  },

  async updateScopedRules(rules) {
    const { data } = await apiJson('/admin/scheduling-constraints', {
      method: 'PUT',
      json: { rules },
    })
    return {
      rules: Array.isArray(data?.rules) ? data.rules : [],
      catalogue: data?.catalogue && typeof data.catalogue === 'object' ? data.catalogue : {},
      scopes: Array.isArray(data?.scopes) ? data.scopes : [],
    }
  },
}
