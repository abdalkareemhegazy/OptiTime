import { apiJson } from '@/api/client'
import { read } from '@/api/fresh'
import { MOST_AT_ONCE } from '@/features/equipment/lib/equipment'

const quiet = async (path, options = {}) =>
  (await apiJson(path, { skipLoading: true, ...options })).data
const post = (path, json) => quiet(path, { method: 'POST', json })

/** A request for many units, as many times as it takes: each carries as many as the server does at once. */
async function inParts(ids, ask) {
  for (let at = 0; at < ids.length; at += MOST_AT_ONCE) {
    await ask(ids.slice(at, at + MOST_AT_ONCE))
  }
}

/** Equipment, unit by unit: what is kept, where, with whom, and the stock-takes of it (API reference §7). */
export const equipmentService = {
  /** The page in one answer: the units, where they are kept, whose they are, and the stock-takes. */
  getRegister: (get = read) => get('/equipment/register'),

  /** Every unit alone, with its kind and its room said of each: the answer says once what many share. */
  async getUnits(get = read) {
    const { units, kinds, rooms } = await get('/equipment')
    return units.map((unit) => ({
      ...unit,
      ...kinds[unit.kind],
      room: rooms[unit.room_id] ?? null,
    }))
  },

  /** Everything that happened to one unit, the latest first. */
  getStory: (id, get = read) => get(`/equipment/${encodeURIComponent(id)}/story`),

  /** One unit, or `count` of the same kind; the server tags each. */
  add: (body) => post('/equipment', body),
  change: (id, body) =>
    quiet(`/equipment/${encodeURIComponent(id)}`, { method: 'PATCH', json: body }),
  changeMany: (ids, changes, note) =>
    inParts(ids, (some) =>
      post('/equipment/batch', { ids: some, changes, note: note || undefined }),
    ),
  remove: (ids) => inParts(ids, (some) => post('/equipment/batch-delete', { ids: some })),

  /* ---- Their documents ---- */

  /** What a unit has, the latest first. */
  getFiles: (id, get = read) => get(`/equipment/${encodeURIComponent(id)}/files`),
  /** Where one is opened, for a few minutes. */
  fileLink: async (id) => (await quiet(`/equipment/files/${encodeURIComponent(id)}`)).url,
  /** One file given to every one of them: it is sent once. */
  async attach(ids, { file, kind }) {
    const body = new FormData()
    body.append('file', file)
    const { id } = await quiet('/files', { method: 'POST', body })
    try {
      await inParts(ids, (some) => post('/equipment/files', { file_id: id, kind, ids: some }))
    } catch (error) {
      // Given to none of them, it goes; to some, it is theirs and the server keeps it.
      await quiet(`/files/${id}`, { method: 'DELETE' }).catch(() => {})
      throw error
    }
  },
  /** Taken from these, or from all that have it when none are said. */
  detach: (id, ids) => post(`/equipment/files/${encodeURIComponent(id)}/remove`, { ids }),

  /* ---- In people's hands ---- */

  /** Who a unit may be handed to, by name, number or e-mail. */
  findPeople: async (q) =>
    (await quiet(`/equipment/people?q=${encodeURIComponent(q)}`)).people ?? [],
  lend: (ids, to) => inParts(ids, (some) => post('/equipment/lend', { ids: some, ...to })),
  extend: (ids, due) =>
    inParts(ids, (some) => post('/equipment/extend', { ids: some, due_on: due || null })),
  /** From whoever has them straight to somebody else. */
  transfer: (ids, to) => inParts(ids, (some) => post('/equipment/transfer', { ids: some, ...to })),
  takeBack: (ids, how) => inParts(ids, (some) => post('/equipment/return', { ids: some, ...how })),
  /** What is in one's own hands. */
  getMine: (get = read) => get('/me/equipment'),
  /** Loans of one's own said to be received; answers all that is in one's hands anew. */
  async confirmMine(loans) {
    let mine
    await inParts(loans, async (some) => {
      mine = await post('/me/equipment/confirm', { ids: some })
    })
    return mine
  },

  /* ---- Stock-takes ---- */

  /** One with every unit in it. */
  getCount: (id, get = read) => get(`/equipment-counts/${encodeURIComponent(id)}`),
  openCount: (body) => post('/equipment-counts', body),
  /** What was found in one room (none: in the store); answers the tally and the lines that changed. */
  mark: (id, body) => post(`/equipment-counts/${encodeURIComponent(id)}/mark`, body),
  closeCount: (id) => post(`/equipment-counts/${encodeURIComponent(id)}/close`, {}),
  cancelCount: (id) => post(`/equipment-counts/${encodeURIComponent(id)}/cancel`, {}),
}
