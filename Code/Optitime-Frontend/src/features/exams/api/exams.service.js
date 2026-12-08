import { apiFetch, apiJson } from '@/api/client'

/**
 * The exams officer's endpoints.
 *
 * Every call here used to have a demo branch in front of it returning invented
 * sections and empty grade lists, so a screen could look like it worked while
 * touching nothing. There is one path now: the server's.
 */

export async function getSemesters() {
  const { data } = await apiJson('/exams/semesters', { skipLoading: true })
  return Array.isArray(data) ? data : []
}

/**
 * @param {string} semesterId
 * @returns {Promise<{ state: string, sessions: Array<Record<string, unknown>> }>}
 */
export async function getSessions(semesterId) {
  const { data } = await apiJson(`/exams/sessions?semester_id=${encodeURIComponent(semesterId)}`, {
    skipLoading: true,
  })
  return {
    state: `${data?.state || ''}`.trim() || 'published',
    sessions: Array.isArray(data?.sessions) ? data.sessions : [],
  }
}

/**
 * One sitting's roster and its context.
 *
 * @param {string} scheduleSessionId
 */
export async function getSessionGrades(scheduleSessionId) {
  const { data } = await apiJson(
    `/exams/grades?schedule_session_id=${encodeURIComponent(scheduleSessionId)}`,
    { skipLoading: true },
  )
  return {
    session: data?.session ?? null,
    students: Array.isArray(data?.students) ? data.students : [],
  }
}

/**
 * @param {{ schedule_session_id: string, student_id: string, oral: number, lab: number, midterm: number, final: number }} payload
 */
export async function saveGrade(payload) {
  const { data } = await apiJson('/exams/grades', { method: 'POST', json: payload })
  return data ?? null
}

export async function closeSession(scheduleSessionId) {
  const { data } = await apiJson('/exams/sessions/close', {
    method: 'POST',
    json: { schedule_session_id: scheduleSessionId },
  })
  return data ?? null
}

export async function reopenSession(scheduleSessionId) {
  const { data } = await apiJson('/exams/sessions/reopen', {
    method: 'POST',
    json: { schedule_session_id: scheduleSessionId },
  })
  return data ?? null
}

/**
 * @param {string} scheduleSessionId
 * @returns {Promise<Blob>}
 */
export async function downloadSessionPdf(scheduleSessionId) {
  const response = await apiFetch(
    `/exams/grades/session-pdf?schedule_session_id=${encodeURIComponent(scheduleSessionId)}`,
    { method: 'GET', headers: { Accept: 'application/pdf' } },
  )
  if (!response.ok) {
    const text = await response.text()
    const err = new Error(text || response.statusText || 'PDF download failed')
    err.status = response.status
    throw err
  }
  return response.blob()
}

export const examsService = {
  getSemesters,
  getSessions,
  getSessionGrades,
  saveGrade,
  closeSession,
  reopenSession,
  downloadSessionPdf,
}
