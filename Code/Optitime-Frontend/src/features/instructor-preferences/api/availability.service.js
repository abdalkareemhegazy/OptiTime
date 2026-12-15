import { apiJson } from '@/api/client'
import { read } from '@/api/fresh'
import { queryOf } from '@/api/queryOf'
import { mapGridContext } from '@/features/instructor-preferences/lib/availability'
import { object } from '@/api/shapes'

function shaped(data) {
  const view = object(data)
  return {
    ...view,
    cells: Array.isArray(view.cells) ? view.cells : [],
    terms: Array.isArray(view.terms) ? view.terms : [],
    history: Array.isArray(view.history) ? view.history : [],
    reasons: Array.isArray(view.reasons) ? view.reasons : [],
    grid: mapGridContext(view.grid),
  }
}

export const availabilityService = {
  /** The week for a term; without one, the term being collected now. */
  async mine(semesterId = '', get = read) {
    return shaped(await get(`/instructor/availability${queryOf({ semester_id: semesterId })}`))
  },

  /**
   * @param {string} semesterId
   * @param {{ cells: object[], notes?: string|null, submit?: boolean }} body
   */
  async save(semesterId, { cells, notes = null, submit = false }) {
    const { data } = await apiJson('/instructor/availability', {
      method: 'PUT',
      json: { semester_id: semesterId, cells, notes, submit },
      skipLoading: true,
    })
    return shaped(data)
  },
}
