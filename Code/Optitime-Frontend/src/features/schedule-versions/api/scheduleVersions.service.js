import { apiJson } from '@/api/client'
import { read } from '@/api/fresh'
import { queryOf } from '@/api/queryOf'
import { conflictsOf, namesOf } from '@/features/coordinator-schedule/api/weekAnswers'
import { list, object } from '@/api/shapes'

const path = (id, rest = '') => `/schedule-versions/${encodeURIComponent(id)}${rest}`

async function post(url, json = {}) {
  const { data } = await apiJson(url, { method: 'POST', json, skipLoading: true })
  return object(data)
}

export const scheduleVersionsService = {
  async overview(semesterId = '', get = read) {
    return object(await get(`/schedule-versions${queryOf({ semester_id: semesterId })}`))
  },

  async approvals(get = read) {
    return object(await get('/schedule-versions/approvals'))
  },

  async show(id, get = read) {
    return object(object(await get(path(id))).version)
  },

  /** Its week, to be read with `lecturesOf`. */
  async lectures(id, get = read) {
    return object(await get(path(id, '/lectures')))
  },

  async history(id, get = read) {
    return list(object(await get(path(id, '/history'))).history)
  },

  async compare(a, b) {
    return object(await read(`/schedule-versions/compare${queryOf({ a, b })}`))
  },

  /** A new draft: empty for a scope, or a copy of another version. */
  async create(fields) {
    const data = await post('/schedule-versions', fields)
    return object(data.version)
  },

  async update(id, fields) {
    const { data } = await apiJson(path(id), { method: 'PATCH', json: fields, skipLoading: true })
    return object(object(data).version)
  },

  async remove(id) {
    await apiJson(path(id), { method: 'DELETE', skipLoading: true })
  },

  async check(id) {
    const data = await post(path(id, '/check'))
    return { checklist: object(data.checklist), version: object(data.version) }
  },

  /**
   * A version's conflicts and quality (Phase 6, step 8): kept from its last
   * check and made again when its lectures have changed; `again` checks now.
   */
  async conflicts(id, { again = false } = {}) {
    const data = again
      ? await post(path(id, '/validate'))
      : object(await read(path(id, '/conflicts')))
    return {
      checkedAt: data.checked_at || '',
      quality: data.quality && typeof data.quality === 'object' ? data.quality : null,
      conflicts: conflictsOf(data.conflicts),
      counts: { hard: 0, soft: 0, ignored: 0, ...object(data.counts) },
      canDecide: Boolean(object(data.can).decide),
    }
  },

  /** What its conflicts name by id, for a page that has not its week on screen. */
  async names(id) {
    return namesOf(await this.lectures(id))
  },

  /** Sets a soft conflict aside, with the reason; it stays aside while it lasts. */
  async ignoreConflict(id, conflict, reason) {
    const data = await post(path(id, '/conflicts/ignore'), {
      key: conflict.key,
      type: conflict.type,
      lectures: list(conflict.lectures).map((item) => `${item?.id ?? item}`),
      details: object(conflict.details),
      reason,
    })
    return object(data.ignored)
  },

  async restoreConflict(id, key) {
    await post(path(id, '/conflicts/restore'), { key })
  },

  async submit(id, note = '') {
    return object((await post(path(id, '/submit'), note ? { note } : {})).version)
  },

  async withdraw(id) {
    return object((await post(path(id, '/withdraw'))).version)
  },

  async returnVersion(id, note) {
    return object((await post(path(id, '/return'), { note })).version)
  },

  async approve(id, note = '') {
    return object((await post(path(id, '/approve'), note ? { note } : {})).version)
  },

  /** Published: what it archived and what it carried over come back with it. */
  async publish(id, note = '') {
    const data = await post(path(id, '/publish'), note ? { note } : {})
    return {
      version: object(data.version),
      archived: list(data.archived),
      carried: object(data.carried),
    }
  },

  async comments(id, get = read) {
    return list(object(await get(path(id, '/comments'))).comments)
  },

  async addComment(id, body, lectureId = null) {
    const data = await post(path(id, '/comments'), {
      body,
      ...(lectureId ? { schedule_session_id: lectureId } : {}),
    })
    return object(data.comment)
  },

  async resolveComment(commentId, resolved) {
    const { data } = await apiJson(`/schedule-comments/${encodeURIComponent(commentId)}`, {
      method: 'PATCH',
      json: { resolved },
      skipLoading: true,
    })
    return object(object(data).comment)
  },

  async deleteComment(commentId) {
    await apiJson(`/schedule-comments/${encodeURIComponent(commentId)}`, {
      method: 'DELETE',
      skipLoading: true,
    })
  },
}
