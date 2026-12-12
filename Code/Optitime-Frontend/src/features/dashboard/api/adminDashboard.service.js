import { apiJson } from '@/api/client'

/**
 * Aggregates the admin dashboard from the existing admin endpoints.
 *
 * There is no purpose-built summary endpoint, so the collections are fetched
 * in parallel and reduced on the client. Every request is independent: one
 * failing resource degrades a single panel instead of blanking the page.
 */

async function fetchList(path) {
  try {
    const { data } = await apiJson(path, { skipLoading: true })
    return Array.isArray(data) ? data : []
  } catch {
    return []
  }
}

async function fetchOne(path) {
  try {
    const { data } = await apiJson(path, { skipLoading: true })
    return data ?? null
  } catch {
    return null
  }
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

function sumBy(list, pick) {
  return list.reduce((total, item) => total + (Number(pick(item)) || 0), 0)
}

/** Active term first, then the most recently starting one. */
function pickSemester(semesters) {
  if (!semesters.length) return null
  return (
    semesters.find((s) => s.is_active) ??
    [...semesters].sort((a, b) => String(b.start_date).localeCompare(String(a.start_date)))[0]
  )
}

function buildTerm(semester) {
  if (!semester) return null

  const start = new Date(semester.start_date)
  const end = new Date(semester.end_date)
  const now = new Date()

  const span = end.getTime() - start.getTime()
  const elapsed = now.getTime() - start.getTime()
  const ratio = span > 0 ? elapsed / span : 0

  const weekMs = 7 * 24 * 60 * 60 * 1000
  const totalWeeks = Math.max(1, Math.round(span / weekMs))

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
    progress: Math.max(0, Math.min(100, Math.round(ratio * 100))),
    totalWeeks,
    doneWeeks: Math.max(0, Math.min(totalWeeks, Math.round(elapsed / weekMs || 0))),
  }
}

/**
 * Checks are derived from data already on screen, so the panel never claims
 * a state the rest of the dashboard contradicts.
 */
function buildReadiness({
  faculties,
  departments,
  rooms,
  instructors,
  courses,
  sections,
  offerings,
  settings,
}) {
  const availableRooms = rooms.filter((r) => String(r.status).toLowerCase() === 'available')
  const sectionsByCourse = countBy(sections, (s) => s.course_id)
  const coursesWithoutSections = courses.filter((c) => !sectionsByCourse.get(c.id))
  const sectionsWithoutInstructor = sections.filter(
    (s) => !Array.isArray(s.instructors) || s.instructors.length === 0,
  )
  const activeOfferings = offerings.filter((o) => o.is_active)

  const settingsComplete = Boolean(
    settings &&
    settings.day_start &&
    settings.day_end &&
    Number(settings.step_minutes) > 0 &&
    Number(settings.max_daily_lectures) > 0,
  )

  return [
    { key: 'faculties', ok: faculties.length > 0, count: faculties.length },
    { key: 'departments', ok: departments.length > 0, count: departments.length },
    { key: 'rooms', ok: availableRooms.length > 0, count: availableRooms.length },
    { key: 'instructors', ok: instructors.length > 0, count: instructors.length },
    { key: 'courses', ok: courses.length > 0, count: courses.length },
    {
      key: 'sections',
      ok: coursesWithoutSections.length === 0,
      count: coursesWithoutSections.length,
    },
    {
      key: 'sectionInstructors',
      ok: sectionsWithoutInstructor.length === 0,
      count: sectionsWithoutInstructor.length,
    },
    { key: 'offerings', ok: activeOfferings.length > 0, count: activeOfferings.length },
    { key: 'settings', ok: settingsComplete, count: settingsComplete ? 1 : 0 },
  ]
}

export const adminDashboardService = {
  async load() {
    const [
      users,
      roles,
      rooms,
      courses,
      sections,
      faculties,
      departments,
      instructors,
      students,
      semesters,
      auditLogs,
      settings,
    ] = await Promise.all([
      fetchList('/admin/users'),
      fetchList('/admin/roles'),
      fetchList('/admin/rooms'),
      fetchList('/admin/courses'),
      fetchList('/admin/sections'),
      fetchList('/admin/faculties'),
      fetchList('/admin/departments'),
      fetchList('/admin/instructors'),
      fetchList('/admin/students'),
      fetchList('/admin/semesters'),
      fetchList('/admin/audit-logs'),
      fetchOne('/admin/schedule-settings/current'),
    ])

    const semester = pickSemester(semesters)
    const offerings = semester
      ? await fetchList(`/admin/course-offerings?semester_id=${encodeURIComponent(semester.id)}`)
      : []

    const roleLabels = new Map(roles.map((r) => [r.code, r]))
    const usersByRole = [...countBy(users, (u) => u.role?.code)]
      .map(([code, count]) => ({
        key: code,
        count,
        color: roleLabels.get(code)?.sidebar_color || '',
      }))
      .sort((a, b) => b.count - a.count)

    const roomTypes = ['hall', 'class', 'lab']
    const roomsByType = roomTypes
      .map((type) => {
        const group = rooms.filter((r) => String(r.type).toLowerCase() === type)
        return { key: type, count: group.length, seats: sumBy(group, (r) => r.capacity) }
      })
      .filter((row) => row.count > 0)

    const yearLevels = [1, 2, 3, 4].map((year) => ({
      year,
      count: students.filter((s) => Number(s.year_level) === year).length,
    }))

    return {
      totals: {
        users: users.length,
        instructors: instructors.length,
        students: students.length,
        courses: courses.length,
        sections: sections.length,
        rooms: rooms.length,
        seats: sumBy(rooms, (r) => r.capacity),
        faculties: faculties.length,
        departments: departments.length,
        offerings: offerings.length,
      },
      usersByRole,
      roomsByType,
      yearLevels,
      term: buildTerm(semester),
      readiness: buildReadiness({
        faculties,
        departments,
        rooms,
        instructors,
        courses,
        sections,
        offerings,
        settings,
      }),
      activity: auditLogs.slice(0, 6).map((log) => ({
        id: log.id,
        module: log.module,
        action: log.action,
        // The trail now hands back the actor already flattened; the nested
        // record it used to send is still read so an older answer still shows.
        actor: log.actor?.name || log.actor?.full_name || '',
        subject: log.subject || '',
        createdAt: log.created_at,
        eventType: log.event_type,
      })),
    }
  },
}
