import { apiJson } from '@/api/client'
import { read } from '@/api/fresh'

const path = (id, more = '') => `/study-plans/${encodeURIComponent(id)}${more}`
const sent = async (address, method, json) =>
  (await apiJson(address, { method, json, skipLoading: true })).data

/**
 * Study plans (API reference: `/study-plans`, `/clone`, `/activate`,
 * `/archive`). Whatever changes a plan answers with its page.
 */
export const plansService = {
  /** Their page: the programmes, where they are filed, and every plan of theirs. */
  getRegister: (get = read) => get('/study-plans'),
  /** A plan whole: its groups, its courses with their lines, its report, what may be done. */
  getPlan: (id, get = read) => get(path(id)),
  /** What a draft is drawn from: every course of the university, and every line between them. */
  getDrawing: (id, get = read) => get(path(id, '/drawing')),

  /** A new draft with the usual groups. */
  create: (body) => sent('/study-plans', 'POST', { ...body, template: 'standard' }),
  /** A new draft, a copy of a plan's groups and courses. */
  clone: (id, body) => sent(path(id, '/clone'), 'POST', body),
  update: (id, body) => sent(path(id), 'PATCH', body),
  /** A draft's groups and courses, whole, with what was drawn with them. */
  saveContent: (id, body) => sent(path(id, '/content'), 'PUT', body),
  activate: (id) => sent(path(id, '/activate'), 'POST'),
  archive: (id) => sent(path(id, '/archive'), 'POST'),
  remove: (id) => sent(path(id), 'DELETE'),
}
