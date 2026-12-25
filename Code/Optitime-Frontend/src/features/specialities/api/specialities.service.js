import { apiJson } from '@/api/client'
import { read } from '@/api/fresh'

const count = (value) => Number(value) || 0

/**
 * One speciality in the shape the screens use: its figures, the departments
 * its teachers are in and their ranks, each with how many.
 *
 * @param {Record<string, any>} row
 */
function specialityOf(row) {
  return {
    id: row?.id,
    code: row?.code ?? '',
    name_ar: row?.name_ar ?? '',
    name_en: row?.name_en ?? '',
    is_active: row?.is_active !== false,
    instructors_count: count(row?.instructors_count),
    active_instructors_count: count(row?.active_instructors_count),
    sections_count: count(row?.sections_count),
    lectures_count: count(row?.lectures_count),
    departments: (row?.departments ?? []).map((one) => ({
      id: one.id ?? '',
      count: count(one.count),
    })),
    ranks: (row?.ranks ?? []).map((one) => ({ key: one.key ?? '', count: count(one.count) })),
  }
}

/** The editor's draft as one request body. */
const bodyOf = (draft) => ({
  code: String(draft?.code ?? '').trim(),
  name_ar: String(draft?.name_ar ?? '').trim(),
  name_en: String(draft?.name_en ?? '').trim(),
  is_active: Boolean(draft?.is_active),
})

export const specialitiesService = {
  /** The specialities' page in one answer, with the colleges its departments are named by. */
  async register(get = read) {
    const data = await get('/admin/specializations/register')
    return {
      specialities: (data?.specializations ?? []).map(specialityOf),
      faculties: data?.faculties ?? [],
    }
  },

  /** @returns {Promise<object>} the saved one */
  async save(id, draft) {
    const { data } = await apiJson(id ? `/admin/specializations/${id}` : '/admin/specializations', {
      method: id ? 'PUT' : 'POST',
      json: bodyOf(draft),
    })
    return specialityOf(data)
  },

  /**
   * One that still has teachers needs somewhere for them to go; the server
   * moves them and deletes it in one transaction.
   *
   * @returns {Promise<number>} the teachers moved
   */
  async remove(id, moveTo = '') {
    const { data } = await apiJson(`/admin/specializations/${id}`, {
      method: 'DELETE',
      json: moveTo ? { move_to: moveTo } : {},
    })
    return count(data?.moved_instructors)
  },
}
