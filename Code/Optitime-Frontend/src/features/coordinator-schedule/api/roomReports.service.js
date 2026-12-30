import { apiJson } from '@/api/client'
import { read } from '@/api/fresh'

/**
 * A teacher's reports on the rooms of their own lectures, with what the
 * coordinator decided for each sitting (Phase 5, step 3).
 */
function mapRoomReport(row) {
  if (!row || typeof row !== 'object') return null
  return {
    ...row,
    id: `${row.id ?? ''}`,
    reference: `${row.reference ?? ''}`,
    title: `${row.title ?? ''}`,
    category: `${row.category || 'other'}`,
    status: `${row.status || 'open'}`,
    cannot_teach: row.cannot_teach === true,
    schedule_session_id: `${row.schedule_session_id ?? ''}`,
    session_date: `${row.session_date ?? ''}`,
    room: row.room && typeof row.room === 'object' ? row.room : null,
    decision: ['pending', 'moved', 'cancelled', 'kept'].includes(row.decision)
      ? row.decision
      : null,
    decision_room:
      row.decision_room && typeof row.decision_room === 'object' ? row.decision_room : null,
    decision_note: row.decision_note || '',
  }
}

export const roomReportsService = {
  async list(get = read) {
    return ((await get('/instructor/room-reports')) ?? []).map(mapRoomReport).filter(Boolean)
  },

  /**
   * @param {{ schedule_session_id: string, session_date: string, category: string, title: string, description?: string, cannot_teach: boolean }} payload
   */
  async create(payload) {
    const { data } = await apiJson('/instructor/room-reports', { method: 'POST', json: payload })
    return mapRoomReport(data)
  },
}
