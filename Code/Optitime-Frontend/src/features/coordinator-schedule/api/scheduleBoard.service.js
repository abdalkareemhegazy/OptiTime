import { read } from '@/api/fresh'
import { queryOf } from '@/api/queryOf'

/**
 * Read-only schedule grid + `settings_id` for generation (requires schedules.view).
 * For a term, and whoever moves lectures, it also brings the times the term's
 * teachers closed and what the other faculties' timetables hold (Phase 6, step 6).
 *
 * @param {{ semesterId?: string, facultyId?: string }} [scope]
 */
async function getCoordinatorScheduleBoardContext(
  { semesterId = '', facultyId = '' } = {},
  get = read,
) {
  const scope = { semester_id: semesterId, faculty_id: facultyId }
  return (await get(`/coordinator/schedule-board-context${queryOf(scope)}`)) ?? {}
}

export const scheduleBoardService = {
  getCoordinatorScheduleBoardContext,
}
