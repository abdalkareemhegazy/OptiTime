import { apiJson } from '@/api/client'
import { read } from '@/api/fresh'

const path = (id) => `/programs/${encodeURIComponent(id)}`

/** The programmes each department awards (API reference §5). */
export const programsService = {
  /** Everything their page shows: the programmes, where they belong, the grading schemes. */
  getRegister: (get = read) => get('/programs/register'),

  async createProgram(body) {
    return (await apiJson('/programs', { method: 'POST', json: body, skipLoading: true })).data
  },

  async updateProgram(id, body) {
    return (await apiJson(path(id), { method: 'PATCH', json: body, skipLoading: true })).data
  },

  async deleteProgram(id) {
    await apiJson(path(id), { method: 'DELETE', skipLoading: true })
  },
}
