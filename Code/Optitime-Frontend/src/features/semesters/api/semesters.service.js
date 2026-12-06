import { apiJson } from '@/api/client'

function toCount(value) {
  return Number(value) || 0
}

/** Laravel casts dates to ISO strings; forms and tables want YYYY-MM-DD. */
function toYmd(value) {
  if (value == null || value === '') return ''
  const text = String(value)
  return /^\d{4}-\d{2}-\d{2}/.test(text) ? text.slice(0, 10) : text
}

/**
 * One semester row, in the shape the screens use.
 *
 * The endpoint now also reports what stands inside the term — offerings,
 * timetables, lectures, marks and generator runs — because deleting a semester
 * would take every one of them with it.
 *
 * @param {Record<string, unknown>} apiRow
 */
export function mapApiSemesterToRow(apiRow) {
  return {
    id: apiRow?.id,
    code: apiRow?.code ?? '',
    name: apiRow?.name ?? '',
    academic_year: apiRow?.academic_year ?? '',
    start_date: toYmd(apiRow?.start_date),
    end_date: toYmd(apiRow?.end_date),
    is_active: apiRow?.is_active === true,
    offerings_count: toCount(apiRow?.offerings_count),
    active_offerings_count: toCount(apiRow?.active_offerings_count),
    plans_count: toCount(apiRow?.plans_count),
    published_plans_count: toCount(apiRow?.published_plans_count),
    lectures_count: toCount(apiRow?.lectures_count),
    graded_count: toCount(apiRow?.graded_count),
    jobs_count: toCount(apiRow?.jobs_count),
    overlaps: Array.isArray(apiRow?.overlaps) ? apiRow.overlaps : [],
  }
}

/** The editor's draft as one request body. */
export function toApiPayload(draft) {
  return {
    code: String(draft?.code ?? '').trim(),
    name: String(draft?.name ?? '').trim(),
    academic_year: String(draft?.academic_year ?? '').trim(),
    start_date: toYmd(draft?.start_date),
    end_date: toYmd(draft?.end_date),
    is_active: Boolean(draft?.is_active),
  }
}

export const semestersService = {
  async getSemesters() {
    const { data } = await apiJson('/admin/semesters')
    return (Array.isArray(data) ? data : []).map((row) => mapApiSemesterToRow(row))
  },

  /** @returns {Promise<object>} the saved row, counts included */
  async saveSemester(id, draft) {
    const { data } = await apiJson(id ? `/admin/semesters/${id}` : '/admin/semesters', {
      method: id ? 'PUT' : 'POST',
      json: toApiPayload(draft),
    })
    return mapApiSemesterToRow(data)
  },

  /**
   * Makes one semester the current one; the server switches every other one off.
   *
   * @returns {Promise<{ semester: object, switchedOff: number }>}
   */
  async makeCurrent(id) {
    const { data } = await apiJson(`/admin/semesters/${id}/current`, { method: 'POST' })
    return {
      semester: mapApiSemesterToRow(data?.semester),
      switchedOff: toCount(data?.switched_off),
    }
  },

  async deleteSemester(id) {
    await apiJson(`/admin/semesters/${id}`, { method: 'DELETE' })
    return true
  },
}
