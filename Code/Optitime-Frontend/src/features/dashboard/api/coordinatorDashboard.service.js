import { apiJson } from '@/api/client'
import { weekCapacity, weekShape } from '@/features/constraints/lib/scheduleGrid'
import { normalizeLectureRequestRow } from '@/features/lecture-requests/api/lectureRequests.service'

/**
 * The coordinator's dashboard, gathered from the endpoints a coordinator may
 * actually call.
 *
 * The shared dashboard was built entirely from /admin endpoints — users, roles,
 * faculties, audit logs — none of which this role holds a permission for, and
 * its panels were hidden behind audit_logs.view, which only an administrator
 * has. A coordinator therefore saw a greeting and a row of shortcuts, and
 * nothing else: the page could not have shown them anything even if the panels
 * had been visible.
 *
 * Unlike that service, a source that fails is reported rather than quietly
 * turned into an empty list — zeros on a dashboard read as "there is nothing
 * here", which is a different statement from "this could not be loaded".
 */

/** @returns {Promise<{ ok: boolean, value: unknown }>} */
async function settle(path, fallback) {
  try {
    const { data } = await apiJson(path, { skipLoading: true })
    return { ok: true, value: data ?? fallback }
  } catch {
    return { ok: false, value: fallback }
  }
}

const asList = (result) => (Array.isArray(result.value) ? result.value : [])

function sumBy(list, pick) {
  return list.reduce((total, item) => total + (Number(pick(item)) || 0), 0)
}

function countBy(list, pick) {
  const out = new Map()
  for (const item of list) {
    const key = pick(item)
    if (key === undefined || key === null || key === '') continue
    out.set(key, (out.get(key) ?? 0) + 1)
  }
  return out
}

const inService = (row) => String(row?.status ?? 'available').toLowerCase() === 'available'

/** Active term first, then the one that started most recently. */
function pickSemester(semesters) {
  if (!semesters.length) return null
  return (
    semesters.find((row) => row.is_active) ??
    [...semesters].sort((a, b) => String(b.start_date).localeCompare(String(a.start_date)))[0]
  )
}

export function buildTerm(semester) {
  if (!semester) return null

  const start = new Date(semester.start_date)
  const end = new Date(semester.end_date)
  const now = new Date()
  const dated = !Number.isNaN(start.getTime()) && !Number.isNaN(end.getTime())
  const span = end.getTime() - start.getTime()
  const elapsed = now.getTime() - start.getTime()
  const weekMs = 7 * 24 * 60 * 60 * 1000
  const totalWeeks = dated ? Math.max(1, Math.round(span / weekMs)) : 0

  let phase = 'active'
  if (now < start) phase = 'upcoming'
  else if (now > end) phase = 'ended'

  return {
    id: semester.id,
    name: semester.name,
    code: semester.code,
    academicYear: semester.academic_year,
    startDate: semester.start_date,
    endDate: semester.end_date,
    phase,
    // Null rather than a number the dates cannot support.
    progress: dated
      ? Math.max(0, Math.min(100, Math.round((span > 0 ? elapsed / span : 0) * 100)))
      : null,
    totalWeeks,
    doneWeeks: dated ? Math.max(0, Math.min(totalWeeks, Math.round(elapsed / weekMs || 0))) : 0,
  }
}

/**
 * The week the scheduling rules make, read through the same maths the rules
 * page uses so the two screens can never disagree about how many places a week
 * holds.
 */
function buildWeek(context) {
  const settings = {
    day_start: context?.day_start ?? '08:00',
    day_end: context?.day_end ?? '16:00',
    step_minutes: Number(context?.step_minutes) || 30,
    gap_minutes: Number(context?.gap_minutes) || 0,
    max_daily_lectures: Number(context?.max_daily_lectures) || 0,
    study_days: Array.isArray(context?.study_days) ? context.study_days : [],
    break_times: Array.isArray(context?.break_times) ? context.break_times : [],
  }

  return { settings, shape: weekShape(settings) }
}

/**
 * The teaching hours the offered courses add up to in one week.
 *
 * `weekly_sessions` counts the contact hours a course carries across all its
 * sections, not a number of lectures: one three-hour course is three of these
 * whether it is taught in one sitting or three.
 */
function hoursNeeded(courses) {
  return sumBy(courses, (course) => course.weekly_sessions)
}

function buildRequests(raw) {
  // Each request arrives with its session, course, section and instructor
  // nested. Flattened here through the same reader the requests page uses, so
  // a row on the dashboard names the same lecture and the same person rather
  // than falling back to "unknown".
  const rows = raw.map(normalizeLectureRequestRow).filter(Boolean)
  const status = (row) => String(row?.status ?? 'pending').toLowerCase()
  // The API accepts "accepted" as well as "approved"; both mean the same thing
  // to a reader, so they are counted together rather than shown as two states.
  const approved = rows.filter((row) => ['approved', 'accepted'].includes(status(row)))
  const pending = rows.filter((row) => status(row) === 'pending')
  const rejected = rows.filter((row) => status(row) === 'rejected')

  const byDate = (a, b) => String(a.requested_date).localeCompare(String(b.requested_date))

  return {
    total: rows.length,
    pending: pending.length,
    approved: approved.length,
    rejected: rejected.length,
    // The ones that have waited longest, which is what a coordinator opens the
    // page to deal with.
    waiting: [...pending].sort(byDate).slice(0, 5),
    apologies: pending.filter((row) => row.request_type === 'apology').length,
    makeups: pending.filter((row) => row.request_type === 'makeup').length,
  }
}

function buildPlans(plans, termId) {
  const mine = termId ? plans.filter((plan) => String(plan.semester_id) === String(termId)) : plans
  const published = mine.filter(
    (plan) =>
      String(plan.status ?? '')
        .trim()
        .toLowerCase() === 'published',
  )
  const latest = [...mine].sort((a, b) =>
    String(b.created_at ?? '').localeCompare(String(a.created_at ?? '')),
  )[0]

  return {
    total: mine.length,
    published: published.length,
    drafts: mine.length - published.length,
    current: latest
      ? {
          id: latest.id,
          status: String(latest.status ?? 'draft')
            .trim()
            .toLowerCase(),
          sessions: Number(latest.sessions_count) || 0,
          createdAt: latest.created_at ?? '',
        }
      : null,
  }
}

/**
 * Checks worth passing before asking for a timetable, each one about something
 * this role can actually fix.
 */
function buildReadiness({ term, week, rooms, sections, courses, plans }) {
  const sectionsWithoutInstructor = sections.filter(
    (section) => !Array.isArray(section.instructors) || section.instructors.length === 0,
  )
  const sectionsByCourse = countBy(sections, (section) => section.course_id)
  const coursesWithoutSections = courses.filter((course) => !sectionsByCourse.get(course.id))

  return [
    { key: 'term', ok: Boolean(term), count: term ? 1 : 0 },
    {
      key: 'week',
      ok: week.shape.teachingHoursPerWeek > 0,
      count: week.shape.teachingHoursPerWeek,
    },
    { key: 'rooms', ok: rooms.inService > 0, count: rooms.inService },
    {
      key: 'courses',
      ok: coursesWithoutSections.length === 0,
      count: coursesWithoutSections.length,
    },
    {
      key: 'sectionInstructors',
      ok: sectionsWithoutInstructor.length === 0,
      count: sectionsWithoutInstructor.length,
    },
    { key: 'plan', ok: Boolean(plans.current), count: plans.total },
  ]
}

export const coordinatorDashboardService = {
  async load() {
    const [context, semesters, roomRows, resourceRows, courseRows, requestRows, planRows] =
      await Promise.all([
        settle('/coordinator/schedule-board-context', {}),
        settle('/admin/semesters', []),
        settle('/admin/rooms', []),
        settle('/admin/resources', []),
        settle('/admin/courses', []),
        settle('/coordinator/lecture-requests', []),
        settle('/coordinator/schedules', []),
      ])

    const semester = pickSemester(asList(semesters))
    const term = buildTerm(semester)

    // Sections come with the courses, and again on their own for the term, so
    // the readiness checks see the same sections the board will schedule.
    const sectionRows = term
      ? await settle(`/admin/sections?semester_id=${encodeURIComponent(term.id)}`, [])
      : { ok: true, value: [] }

    const courses = asList(courseRows)
    const sectionsFromCourses = courses.flatMap((course) =>
      Array.isArray(course.sections) ? course.sections : [],
    )
    const sections = asList(sectionRows).length ? asList(sectionRows) : sectionsFromCourses

    const roomList = asList(roomRows)
    const resourceList = asList(resourceRows)
    const roomsAvailable = roomList.filter(inService)

    const rooms = {
      total: roomList.length,
      inService: roomsAvailable.length,
      outOfService: roomList.length - roomsAvailable.length,
      seats: sumBy(roomsAvailable, (room) => room.capacity),
      byType: ['hall', 'class', 'lab']
        .map((type) => {
          const group = roomsAvailable.filter((room) => String(room.type).toLowerCase() === type)
          return { key: type, count: group.length, seats: sumBy(group, (room) => room.capacity) }
        })
        .filter((row) => row.count > 0),
    }

    const resources = {
      total: resourceList.length,
      inService: resourceList.filter(inService).length,
      units: sumBy(resourceList, (item) => item.quantity),
    }

    const week = buildWeek(context.value)
    const needed = hoursNeeded(courses)
    const plans = buildPlans(asList(planRows), term?.id)

    const failed = [
      ['board', context],
      ['semesters', semesters],
      ['rooms', roomRows],
      ['resources', resourceRows],
      ['courses', courseRows],
      ['requests', requestRows],
      ['plans', planRows],
      ['sections', sectionRows],
    ]
      .filter(([, result]) => !result.ok)
      .map(([name]) => name)

    return {
      term,
      week: week.shape,
      settings: week.settings,
      rooms,
      resources,
      courses: {
        total: courses.length,
        sections: sections.length,
        withoutSections: courses.filter(
          (course) => !Array.isArray(course.sections) || course.sections.length === 0,
        ).length,
        sectionsWithoutInstructor: sections.filter(
          (section) => !Array.isArray(section.instructors) || section.instructors.length === 0,
        ).length,
      },
      requests: buildRequests(asList(requestRows)),
      plans,
      capacity: weekCapacity(week.shape, {
        rooms: rooms.inService,
        neededHours: needed,
      }),
      readiness: buildReadiness({ term, week, rooms, sections, courses, plans }),
      /** Sources that did not answer, so the page can say so rather than show zeros. */
      failed,
    }
  },
}
