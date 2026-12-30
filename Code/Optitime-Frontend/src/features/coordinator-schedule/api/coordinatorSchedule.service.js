import { apiFetch, apiJson } from '@/api/client'
import { read } from '@/api/fresh'
import { conflictsOf } from '@/features/coordinator-schedule/api/weekAnswers'
import {
  boardSessionsToCheckPayload,
  boardSessionsToSyncPayload,
} from '@/features/coordinator-schedule/api/weeklyScheduleMappers'

/**
 * Saves the board's lectures into a plan. A lecture already saved keeps its
 * id, so the comments pinned to it stay with it (Phase 6, step 5). What comes
 * back is the week as `GET /schedule-versions/{id}/lectures` gives it, and the
 * version's new lock.
 *
 * @param {string} planId
 * @param {Array<Record<string, unknown>>} sessions
 * @param {{ lockVersion?: number|null, algorithm?: string }} [options]
 *   the version as the board read it, refused if it changed since; and the
 *   algorithm when a generated week is what is being saved
 */
async function syncPlanSessions(planId, sessions, { lockVersion = null, algorithm = '' } = {}) {
  const { data } = await apiJson(`/coordinator/schedules/${planId}/sessions`, {
    method: 'PUT',
    skipLoading: true,
    json: {
      sessions: boardSessionsToSyncPayload(sessions),
      ...(lockVersion !== null && lockVersion !== undefined ? { lock_version: lockVersion } : {}),
      ...(algorithm ? { generated: { algorithm } } : {}),
    },
  })
  return data
}

/**
 * Checks the week on the board without saving it (Phase 6, step 6): which
 * rules each lecture breaks, by the board's own id, and how far the wishes
 * are met. A faculty's week is held against the other faculties' too. Since
 * step 8 it also lists the week's conflicts one by one (a type, hard or soft,
 * the lectures, what a message needs, whether it was set aside) and gives
 * the quality out of 100 from the eight soft rules.
 *
 * @param {string} planId
 * @param {Array<Record<string, unknown>>} sessions
 * @param {{ signal?: AbortSignal }} [options]
 * @returns {Promise<{ ok: boolean, hard_count: number, breakdown: Record<string, number>, lectures: Record<string, string[]>, soft_penalty: number|null, conflicts: Array<object>, quality: object|null }>}
 */
async function checkPlanSessions(planId, sessions, { signal } = {}) {
  const { data } = await apiJson(`/coordinator/schedules/${planId}/check`, {
    method: 'POST',
    skipLoading: true,
    signal,
    json: { sessions: boardSessionsToCheckPayload(sessions) },
  })
  return {
    ok: Boolean(data?.ok),
    hard_count: Number(data?.hard_count) || 0,
    breakdown: data?.breakdown && typeof data.breakdown === 'object' ? data.breakdown : {},
    lectures: data?.lectures && typeof data.lectures === 'object' ? data.lectures : {},
    soft_penalty: Number.isFinite(Number(data?.soft_penalty)) ? Number(data.soft_penalty) : null,
    conflicts: conflictsOf(data?.conflicts),
    quality: data?.quality && typeof data.quality === 'object' ? data.quality : null,
  }
}

/**
 * The ways to mend one conflict of the unsaved week (Phase 6, step 8):
 * another room, another time or a swap, each checked against the whole week
 * on the server, with what it does to the quality. The board applies the one
 * chosen as a move of its own.
 *
 * @param {string} planId
 * @param {Array<Record<string, unknown>>} sessions
 * @param {string} key  the conflict's key
 * @param {string[]} locked  the lectures not to be moved
 * @returns {Promise<{ conflict: object|null, suggestions: Array<object> }>}
 */
async function suggestFixes(planId, sessions, key, locked = [], { signal } = {}) {
  const { data } = await apiJson(`/coordinator/schedules/${planId}/suggestions`, {
    method: 'POST',
    skipLoading: true,
    signal,
    json: { sessions: boardSessionsToCheckPayload(sessions), key, locked },
  })
  return {
    conflict: data?.conflict && typeof data.conflict === 'object' ? data.conflict : null,
    suggestions: Array.isArray(data?.suggestions) ? data.suggestions : [],
  }
}

/**
 * The term's sections in a scope, each with the meetings its week asks for
 * (Phase 6, step 6): what the board lists as still to be placed.
 *
 * @param {{ semesterId: string, facultyId?: string, departmentId?: string, settingsId?: string }} scope
 * @returns {Promise<Array<Record<string, unknown>>>}
 */
async function getRequirements({ semesterId, facultyId = '', departmentId = '', settingsId = '' }) {
  const query = new URLSearchParams({ semester_id: semesterId })
  if (facultyId) query.set('faculty_id', facultyId)
  if (departmentId) query.set('department_id', departmentId)
  if (settingsId) query.set('settings_id', settingsId)
  const asked = await read(`/coordinator/schedule-requirements?${query}`)
  // The courses and the teachers come beside the sections, named once each.
  return (Array.isArray(asked?.sections) ? asked.sections : []).map((section) => {
    const course = asked.courses?.[section.course_id]
    return {
      ...section,
      course_code: course?.code ?? '',
      course_name_ar: course?.name_ar ?? '',
      course_name_en: course?.name_en ?? '',
      teachers: section.teachers.map((teacher) => ({
        ...asked.teachers?.[teacher.id],
        ...teacher,
      })),
    }
  })
}

/**
 * @param {Record<string, unknown>} body
 * @returns {Promise<{ ok: boolean, status: number, data: Record<string, unknown>|null }>}
 */
async function generateSchedule(body) {
  const response = await apiFetch('/schedule/generate', {
    method: 'POST',
    skipLoading: true,
    json: body,
  })
  const text = await response.text()
  let data = null
  if (text) {
    try {
      data = JSON.parse(text)
    } catch {
      data = { message: text }
    }
  }
  return { ok: response.ok, status: response.status, data }
}

/**
 * @param {string} jobId
 * @returns {Promise<{ ok: boolean, status: number, data: Record<string, unknown>|null }>}
 */
async function getScheduleGenerationJob(jobId) {
  const response = await apiFetch(`/schedule/generate/${encodeURIComponent(jobId)}`, {
    skipLoading: true,
  })
  const text = await response.text()
  let data = null
  if (text) {
    try {
      data = JSON.parse(text)
    } catch {
      data = { message: text }
    }
  }
  return { ok: response.ok, status: response.status, data }
}

/**
 * Stops a generation that is waiting or running. 409 when it had already
 * finished: its outcome is there to be polled.
 *
 * @param {string} jobId
 * @returns {Promise<{ ok: boolean, status: number, data: Record<string, unknown>|null }>}
 */
async function cancelScheduleGeneration(jobId) {
  const response = await apiFetch(`/schedule/generate/${encodeURIComponent(jobId)}/cancel`, {
    method: 'POST',
    skipLoading: true,
  })
  const text = await response.text()
  let data = null
  if (text) {
    try {
      data = JSON.parse(text)
    } catch {
      data = { message: text }
    }
  }
  return { ok: response.ok, status: response.status, data }
}

/**
 * What a run would start from, without running it (Phase 6, step 7): the
 * lectures and rooms in its scope, the lectures with nowhere to go and why,
 * what the week asks for that it does not have, and the hard rules a run may
 * let bend. The run's own preparation: a few seconds for a whole term.
 *
 * @param {Record<string, unknown>} body the week a run would be asked to build
 * @param {{ signal?: AbortSignal }} [options]
 */
async function checkGeneration(body, { signal } = {}) {
  const { data } = await apiJson('/schedule/generate/check', {
    method: 'POST',
    skipLoading: true,
    signal,
    json: body,
  })
  return data && typeof data === 'object' ? data : null
}

/**
 * The asker's latest runs for a term, without the weeks they made (Phase 6,
 * step 7): a finished one is opened again by its own address.
 *
 * @param {string} semesterId
 * @returns {Promise<Array<Record<string, unknown>>>}
 */
async function listGenerationRuns(semesterId) {
  const { data } = await apiJson(
    `/schedule/generate?semester_id=${encodeURIComponent(semesterId)}`,
    { skipLoading: true },
  )
  return Array.isArray(data?.data) ? data.data : []
}

export const coordinatorScheduleService = {
  checkGeneration,
  listGenerationRuns,
  syncPlanSessions,
  checkPlanSessions,
  suggestFixes,
  getRequirements,
  generateSchedule,
  getScheduleGenerationJob,
  cancelScheduleGeneration,
}
