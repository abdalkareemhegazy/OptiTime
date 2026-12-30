import { apiJson } from '@/api/client'
import { read } from '@/api/fresh'
import { queryOf } from '@/api/queryOf'

/**
 * Substitutes for lectures on their dates (Phase 6, step 9, part 3): the
 * lectures waiting for one, the teachers who could stand in, and proposing,
 * confirming and taking back.
 */
export const substitutionsService = {
  /** `{ term, substitutions, counts, can_manage }` for the filters. */
  async list(filters = {}, get = read) {
    return (await get(`/substitutions${queryOf(filters)}`)) ?? {}
  },

  /** `{ candidates, left_out, total, substitution, locked }` for a lecture on its date. */
  async candidates(sessionId) {
    const { data } = await apiJson(
      `/substitutions/candidates${queryOf({ session_id: sessionId })}`,
      {
        skipLoading: true,
      },
    )
    return data ?? {}
  },

  /** A lecture waits for a substitute; with `substitute_id` (and `confirm`) one is proposed (and confirmed) at once. */
  async open({ sessionId, reason = '', substituteId = null, confirm = false }) {
    const { data } = await apiJson('/substitutions', {
      method: 'POST',
      skipLoading: true,
      json: {
        session_id: sessionId,
        reason: reason || null,
        substitute_id: substituteId,
        confirm,
      },
    })
    return data
  },

  async propose(id, { substituteId, reason = '', confirm = false }) {
    const { data } = await apiJson(`/substitutions/${id}`, {
      method: 'PATCH',
      skipLoading: true,
      json: { substitute_id: substituteId, reason: reason || null, confirm },
    })
    return data
  },

  async confirm(id, substituteId = null) {
    const { data } = await apiJson(`/substitutions/${id}/confirm`, {
      method: 'POST',
      skipLoading: true,
      json: { substitute_id: substituteId },
    })
    return data
  },

  async withdraw(id, note = '') {
    const { data } = await apiJson(`/substitutions/${id}/cancel`, {
      method: 'POST',
      skipLoading: true,
      json: { note: note || null },
    })
    return data
  },
}
