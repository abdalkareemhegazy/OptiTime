import { apiJson } from '@/api/client'

/**
 * What senior management reads about the institution's week.
 *
 * Every call here used to have a demo branch in front of it returning invented
 * numbers — twelve rooms of forty, forty-eight lab sessions — so the screen
 * could look alive while touching nothing. There is one path now: the server's.
 *
 * A request that fails throws. It used to be swallowed into a zero, and a zero
 * on a management screen is a claim about the institution, not a gap.
 */

/** @param {string} path @param {string} [semesterId] */
async function read(path, semesterId) {
  const query = semesterId ? `?semester_id=${encodeURIComponent(semesterId)}` : ''
  const { data } = await apiJson(`/management/${path}${query}`, { skipLoading: true })
  return data ?? null
}

export async function getSemesters() {
  const { data } = await apiJson('/management/semesters', { skipLoading: true })
  return Array.isArray(data) ? data : []
}

/** The whole week in one reading, for the home screen. */
export async function getOverview(semesterId) {
  return read('reports/overview', semesterId)
}

export async function getClassroomOccupancy(semesterId) {
  return read('reports/classroom-occupancy', semesterId)
}

export async function getLabUtilization(semesterId) {
  return read('reports/lab-utilization', semesterId)
}

export async function getStudyHours(semesterId) {
  return read('reports/study-hours-distribution', semesterId)
}

export async function getPeakPeriods(semesterId) {
  return read('reports/peak-periods', semesterId)
}

export async function getResources(semesterId) {
  return read('reports/resource-utilization', semesterId)
}

export async function getCompliance(semesterId) {
  return read('reports/compliance-restrictions', semesterId)
}

export const managementReportsService = {
  getSemesters,
  getOverview,
  getClassroomOccupancy,
  getLabUtilization,
  getStudyHours,
  getPeakPeriods,
  getResources,
  getCompliance,
}
