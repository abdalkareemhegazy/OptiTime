import { apiJson } from '@/api/client'
import { buildTerm } from '@/features/dashboard/api/coordinatorDashboard.service'
import {
  deriveWeeklyBoardGrid,
  mapWeeklyApiItemToBoardSession,
} from '@/features/coordinator-schedule/api/weeklyScheduleMappers'
import {
  DAYS,
  buildLoad,
  buildWeek,
  todayValue,
} from '@/features/coordinator-schedule/lib/selfWeek'
import { normalizeLectureRequestRow } from '@/features/lecture-requests/api/lectureRequests.service'
import { decorateRequest, summarize } from '@/features/lecture-requests/lib/lectureRequests'

/**
 * The instructor's dashboard, gathered from the endpoints this role may call.
 *
 * An instructor holds none of audit_logs.view, schedules.view or
 * lecture_requests.view, so the shared dashboard showed them a greeting and a
 * row of shortcuts and nothing else — the same way it treated a coordinator.
 * What a teacher actually opens a home screen for is narrower and more
 * immediate: what am I teaching today, what is next, how heavy is this week
 * against what I am contracted for, and is anything of mine waiting on somebody.
 *
 * A source that fails is named rather than turned into a zero.
 *
 * How a week is read — today, next, and what it adds up to — is shared with the
 * timetable page rather than kept here, so the two always agree.
 */

export { DAYS, buildLoad, buildWeek, todayValue }

async function settle(path, fallback) {
  try {
    const { data } = await apiJson(path, { skipLoading: true })
    return { ok: true, value: data ?? fallback }
  } catch {
    return { ok: false, value: fallback }
  }
}

const asList = (result) => (Array.isArray(result.value) ? result.value : [])

/**
 * How much of the teaching week this instructor has spoken for.
 *
 * An empty grid means "free whenever", which is a real answer — but it is a
 * different answer from "I have said nothing", and the page should not read
 * the two the same way.
 */
export function buildAvailability(cells, grid) {
  // Counted in hours rather than in cells of the grid. A cell is only a time a
  // lecture may start at now, and there are twice as many of them on a
  // half-hour grid as on an hourly one, which would have made the same week
  // look twice as free.
  const openMinutesPerDay = (grid.timeSlots ?? [])
    .filter((slot) => !slot.blocked)
    .reduce((sum, slot) => sum + spanOf(slot), 0)
  const openHoursPerWeek = Math.round(
    (openMinutesPerDay * (grid.enabledStudyDayValues?.length ?? 0)) / 60,
  )

  const hoursOf = (status) =>
    Math.round(
      cells
        .filter((cell) =>
          status === 'unavailable' ? cell.status === 'unavailable' : cell.status !== 'unavailable',
        )
        .reduce((sum, cell) => sum + spanOf(cell), 0) / 60,
    )

  const unavailable = hoursOf('unavailable')

  return {
    declared: cells.length,
    preferred: hoursOf('preferred'),
    unavailable,
    openHoursPerWeek,
    // What is left for the generator to place a lecture in.
    free: Math.max(0, openHoursPerWeek - unavailable),
    untouched: cells.length === 0,
  }
}

/** How long a slot or a declared window lasts, in minutes. */
function spanOf(item) {
  if (Number.isFinite(item?.startMinutes) && Number.isFinite(item?.endMinutes)) {
    return Math.max(0, item.endMinutes - item.startMinutes)
  }
  const span = clockToMinutes(item?.end) - clockToMinutes(item?.start)
  return Number.isFinite(span) && span > 0 ? span : 0
}

function clockToMinutes(time) {
  const match = /^(\d{1,2}):(\d{2})/.exec(`${time ?? ''}`)
  return match ? Number(match[1]) * 60 + Number(match[2]) : NaN
}

export const instructorDashboardService = {
  async load({ now = new Date(), instructor = null } = {}) {
    const [weekly, cells, requests] = await Promise.all([
      settle('/instructor/weekly-schedule', {}),
      settle('/instructor/availabilities', []),
      settle('/instructor/lecture-requests', []),
    ])

    const payload = weekly.value && typeof weekly.value === 'object' ? weekly.value : {}
    const sessions = (Array.isArray(payload.items) ? payload.items : []).map(
      mapWeeklyApiItemToBoardSession,
    )
    const grid = deriveWeeklyBoardGrid(payload.board)

    const semester =
      payload.semester && typeof payload.semester === 'object' ? payload.semester : null

    const availabilityCells = asList(cells).map((row) => ({
      id: String(row?.id ?? ''),
      day: String(row?.day_value ?? ''),
      start: String(row?.start_time ?? '').slice(0, 5),
      end: String(row?.end_time ?? '').slice(0, 5),
      status: String(row?.status ?? 'preferred') === 'unavailable' ? 'unavailable' : 'preferred',
    }))

    const myRequests = asList(requests)
      .map(normalizeLectureRequestRow)
      .filter(Boolean)
      .map(decorateRequest)

    const failed = [
      ['schedule', weekly],
      ['availability', cells],
      ['requests', requests],
    ]
      .filter(([, result]) => !result.ok)
      .map(([name]) => name)

    return {
      semester,
      // The hero shows how far through the term we are, the same way it
      // does for every other role.
      term: buildTerm(semester),
      // A timetable exists only once a coordinator has published one.
      published: Boolean(payload.schedule),
      grid,
      sessions,
      week: buildWeek(sessions, { now }),
      load: buildLoad(sessions, instructor),
      availability: buildAvailability(availabilityCells, grid),
      requests: {
        ...summarize(myRequests),
        waiting: myRequests.filter((row) => row.pending).slice(0, 4),
      },
      failed,
    }
  },
}
