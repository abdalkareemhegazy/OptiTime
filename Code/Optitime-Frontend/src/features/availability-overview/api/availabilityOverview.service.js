import { apiJson } from '@/api/client'
import { read } from '@/api/fresh'
import { queryOf } from '@/api/queryOf'
import { mapGridContext } from '@/features/instructor-preferences/lib/availability'
import { object } from '@/api/shapes'

export const availabilityOverviewService = {
  async overview(semesterId = '', get = read) {
    const view = object(await get(`/availability/overview${queryOf({ semester_id: semesterId })}`))
    return {
      ...view,
      rows: (view.rows ?? []).map((row) => ({
        ...row,
        department: view.departments[row.department_id] ?? null,
      })),
      terms: Array.isArray(view.terms) ? view.terms : [],
      reasons: Array.isArray(view.reasons) ? view.reasons : [],
    }
  },

  async week(instructorId, semesterId) {
    const view = object(
      await read(
        `/availability/instructors/${instructorId}${queryOf({ semester_id: semesterId })}`,
      ),
    )
    return {
      ...view,
      cells: Array.isArray(view.cells) ? view.cells : [],
      reminders: Array.isArray(view.reminders) ? view.reminders : [],
      grid: mapGridContext(view.grid),
    }
  },

  /** Everyone not handed in, or the ones named. */
  async remind(semesterId, instructorIds = null) {
    const { data } = await apiJson('/availability/remind', {
      method: 'POST',
      json: {
        semester_id: semesterId,
        ...(instructorIds ? { instructor_ids: instructorIds } : {}),
      },
    })
    const result = object(data)
    return {
      reminded: Array.isArray(result.reminded) ? result.reminded : [],
      skipped: Array.isArray(result.skipped) ? result.skipped : [],
    }
  },
}
