import { apiJson } from '@/api/client'
import { read } from '@/api/fresh'

const path = (id) => `/grading-schemes/${encodeURIComponent(id)}`
const send = async (address, method, json) =>
  (await apiJson(address, { method, json, skipLoading: true })).data

/** The grading schemes (API reference §6): each with its letters and codes, and the programmes that follow it. */
export const schemesService = {
  list: (get = read) => get('/grading-schemes'),
  /** Its names, its pass mark and its letters, in one save. */
  save: (id, body) => send(id ? path(id) : '/grading-schemes', id ? 'PATCH' : 'POST', body),
  makeDefault: (id) => send(`${path(id)}/make-default`, 'POST'),
  remove: (id) => send(path(id), 'DELETE'),
}
