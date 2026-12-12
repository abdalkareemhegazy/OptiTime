import { apiJson } from '@/api/client'
import { buildTerm } from '@/features/dashboard/api/coordinatorDashboard.service'
import {
  deriveWeeklyBoardGrid,
  mapWeeklyApiItemToBoardSession,
} from '@/features/coordinator-schedule/api/weeklyScheduleMappers'
import { buildLoad, buildWeek } from '@/features/coordinator-schedule/lib/selfWeek'
import { buildMarks } from '@/features/session-grades/lib/studentMarks'

/**
 * The student's dashboard, gathered from the two endpoints this role may call.
 *
 * A student holds none of the admin, coordinator or instructor permissions, so
 * the shared dashboard fell past every branch and showed them a greeting and a
 * row of shortcuts — nothing about their own week at all. What a student opens
 * a home screen for is narrow and immediate: what do I have today, what is
 * next, what does this week hold, and how am I doing in it.
 *
 * A source that fails is named rather than turned into a zero.
 */

async function settle(path, fallback) {
  try {
    const { data } = await apiJson(path, { skipLoading: true })
    return { ok: true, value: data ?? fallback }
  } catch {
    return { ok: false, value: fallback }
  }
}

export const studentDashboardService = {
  async load({ now = new Date() } = {}) {
    const weekly = await settle('/student/weekly-schedule', {})
    const payload = weekly.value && typeof weekly.value === 'object' ? weekly.value : {}

    const semester =
      payload.semester && typeof payload.semester === 'object' ? payload.semester : null

    // Marks belong to a term, so they are only worth asking for once we know
    // which term is running.
    const grades = semester?.id
      ? await settle(`/student/grades?semester_id=${encodeURIComponent(semester.id)}`, [])
      : { ok: true, value: [] }

    const sessions = (Array.isArray(payload.items) ? payload.items : []).map(
      mapWeeklyApiItemToBoardSession,
    )

    const failed = [
      ['schedule', weekly],
      ['grades', grades],
    ]
      .filter(([, result]) => !result.ok)
      .map(([name]) => name)

    return {
      semester,
      term: buildTerm(semester),
      // Which of the three silences an empty week is, when it is empty.
      state:
        `${payload.state || ''}`.trim() ||
        (!semester?.id ? 'no_semester' : payload.schedule ? 'published' : 'not_published'),
      published: Boolean(payload.schedule),
      grid: deriveWeeklyBoardGrid(payload.board),
      sessions,
      week: buildWeek(sessions, { now }),
      // A student has no agreed range of hours, so the meter that compares
      // against one is simply absent rather than drawn against zero.
      load: buildLoad(sessions, null),
      marks: buildMarks(grades.value),
      failed,
    }
  },
}
