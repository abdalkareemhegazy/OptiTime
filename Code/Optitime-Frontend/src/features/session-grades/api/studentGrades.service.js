import { apiFetch, apiJson } from '@/api/client'

/**
 * A student's own marks, from the server.
 *
 * The page that reads these used to take them from a seeded table in browser
 * storage, which meant a student was shown demo rows — including rows with no
 * student on them at all — and never their own.
 */

/** The terms this student has marks in, newest first. */
export async function getSemesters() {
  const { data } = await apiJson('/student/semesters', { skipLoading: true })
  return Array.isArray(data) ? data : []
}

/**
 * @param {string} [semesterId] — omit to use the active semester (server-side).
 */
export async function getGrades(semesterId) {
  const q =
    semesterId != null && `${semesterId}`.trim() !== ''
      ? `?semester_id=${encodeURIComponent(semesterId)}`
      : ''
  const { data } = await apiJson(`/student/grades${q}`, { skipLoading: true })
  return Array.isArray(data) ? data : []
}

/**
 * @param {string} [semesterId]
 * @returns {Promise<Blob>}
 */
export async function downloadGradesPdf(semesterId) {
  const q =
    semesterId != null && `${semesterId}`.trim() !== ''
      ? `?semester_id=${encodeURIComponent(semesterId)}`
      : ''
  const response = await apiFetch(`/student/grades/pdf${q}`, {
    method: 'GET',
    headers: { Accept: 'application/pdf' },
  })
  if (!response.ok) {
    const text = await response.text()
    const err = new Error(text || response.statusText || 'PDF download failed')
    err.status = response.status
    throw err
  }
  return response.blob()
}

export const studentGradesService = {
  getSemesters,
  getGrades,
  downloadGradesPdf,
}
