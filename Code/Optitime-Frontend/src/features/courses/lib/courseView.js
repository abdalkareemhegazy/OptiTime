/**
 * A course as the register reads it.
 *
 * It reaches a timetable only when a chain holds: it is offered this term, its
 * department and college are switched on, it has sections, each has a teacher
 * whose account is active and a room large enough among those its college may
 * use, and somebody is allowed to take it. Break a link and the generator
 * leaves the course out without a word, so the register says which.
 */
import { describeEquivalencies } from '@/features/courses/lib/equivalencies'
import { describeGroups } from '@/features/courses/lib/requirements'
import {
  CATEGORIES,
  heldSections,
  meetingsFor,
  sectionTypesFor,
  weeklyHours,
} from '@/features/courses/lib/courseRules'
import { folded, localName, text } from '@/lib/names'

const isSet = (value) => value !== null && value !== undefined && String(value).trim() !== ''
const numberOr = (value, otherwise) => (isSet(value) ? Number(value) : otherwise)

/** Each link of the chain, in order, with what breaks it. */
const CHAIN = [
  { key: 'offered', breaks: [] },
  { key: 'place', breaks: ['departmentOff'] },
  { key: 'sections', breaks: ['noSections'] },
  { key: 'teachers', breaks: ['noTeacher', 'teachersOff'] },
  { key: 'rooms', breaks: ['noLabRoom', 'tooBig'] },
  { key: 'students', breaks: ['yearOffProgramme', 'prerequisiteLoop'] },
]

/** Every reason a course is left out, in the order the chain breaks. */
export const REASONS = CHAIN.flatMap((link) => link.breaks)

/** The colour a course's readiness is said in; one held back, in its first reason's. */
export const READINESS_LOOKS = {
  ready: 'is-success',
  blocked: 'is-danger',
  notOffered: 'is-plain',
  archived: 'is-plain',
}

/** The colour of whether a course is offered this term: offered, offered and confirmed, or not. */
export const OFFER_LOOKS = { draft: 'is-brand', confirmed: 'is-seal is-plain', none: '' }

/** Department id → its names, whether it is switched on, its programme's length and the rooms it may use. */
export function buildDepartmentIndex(faculties, locale) {
  const index = new Map()
  let order = 0
  for (const faculty of faculties) {
    const limits = faculty.room_limits
    for (const department of faculty.departments) {
      index.set(department.id, {
        order: order++,
        departmentName: localName(department, locale),
        facultyId: faculty.id,
        facultyName: localName(faculty, locale),
        facultyColor: faculty.color || '',
        active: faculty.is_active && department.is_active,
        programmeYears: Number(faculty.studying_level) || 0,
        // The largest a section may be, by the kind of room it needs.
        seats: { room: limits.largest_room, lab: limits.largest_lab },
        labs: limits.labs,
      })
    }
  }
  return index
}

/** Teacher id → what the register and the picker show of them. */
export function buildTeacherIndex(teachers) {
  const index = new Map()
  for (const row of teachers) {
    const plannedHours = Math.round((row.planned_weekly_minutes / 60) * 10) / 10
    const maxHours = Number(row.max_work_hours_per_week) || 0
    index.set(row.id, {
      id: row.id,
      name: text(row.name) || text(row.email),
      email: text(row.email),
      isActive: row.is_active,
      departmentId: row.department_id || '',
      plannedHours,
      maxHours,
      over: maxHours > 0 && plannedHours > maxHours,
    })
  }
  return index
}

/** Each section held, with who teaches it and what is wrong with it. */
function sectionViews(row, place, teacherIndex) {
  return heldSections(row).map((section) => {
    const type = section.section_type
    const capacity = Number(section.capacity) || 0
    const teachers = section.instructor_ids.map((id) => {
      const person = teacherIndex.get(id)
      return {
        id,
        name: person?.name || '',
        isActive: person?.isActive ?? true,
        over: Boolean(person?.over),
      }
    })
    return {
      id: section.id,
      name: text(section.section_name),
      type,
      capacity,
      meetings: meetingsFor(section),
      teachers,
      lectures: section.sessions_count,
      noTeacher: !teachers.length,
      teachersOff: teachers.length > 0 && teachers.every((teacher) => !teacher.isActive),
      noLab: Boolean(place) && type === 'lab' && !place.labs,
      tooBig: Boolean(place) && place.seats[type] > 0 && capacity > place.seats[type],
    }
  })
}

/** What keeps the course off the timetable: `{ key, count? }` each. */
function blockersOf(row, sections, place, onLoop) {
  const found = []
  const some = (key, count) => count > 0 && found.push({ key, count })
  if (place && !place.active) found.push({ key: 'departmentOff' })
  if (!sections.length) found.push({ key: 'noSections' })
  some('noTeacher', sections.filter((section) => section.noTeacher).length)
  some('teachersOff', sections.filter((section) => section.teachersOff).length)
  if (sections.some((section) => section.noLab)) found.push({ key: 'noLabRoom' })
  some('tooBig', sections.filter((section) => section.tooBig).length)
  const years = place?.programmeYears ?? 0
  if (years && numberOr(row.min_student_year_level, 0) > years) {
    found.push({ key: 'yearOffProgramme', count: years })
  }
  if (onLoop) found.push({ key: 'prerequisiteLoop' })
  return found
}

/** Worth knowing, and nothing is left out for it. */
function warningsOf(row, sections) {
  const found = []
  if (isSet(row.lab_consumed_hours) && !sections.some((section) => section.type === 'lab')) {
    found.push({ key: 'labHoursWithoutLab' })
  }
  const overloaded = new Set(
    sections
      .flatMap((section) => section.teachers.filter((person) => person.over))
      .map(({ id }) => id),
  )
  if (overloaded.size) found.push({ key: 'teacherOverloaded', count: overloaded.size })
  return found
}

/** The chain as it stands for one course: each link holds, is broken, or waits for the one before. */
function chainOf({ offered, sections, blockers }) {
  return CHAIN.map(({ key, breaks }) => {
    const broken = blockers.filter((blocker) => breaks.includes(blocker.key))
    const waits =
      (key === 'offered' && !offered) || (['teachers', 'rooms'].includes(key) && !sections.length)
    return { key, state: broken.length ? 'broken' : waits ? 'waits' : 'holds', broken }
  })
}

/**
 * Everything the register shows of one course.
 *
 * @param {Record<string, any>} row as the store holds it
 * @param {{ is_active: boolean, status: string } | undefined} offering the running term's
 * @param {{ locale: string, departments: Map<string, any>, teachers: Map<string, any>,
 *           courses: Map<string, any>, loops: Set<string> }} world
 */
export function viewOf(row, offering, { locale, departments, teachers, courses, loops }) {
  const offered = Boolean(offering?.is_active)
  const place = departments.get(row.department_id) ?? null
  const sections = sectionViews(row, place, teachers)
  const archived = row.is_active === false
  const blockers = archived ? [] : blockersOf(row, sections, place, loops.has(row.id))
  const category = CATEGORIES.includes(row.category) ? row.category : 'theoretical'
  const kinds = sections.length
    ? ['room', 'lab'].filter((type) => sections.some((section) => section.type === type))
    : sectionTypesFor(category)
  const known = (group) => group.every((item) => !item.missing)
  const name = localName(row, locale)
  const altName = text(locale === 'ar' ? row.name_en : row.name_ar)
  const people = new Map(
    sections.flatMap((section) => section.teachers).map((one) => [one.id, one]),
  )

  return {
    id: row.id,
    row,
    code: text(row.code),
    name,
    altName: altName === name ? '' : altName,
    departmentId: row.department_id || '',
    departmentName: place?.departmentName ?? '',
    facultyId: place?.facultyId ?? '',
    facultyName: place?.facultyName ?? '',
    facultyColor: place?.facultyColor ?? '',
    order: place?.order ?? Infinity,

    category,
    creditHours: numberOr(row.credit_hours, row.required_hours),
    level: numberOr(row.level, null),
    gradingMode: row.grading_mode,
    repeatable: row.is_repeatable,
    description: text(
      locale === 'ar'
        ? row.description_ar || row.description_en
        : row.description_en || row.description_ar,
    ),
    minYear: numberOr(row.min_student_year_level, null),
    maxYear: numberOr(row.max_student_year_level, null),

    // A section's week, one entry for each kind of section it has.
    teaching: kinds.map((type) => ({ type, hours: weeklyHours(row, type) })),
    sections,
    sectionsCount: sections.length,
    cancelledCount: (row.sections?.length ?? 0) - sections.length,
    seats: sections.reduce((sum, section) => sum + section.capacity, 0),
    teachersCount: people.size,
    lectures: sections.reduce(
      (sum, section) => sum + (section.teachers.length ? section.meetings : 0),
      0,
    ),

    // Every group needed; any one course of a group will do.
    requirements: describeGroups(row.prerequisite_groups, courses).filter(known),
    corequisites: describeGroups(row.corequisite_groups, courses).filter(known),
    // Passing one counts as passing the other, in the direction each says.
    equivalents: describeEquivalencies(row.equivalencies, courses).filter((item) => !item.missing),
    requiredBy: row.required_by_count,
    studyPlans: row.study_plans_count,

    // Its usual grade components, none meaning the standard four; its syllabus.
    templateCount: row.assessment_template_count,
    topicsCount: row.topics_count,
    topicsLastWeek: Number(row.topics_last_week) || 0,

    archived,
    offered,
    // Its figures are agreed for the term: it is withdrawn from the offerings page alone.
    confirmed: offered && offering.status === 'confirmed',
    state: archived ? 'archived' : blockers.length ? 'blocked' : offered ? 'ready' : 'notOffered',
    blockers,
    warnings: archived ? [] : warningsOf(row, sections),
    chain: archived ? [] : chainOf({ offered, sections, blockers }),
    // Deleting it would destroy what cannot be rebuilt, or break other courses or plans.
    deleteBlocked:
      row.published_sessions_count > 0 ||
      row.graded_count > 0 ||
      row.required_by_count > 0 ||
      row.study_plans_count > 0,

    // What a search looks in.
    words: folded(
      [
        row.code,
        row.name_ar,
        row.name_en,
        ...[...people.values()].map((person) => person.name),
      ].join(' '),
    ),
  }
}
