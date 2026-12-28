import { apiJson } from '@/api/client'
import { read } from '@/api/fresh'
import { queryOf } from '@/api/queryOf'
import { list, object } from '@/api/shapes'

export const offeringsService = {
  async overview(semesterId = '', get = read) {
    const view = object(await get(`/offerings${queryOf({ semester_id: semesterId })}`))
    return {
      ...view,
      offerings: list(view.offerings),
      terms: list(view.terms),
      counts: object(view.counts),
      totals: object(view.totals),
      can: object(view.can),
    }
  },

  /** One offering, with the cohorts behind its estimate and the course's last runs. */
  async show(id) {
    const { data } = await apiJson(`/offerings/${encodeURIComponent(id)}`, { skipLoading: true })
    return object(object(data).offering)
  },

  /** The courses that can still be offered in the term, matching what was typed. */
  async courses(semesterId, query = '') {
    const params = new URLSearchParams({ semester_id: semesterId, q: query })
    const { data } = await apiJson(`/offerings/courses?${params}`, { skipLoading: true })
    return list(object(data).courses)
  },

  /**
   * The estimate for the term: previewed, or with `apply` written (the
   * courses in `skip` left as they are).
   */
  async forecast(semesterId, options = {}, { apply = false, skip = [] } = {}) {
    const { data } = await apiJson('/offerings/forecast', {
      method: 'POST',
      json: { semester_id: semesterId, ...options, apply, skip },
      skipLoading: true,
    })
    const result = object(data)
    return {
      ...result,
      proposals: list(result.proposals),
      summary: object(result.summary),
      written: object(result.written),
    }
  },

  async add(semesterId, courseId) {
    const { data } = await apiJson('/offerings', {
      method: 'POST',
      json: { semester_id: semesterId, course_id: courseId },
      skipLoading: true,
    })
    return object(object(data).offering)
  },

  /** A draft's figures and note, as changed by hand. */
  async adjust(id, figures) {
    const { data } = await apiJson(`/offerings/${encodeURIComponent(id)}`, {
      method: 'PATCH',
      json: figures,
      skipLoading: true,
    })
    return object(object(data).offering)
  },

  /** `cancel`, `restore` or `reopen`. */
  async step(id, verb) {
    const { data } = await apiJson(`/offerings/${encodeURIComponent(id)}/${verb}`, {
      method: 'POST',
      skipLoading: true,
    })
    return object(object(data).offering)
  },

  /** The drafts named, or every draft academic affairs reaches in the term. */
  async confirm(semesterId, ids = null) {
    const { data } = await apiJson('/offerings/confirm', {
      method: 'POST',
      json: { semester_id: semesterId, ...(ids ? { ids } : {}) },
      skipLoading: true,
    })
    return Number(object(data).confirmed) || 0
  },
}
