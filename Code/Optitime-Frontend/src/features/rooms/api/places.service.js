import { apiJson } from '@/api/client'
import { read } from '@/api/fresh'

/** Where each kind is kept (API reference §5 and §9). */
const PATHS = {
  campus: '/campuses',
  building: '/buildings',
  room: '/admin/rooms',
  feature: '/features',
}
const at = (kind, id) => `${PATHS[kind]}/${encodeURIComponent(id)}`
const quiet = async (path, options = {}) =>
  (await apiJson(path, { skipLoading: true, ...options })).data

/** The campuses, the buildings on them and the rooms in them, and what a room may offer. */
export const placesService = {
  /** The page in one answer: both sides, the faculties a room may be for, the features and the week. */
  getRegister: (get = read) => get('/admin/rooms/register'),

  /** A campus, building, room or feature made (no id) or changed. */
  save: (kind, id, body) =>
    quiet(id ? at(kind, id) : PATHS[kind], {
      method: id ? (kind === 'room' ? 'PUT' : 'PATCH') : 'POST',
      json: body,
    }),

  remove: (kind, id) => quiet(at(kind, id), { method: 'DELETE' }),
}
