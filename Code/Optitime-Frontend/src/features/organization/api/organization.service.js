import { apiJson } from '@/api/client'
import { read } from '@/api/fresh'
import { buildStructure } from '@/features/organization/lib/orgStructure'

/** Where each kind of post is kept, and where its leader is named. */
const PATHS = {
  faculty: '/admin/faculties',
  department: '/admin/departments',
  unit: '/administrative-units',
}
const LEADERS = {
  faculty: (id) => `/faculties/${id}/dean`,
  department: (id) => `/departments/${id}/head`,
  unit: (id) => `/administrative-units/${id}/manager`,
}
const at = (kind, id) => `${PATHS[kind]}/${encodeURIComponent(id)}`
const quiet = async (path, options = {}) =>
  (await apiJson(path, { skipLoading: true, ...options })).data

/** The faculties, departments and administrative units (API reference §5), and who leads each. */
export const organizationService = {
  /**
   * The faculties with their departments, for the pages that file things
   * under them; a list the person may not read is not asked for.
   */
  async getStructure(may, get = read) {
    const [faculties, departments] = await Promise.all([
      may.faculties ? get('/admin/faculties') : [],
      may.departments ? get('/admin/departments') : [],
    ])
    return buildStructure(faculties, departments)
  },

  /** The structure page in one answer: both sides, who leads each, and the buildings. */
  getRegister: (get = read) => get('/organization/register'),

  /** A faculty, department or unit made (no id) or changed. */
  save: (kind, id, body) =>
    quiet(id ? at(kind, id) : PATHS[kind], { method: id ? 'PUT' : 'POST', json: body }),

  remove: (kind, id) => quiet(at(kind, id), { method: 'DELETE' }),

  /**
   * Names its leader, or nobody (`userId` null); a dean or a head until a date
   * when one is given. Naming a dean or a head asks the person to confirm who
   * they are first: the client opens that itself.
   */
  appoint: (kind, id, userId, endsAt = '') =>
    quiet(LEADERS[kind](id), {
      method: 'PUT',
      json: kind === 'unit' ? { user_id: userId } : { user_id: userId, ends_at: endsAt || null },
    }),

  /** One post's appointments, newest first. */
  appointments: (kind, id) =>
    quiet(`/organization/appointments?${new URLSearchParams({ kind, id })}`),

  /** Staff who could fill a post, its own people first; typed into, so quiet. */
  candidates: (kind, id, q) =>
    quiet(`/organization/leader-candidates?${new URLSearchParams({ kind, id, q })}`),

  /** A unit with who works in it. */
  unit: (id) => quiet(at('unit', id)),

  /** Staff found by name or e-mail, each with the unit they are in. */
  findStaff: (q) => quiet(`/organization/staff?${new URLSearchParams({ q, limit: '30' })}`),

  /** Who works in a unit, set as a whole. */
  setMembers: (id, userIds) =>
    quiet(`${at('unit', id)}/members`, { method: 'PUT', json: { user_ids: userIds } }),
}
