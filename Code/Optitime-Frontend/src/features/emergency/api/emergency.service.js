import { apiJson } from '@/api/client'
import { read } from '@/api/fresh'

/** What closes and when, as the server reads it. */
function scopeBody(scope) {
  return {
    scope_type: scope.type,
    building_id: scope.type === 'building' ? scope.buildingId : null,
    room_ids: scope.type === 'rooms' ? scope.roomIds : null,
    from: scope.from,
    to: scope.to,
    from_time: scope.allDay ? null : scope.fromTime,
    to_time: scope.allDay ? null : scope.toTime,
  }
}

/**
 * The emergency mode (Phase 6, step 9, part 4): the places that can close,
 * what a closure would do, and closure plans saved, changed, applied once
 * or discarded.
 */
export const emergencyService = {
  /** `{ campuses: [{ buildings: [{ rooms: [] }] }] }` */
  async places(get = read) {
    return (await get('/emergency/places'))?.campuses ?? []
  },

  /** What a closure would do; nothing is changed. */
  async preview(scope) {
    const { data } = await apiJson('/emergency/closure', {
      method: 'POST',
      skipLoading: true,
      json: scopeBody(scope),
    })
    return data ?? {}
  },

  async plans(get = read) {
    return (await get('/emergency/plans'))?.plans ?? []
  },

  /** One plan: a draft comes with `closure`, read again as the timetable stands. */
  async plan(id) {
    const { data } = await apiJson(`/emergency/plans/${encodeURIComponent(id)}`, {
      skipLoading: true,
    })
    return data ?? {}
  },

  async create(scope, { name = '', reason = '', choices = {} } = {}) {
    const { data } = await apiJson('/emergency/plans', {
      method: 'POST',
      skipLoading: true,
      json: { ...scopeBody(scope), name: name || null, reason: reason || null, choices },
    })
    return data
  },

  async update(id, scope, { name = '', reason = '', choices = {} } = {}) {
    const { data } = await apiJson(`/emergency/plans/${encodeURIComponent(id)}`, {
      method: 'PATCH',
      skipLoading: true,
      json: { ...scopeBody(scope), name: name || null, reason: reason || null, choices },
    })
    return data
  },

  async remove(id) {
    await apiJson(`/emergency/plans/${encodeURIComponent(id)}`, {
      method: 'DELETE',
      skipLoading: true,
    })
  },

  /** `{ done[], counts, plan }`: each lecture moved or called off, checked as it goes. */
  async apply(id, { reason, moves }) {
    const { data } = await apiJson(`/emergency/plans/${encodeURIComponent(id)}/apply`, {
      method: 'POST',
      skipLoading: true,
      json: { reason, moves },
    })
    return data ?? {}
  },
}
