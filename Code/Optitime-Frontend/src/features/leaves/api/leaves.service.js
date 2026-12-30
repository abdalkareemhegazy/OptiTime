import { apiJson } from '@/api/client'
import { read } from '@/api/fresh'
import { queryOf } from '@/api/queryOf'

/**
 * Leave (Phase 6, step 9, part 3): one's own, asked for, followed and
 * withdrawn; and, for the head of a department or a dean, their people's,
 * approved, refused or withdrawn.
 */
export const leavesService = {
  /** `{ leaves, types, teaches, colleagues, past_days, max_days }`. */
  async mine(get = read) {
    return (await get('/me/leaves')) ?? {}
  },

  /** `{ count, sittings }`: the lectures a leave over these dates would fall on. */
  async preview(startsOn, endsOn) {
    const { data } = await apiJson(
      `/me/leaves/preview${queryOf({ starts_on: startsOn, ends_on: endsOn })}`,
      { skipLoading: true },
    )
    return data ?? { count: 0, sittings: [] }
  },

  async ask({ type, startsOn, endsOn, reason = '', suggestedId = '' }) {
    const { data } = await apiJson('/me/leaves', {
      method: 'POST',
      skipLoading: true,
      json: {
        type,
        starts_on: startsOn,
        ends_on: endsOn,
        reason: reason || null,
        suggested_substitute_id: suggestedId || null,
      },
    })
    return data
  },

  async cancelMine(id, note = '') {
    const { data } = await apiJson(`/me/leaves/${id}/cancel`, {
      method: 'POST',
      skipLoading: true,
      json: { note: note || null },
    })
    return data
  },

  /** `{ leaves, counts }` for a status (`pending_manager` when none) and a name. */
  async team(filters = {}, get = read) {
    return (await get(`/team/leave-requests${queryOf(filters)}`)) ?? {}
  },

  /** One leave with its lectures and who teaches each, and `can_decide`. */
  async teamOne(id) {
    const { data } = await apiJson(`/team/leave-requests/${id}`, { skipLoading: true })
    return data
  },

  async approve(id, comment = '') {
    const { data } = await apiJson(`/team/leave-requests/${id}/approve`, {
      method: 'POST',
      skipLoading: true,
      json: { comment: comment || null },
    })
    return data
  },

  async reject(id, comment) {
    const { data } = await apiJson(`/team/leave-requests/${id}/reject`, {
      method: 'POST',
      skipLoading: true,
      json: { comment },
    })
    return data
  },

  async cancelTeam(id, note = '') {
    const { data } = await apiJson(`/team/leave-requests/${id}/cancel`, {
      method: 'POST',
      skipLoading: true,
      json: { note: note || null },
    })
    return data
  },
}
