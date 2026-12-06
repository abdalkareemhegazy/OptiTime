/**
 * The course catalogue, as this page reasons about it.
 *
 * A course only reaches a timetable when a chain holds: it is offered this
 * semester, its department and faculty are switched on, it has sections, every
 * section has a teacher whose account is active, a lab section has a lab to go
 * to, no section is larger than the rooms that could hold it, and somebody is
 * actually allowed to take it. Break any link and the generator drops the
 * course without a word, so each card leads with that chain rather than with
 * the course's name.
 */

export const SECTION_TYPES = ['room', 'lab']
export const MAX_HOURS = 30
export const MAX_YEAR_LEVEL = 10
export const MAX_SECTION_CAPACITY = 5000
/**
 * A section may say how it is taught rather than leave it to the credit hours:
 * how many times a week it meets, and for how long each time. A three-credit
 * course can be one three-hour theory session and an hour and a half of lab,
 * so length and credit are kept apart. The bounds are the server's own.
 */
export const MAX_MEETINGS = 12
export const MIN_MEETING_MINUTES = 15
export const MAX_MEETING_MINUTES = 480
export const MAX_SECTIONS = 40
/**
 * Codes are identifiers the server upper-cases and keeps up to 50 characters.
 * Any script is accepted, as it is there: a stricter rule here would stop a
 * course whose existing code does not fit from ever being saved again.
 */
export const CODE_PATTERN = /^.{1,50}$/u

function text(value) {
  return String(value ?? '').trim()
}

function isSet(value) {
  return value !== null && value !== undefined && String(value).trim() !== ''
}

export function localizedName(entity, locale) {
  if (!entity) return ''
  const own = text(locale === 'ar' ? entity.name_ar : entity.name_en)
  return own || text(locale === 'ar' ? entity.name_en : entity.name_ar) || text(entity.code)
}

/** Lectures one teacher gives a section each week, exactly as the generator counts them. */
export function unitsFor(course, sectionType) {
  const required = Number(course?.required_hours) || 0
  const raw =
    sectionType === 'lab'
      ? isSet(course?.lab_consumed_hours)
        ? course.lab_consumed_hours
        : required
      : isSet(course?.room_consumed_hours)
        ? course.room_consumed_hours
        : required
  return Math.max(1, Number(raw) || 0)
}

/** Department id → its names, whether it is switched on, and its faculty's programme length. */
export function buildDepartmentIndex(faculties, locale) {
  const index = new Map()
  for (const faculty of faculties || []) {
    for (const department of faculty.departments || []) {
      index.set(department.id, {
        facultyId: faculty.id,
        facultyName: localizedName(faculty, locale),
        facultyColor: faculty.color || '',
        departmentName: localizedName(department, locale),
        active: faculty.is_active !== false && department.is_active !== false,
        programmeYears: Number(faculty.studying_level) || 0,
      })
    }
  }
  return index
}

/** Instructor id → what the course cards and the teacher picker show about them. */
export function buildInstructorIndex(instructors) {
  const index = new Map()
  for (const row of instructors || []) {
    const plannedHours = Math.round(((Number(row.planned_weekly_minutes) || 0) / 60) * 10) / 10
    const maxHours = Number(row.max_work_hours_per_week) || 0
    index.set(row.id, {
      id: row.id,
      name: text(row.name) || text(row.email),
      email: text(row.email),
      isActive: row.is_active !== false,
      facultyId: row.faculty_id || '',
      departmentId: row.department_id || '',
      plannedHours,
      maxHours,
      over: maxHours > 0 && plannedHours > maxHours,
    })
  }
  return index
}

/** The largest room in service, and the largest lab, that a section could be given. */
export function roomCapacityFit(rooms) {
  let largestAny = 0
  let largestLab = 0
  let labCount = 0
  for (const room of rooms || []) {
    if ((room.status || 'available') !== 'available') continue
    const capacity = Number(room.capacity) || 0
    largestAny = Math.max(largestAny, capacity)
    if (room.type === 'lab') {
      labCount += 1
      largestLab = Math.max(largestLab, capacity)
    }
  }
  return { largestAny, largestLab, labCount, known: (rooms || []).length > 0 }
}

/** Course id → the courses it requires. */
export function prerequisiteGraph(rows) {
  const graph = new Map()
  for (const row of rows || []) {
    graph.set(row.id, [...(row.prerequisite_course_ids || [])])
  }
  return graph
}

/** Whether following prerequisites from one course ever arrives at another. */
export function canReach(graph, from, target) {
  const stack = [from]
  const seen = new Set()
  while (stack.length) {
    const node = stack.pop()
    if (node === target) return true
    if (seen.has(node)) continue
    seen.add(node)
    for (const next of graph.get(node) || []) stack.push(next)
  }
  return false
}

/** Every course that sits on a prerequisite loop, which no student can ever complete. */
export function coursesOnLoops(rows) {
  const graph = prerequisiteGraph(rows)
  const onLoop = new Set()
  for (const [id, prerequisites] of graph) {
    if (prerequisites.some((next) => canReach(graph, next, id))) onLoop.add(id)
  }
  return onLoop
}

/** Whether requiring one course would close a loop back to the course being edited. */
export function wouldCreateLoop(rows, courseId, prerequisiteId) {
  if (!courseId) return false
  if (prerequisiteId === courseId) return true
  return canReach(prerequisiteGraph(rows), prerequisiteId, courseId)
}

/**
 * Why a course will or will not be placed on a timetable.
 *
 * Blockers stop the generator placing some or all of the course; warnings are
 * worth knowing but do not. The state is "blocked" when anything blocks,
 * otherwise "notOffered" when it is simply not running this semester.
 */
export function readinessOf(
  course,
  { departmentIndex, instructorIndex, roomFit, offered, onLoop },
) {
  const blockers = []
  const warnings = []
  const place = departmentIndex.get(course.department_id) || null
  const sections = course.sections || []

  if (place && !place.active) blockers.push({ key: 'departmentOff' })
  if (!sections.length) blockers.push({ key: 'noSections' })

  const noTeacher = sections.filter((section) => !(section.instructor_ids || []).length).length
  if (noTeacher) blockers.push({ key: 'noTeacher', count: noTeacher })

  const teachersOff = sections.filter((section) => {
    const ids = section.instructor_ids || []
    return ids.length > 0 && ids.every((id) => instructorIndex.get(id)?.isActive === false)
  }).length
  if (teachersOff) blockers.push({ key: 'teachersOff', count: teachersOff })

  const hasLab = sections.some((section) => section.section_type === 'lab')
  if (roomFit.known && hasLab && roomFit.labCount === 0) blockers.push({ key: 'noLabRoom' })

  if (roomFit.known) {
    const tooBig = sections.filter((section) => {
      const limit = section.section_type === 'lab' ? roomFit.largestLab : roomFit.largestAny
      return limit > 0 && (Number(section.capacity) || 0) > limit
    }).length
    if (tooBig) blockers.push({ key: 'tooBig', count: tooBig })
  }

  const minYear = isSet(course.min_student_year_level)
    ? Number(course.min_student_year_level)
    : null
  if (place && place.programmeYears > 0 && minYear !== null && minYear > place.programmeYears) {
    blockers.push({ key: 'yearOffProgramme', count: place.programmeYears })
  }

  if (onLoop) blockers.push({ key: 'prerequisiteLoop' })

  if (isSet(course.lab_consumed_hours) && !hasLab) warnings.push({ key: 'labHoursWithoutLab' })
  const shared = sections.filter((section) => (section.instructor_ids || []).length > 1).length
  if (shared) warnings.push({ key: 'sharedTeaching', count: shared })
  const overloaded = new Set()
  for (const section of sections) {
    for (const id of section.instructor_ids || []) {
      if (instructorIndex.get(id)?.over) overloaded.add(id)
    }
  }
  if (overloaded.size) warnings.push({ key: 'teacherOverloaded', count: overloaded.size })

  const state = blockers.length ? 'blocked' : offered ? 'ready' : 'notOffered'
  return { state, blockers, warnings }
}

function compositionOf(sections) {
  const lab = sections.some((section) => section.section_type === 'lab')
  const room = sections.some((section) => section.section_type !== 'lab')
  if (lab && room) return 'roomAndLab'
  if (lab) return 'labOnly'
  if (room) return 'roomOnly'
  return 'none'
}

/** Everything a card, the editor header and the dialogs display. */
export function decorateCourse(row, ctx) {
  const { locale, departmentIndex, instructorIndex, roomFit, offeringIndex, courseIndex, loops } =
    ctx
  const place = departmentIndex.get(row.department_id) || null
  const sectionRows = row.sections || []

  const sections = sectionRows.map((section) => {
    const units = unitsFor(row, section.section_type)
    const usageById = new Map((section.assignments || []).map((item) => [item.instructor_id, item]))
    const teachers = (section.instructor_ids || []).map((id) => {
      const person = instructorIndex.get(id)
      const usage = usageById.get(id)
      return {
        id,
        name: person?.name || '',
        isActive: person ? person.isActive : true,
        over: Boolean(person?.over),
        sessions: Number(usage?.sessions_count) || 0,
        published: Number(usage?.published_sessions_count) || 0,
        graded: Number(usage?.graded_count) || 0,
      }
    })
    const limit = section.section_type === 'lab' ? roomFit.largestLab : roomFit.largestAny
    return {
      id: section.id,
      name: text(section.section_name),
      type: section.section_type === 'lab' ? 'lab' : 'room',
      capacity: Number(section.capacity) || 0,
      units,
      weeklySessions: units * teachers.length,
      teachers,
      sessions: Number(section.sessions_count) || 0,
      published: Number(section.published_sessions_count) || 0,
      graded: Number(section.graded_count) || 0,
      noTeacher: teachers.length === 0,
      teachersOff: teachers.length > 0 && teachers.every((teacher) => !teacher.isActive),
      tooBig: roomFit.known && limit > 0 && (Number(section.capacity) || 0) > limit,
    }
  })

  const offered = Boolean(offeringIndex.get(row.id))
  const readiness = readinessOf(row, {
    departmentIndex,
    instructorIndex,
    roomFit,
    offered,
    onLoop: loops.has(row.id),
  })

  const published = Number(row.published_sessions_count) || 0
  const graded = Number(row.graded_count) || 0
  const requiredBy = Number(row.required_by_count) || 0
  const minYear = isSet(row.min_student_year_level) ? Number(row.min_student_year_level) : null
  const maxYear = isSet(row.max_student_year_level) ? Number(row.max_student_year_level) : null

  return {
    id: row.id,
    row,
    code: text(row.code),
    name: localizedName(row, locale),
    altName: text(locale === 'ar' ? row.name_en : row.name_ar),
    departmentId: row.department_id || '',
    departmentName: place?.departmentName || '',
    facultyId: place?.facultyId || row.faculty_id || '',
    facultyName: place?.facultyName || '',
    facultyColor: place?.facultyColor || '',
    programmeYears: place?.programmeYears || 0,

    requiredHours: Number(row.required_hours) || 0,
    roomHours: isSet(row.room_consumed_hours) ? Number(row.room_consumed_hours) : null,
    labHours: isSet(row.lab_consumed_hours) ? Number(row.lab_consumed_hours) : null,
    composition: compositionOf(sectionRows),
    sections,
    sectionsCount: sections.length,
    labSections: sections.filter((section) => section.type === 'lab').length,
    seats: sections.reduce((sum, section) => sum + section.capacity, 0),
    weeklySessions: sections.reduce((sum, section) => sum + section.weeklySessions, 0),

    minYear,
    maxYear,
    prerequisites: (row.prerequisite_course_ids || [])
      .map((id) => courseIndex.get(id))
      .filter(Boolean),
    requiredBy,
    students: Number(row.students_count) || 0,

    sessions: Number(row.sessions_count) || 0,
    published,
    graded,
    // Deleting it would destroy what cannot be rebuilt, or break other courses.
    deleteBlocked: published > 0 || graded > 0 || requiredBy > 0,

    offered,
    state: readiness.state,
    blockers: readiness.blockers,
    warnings: readiness.warnings,
    blocked: readiness.state === 'blocked',
  }
}

const STATE_ORDER = { blocked: 0, notOffered: 1, ready: 2 }

const SORTERS = {
  code: (a, b) => a.code.localeCompare(b.code, undefined, { numeric: true }),
  name: (a, b) => a.name.localeCompare(b.name) || a.code.localeCompare(b.code),
  weekly: (a, b) => b.weeklySessions - a.weeklySessions || a.code.localeCompare(b.code),
  sections: (a, b) => b.sectionsCount - a.sectionsCount || a.code.localeCompare(b.code),
  attention: (a, b) =>
    STATE_ORDER[a.state] - STATE_ORDER[b.state] ||
    b.blockers.length - a.blockers.length ||
    a.code.localeCompare(b.code, undefined, { numeric: true }),
}

/**
 * @param {{ query?: string, state?: string, kind?: string, faculty?: string,
 *           department?: string, sort?: string }} options
 *   state: all | ready | blocked | notOffered
 *   kind: '' | lab | roomOnly
 */
export function filterCourses(
  views,
  { query = '', state = 'all', kind = '', faculty = '', department = '', sort = 'code' } = {},
) {
  const needle = query.trim().toLowerCase()

  const result = views.filter((view) => {
    if (state !== 'all' && view.state !== state) return false
    if (kind === 'lab' && !view.labSections) return false
    if (kind === 'roomOnly' && view.composition !== 'roomOnly') return false
    if (faculty && view.facultyId !== faculty) return false
    if (department && view.departmentId !== department) return false
    if (!needle) return true
    const haystack = [
      view.code,
      view.name,
      view.altName,
      view.departmentName,
      view.facultyName,
      ...view.sections.flatMap((section) => section.teachers.map((teacher) => teacher.name)),
    ]
    return haystack.some((value) =>
      String(value || '')
        .toLowerCase()
        .includes(needle),
    )
  })

  return result.sort(SORTERS[sort] || SORTERS.code)
}

export function catalogTotals(views) {
  return views.reduce(
    (totals, view) => ({
      all: totals.all + 1,
      offered: totals.offered + (view.offered ? 1 : 0),
      ready: totals.ready + (view.state === 'ready' ? 1 : 0),
      blocked: totals.blocked + (view.blocked ? 1 : 0),
      // Blocked courses that are offered are the ones a timetable will miss.
      blockedOffered: totals.blockedOffered + (view.blocked && view.offered ? 1 : 0),
      notOffered: totals.notOffered + (view.state === 'notOffered' ? 1 : 0),
      sections: totals.sections + view.sectionsCount,
      labCourses: totals.labCourses + (view.labSections ? 1 : 0),
      roomOnly: totals.roomOnly + (view.composition === 'roomOnly' ? 1 : 0),
      weeklySessions: totals.weeklySessions + (view.offered ? view.weeklySessions : 0),
    }),
    {
      all: 0,
      offered: 0,
      ready: 0,
      blocked: 0,
      blockedOffered: 0,
      notOffered: 0,
      sections: 0,
      labCourses: 0,
      roomOnly: 0,
      weeklySessions: 0,
    },
  )
}

/** Faculties and departments that actually hold courses, with how many each has. */
export function placeOptions(views, { faculty = '' } = {}) {
  const faculties = new Map()
  const departments = new Map()
  for (const view of views) {
    if (view.facultyId) {
      const entry = faculties.get(view.facultyId) ?? {
        id: view.facultyId,
        label: view.facultyName,
        count: 0,
      }
      entry.count += 1
      faculties.set(view.facultyId, entry)
    }
    if (view.departmentId && (!faculty || view.facultyId === faculty)) {
      const entry = departments.get(view.departmentId) ?? {
        id: view.departmentId,
        label: view.departmentName,
        count: 0,
      }
      entry.count += 1
      departments.set(view.departmentId, entry)
    }
  }
  const byLabel = (a, b) => a.label.localeCompare(b.label)
  return {
    faculties: [...faculties.values()].sort(byLabel),
    departments: [...departments.values()].sort(byLabel),
  }
}
