import { apiJson } from '@/api/client'

function toCount(value) {
  return Number(value) || 0
}

/**
 * One speciality row, in the shape the screens use.
 *
 * The endpoint now also reports who stands on it — staff, the sections they
 * hold and the lectures placed for them — because deleting a speciality takes
 * every one of those with it.
 *
 * @param {Record<string, unknown>} apiRow
 */
export function mapApiSpecialityToRow(apiRow) {
  return {
    id: apiRow?.id,
    code: apiRow?.code ?? '',
    name_ar: apiRow?.name_ar ?? '',
    name_en: apiRow?.name_en ?? '',
    is_active: apiRow?.is_active !== false,
    instructors_count: toCount(apiRow?.instructors_count),
    active_instructors_count: toCount(apiRow?.active_instructors_count),
    sections_count: toCount(apiRow?.sections_count),
    lectures_count: toCount(apiRow?.lectures_count),
    graded_count: toCount(apiRow?.graded_count),
  }
}

/** The editor's draft as one request body. */
export function toApiPayload(draft) {
  return {
    code: String(draft?.code ?? '').trim(),
    name_ar: String(draft?.name_ar ?? '').trim(),
    name_en: String(draft?.name_en ?? '').trim(),
    is_active: Boolean(draft?.is_active),
  }
}

export const specialitiesService = {
  async getSpecialities() {
    const { data } = await apiJson('/admin/specializations')
    return (Array.isArray(data) ? data : []).map((row) => mapApiSpecialityToRow(row))
  },

  /** @returns {Promise<object>} the saved row, counts included */
  async saveSpeciality(id, draft) {
    const { data } = await apiJson(id ? `/admin/specializations/${id}` : '/admin/specializations', {
      method: id ? 'PUT' : 'POST',
      json: toApiPayload(draft),
    })
    return mapApiSpecialityToRow(data)
  },

  /**
   * Deleting one that still carries staff needs somewhere for them to go; the
   * server moves them and deletes it in one transaction.
   *
   * @returns {Promise<number>} teaching staff moved
   */
  async deleteSpeciality(id, { moveTo = '' } = {}) {
    const { data } = await apiJson(`/admin/specializations/${id}`, {
      method: 'DELETE',
      json: moveTo ? { move_to: moveTo } : {},
    })
    return toCount(data?.moved_instructors)
  },
}
