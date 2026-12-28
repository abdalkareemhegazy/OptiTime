/**
 * A term's sections as the page reasons about them (Phase 6, step 4): each
 * section and each offered course made ready to show, the filters, and why
 * the server refused.
 */

import { compareCodes } from '@/lib/formats'
import i18n from '@/i18n'
import { apiErrorCode, describeApiError } from '@/lib/apiErrors'
import { localName } from '@/lib/names'

export const KEY = 'pages.sections'

export const COMPONENTS = ['theory', 'lab', 'tutorial']

/** The statuses set by hand; cancelling and restoring are actions of their own. */
export const SETTABLE_STATUSES = ['planned', 'open', 'closed']

export const DELIVERY_MODES = ['in_person', 'online', 'blended']

export const LANGUAGES = ['ar', 'en']

export const ROLES = ['primary', 'co_instructor', 'assistant']

export const GENDERS = ['male', 'female']

/** The years a section may be kept to. */
export const LEVELS = [1, 2, 3, 4, 5, 6]

export const FILTERS = ['all', 'attention', 'no_teacher', 'cancelled']

/** What is worth a look before the timetable is built. */
const ATTENTION = ['no_teacher', 'not_qualified', 'overloaded', 'untied']

export const LIMITS = { capacity: 1000, name: 120, notes: 1000, reason: 500, number: 5 }

export const COMPONENT_ICONS = {
  theory: 'bi bi-easel',
  lab: 'bi bi-pc-display',
  tutorial: 'bi bi-pencil-square',
}

export const STATUS_ICONS = {
  planned: 'bi bi-calendar2-plus',
  open: 'bi bi-door-open',
  closed: 'bi bi-door-closed',
  cancelled: 'bi bi-slash-circle',
}

export const DELIVERY_ICONS = {
  in_person: 'bi bi-building',
  online: 'bi bi-wifi',
  blended: 'bi bi-diagram-2',
}

export const ROLE_ICONS = {
  primary: 'bi bi-star-fill',
  co_instructor: 'bi bi-people-fill',
  assistant: 'bi bi-person-badge',
}

export const FLAG_ICONS = {
  no_teacher: 'bi bi-person-x',
  not_qualified: 'bi bi-mortarboard',
  overloaded: 'bi bi-speedometer',
  untied: 'bi bi-link-45deg',
}

const ORDER = Object.fromEntries(COMPONENTS.map((component, index) => [component, index]))

/** One section, with what the row, the filters and the panel read. */
export function decorateSection(row, locale) {
  const teachers = Array.isArray(row.teachers) ? row.teachers : []
  const flags = Array.isArray(row.flags) ? row.flags : []
  return {
    ...row,
    code: String(row.course?.code ?? ''),
    courseName: row.course ? localName(row.course, locale) : '',
    departmentName: row.course?.department ? localName(row.course.department, locale) : '',
    teachers: teachers.map((teacher) => ({
      ...teacher,
      displayName: localName(teacher, locale),
    })),
    primary: teachers.find((teacher) => teacher.role === 'primary') ?? null,
    flags,
    attention: row.status !== 'cancelled' && flags.some((flag) => ATTENTION.includes(flag)),
    capacity: Number(row.capacity) || 0,
  }
}

/** Whether a section passes the filters. */
function sectionShown(
  section,
  { filter = 'all', component = '', department = '', query = '' } = {},
) {
  if (filter === 'attention' && !section.attention) return false
  if (filter === 'no_teacher' && !section.flags.includes('no_teacher')) return false
  if (filter === 'cancelled' && section.status !== 'cancelled') return false
  if (filter !== 'cancelled' && filter !== 'all' && section.status === 'cancelled') return false
  if (component && section.component !== component) return false
  if (department && section.course?.department?.id !== department) return false
  const needle = query.trim().toLowerCase()
  if (!needle) return true
  return [
    section.code,
    section.course?.name_ar,
    section.course?.name_en,
    section.section_name,
    section.section_number,
    ...section.teachers.map((teacher) => teacher.displayName),
  ].some((value) =>
    String(value ?? '')
      .toLowerCase()
      .includes(needle),
  )
}

/**
 * The term's offered courses, each with its sections as the filters leave
 * them; a course with no section shows while nothing narrows the list, so
 * it can be given some.
 */
export function groupByCourse(courses, sections, filters, locale) {
  const byCourse = new Map()
  for (const section of sections) {
    const key = section.course?.id ?? ''
    if (!byCourse.has(key)) byCourse.set(key, [])
    byCourse.get(key).push(section)
  }
  const narrowed =
    (filters.filter && filters.filter !== 'all') || filters.component || filters.query?.trim()
  const out = []
  for (const course of courses) {
    const own = (byCourse.get(course.course?.id) ?? []).sort(
      (a, b) =>
        (ORDER[a.component] ?? 9) - (ORDER[b.component] ?? 9) ||
        compareCodes(a.section_number, b.section_number),
    )
    const shown = own.filter((section) => sectionShown(section, filters))
    if (filters.department && course.course?.department?.id !== filters.department) continue
    if (narrowed && !shown.length) continue
    out.push({
      ...course,
      code: String(course.course?.code ?? ''),
      courseName: course.course ? localName(course.course, locale) : '',
      departmentName: course.course?.department ? localName(course.course.department, locale) : '',
      sections: shown,
      total: own.length,
      missingTotal: (course.missing?.theory ?? 0) + (course.missing?.lab ?? 0),
    })
  }
  return out.sort((a, b) => compareCodes(a.code, b.code))
}

/** How many sections each filter chip holds. */
export function countsByFilter(sections) {
  const live = sections.filter((section) => section.status !== 'cancelled')
  return {
    all: sections.length,
    attention: live.filter((section) => section.attention).length,
    no_teacher: live.filter((section) => section.flags.includes('no_teacher')).length,
    cancelled: sections.length - live.length,
  }
}

/** The departments the offered courses come from. */
export function departmentsOf(courses, locale) {
  const found = new Map()
  for (const course of courses) {
    const department = course.course?.department
    if (!department?.id || found.has(department.id)) continue
    found.set(department.id, { id: department.id, name: localName(department, locale) })
  }
  return [...found.values()].sort((a, b) => a.name.localeCompare(b.name))
}

/** The page's own words for why it could not load. */
export function loadErrorKey(error) {
  if (!error?.status) return `${KEY}.errors.network`
  if (error.status === 403) {
    return `${KEY}.errors.${apiErrorCode(error) === 'GEN_FORBIDDEN_SCOPE' ? 'outOfReach' : 'forbidden'}`
  }
  if (error.status === 404) return `${KEY}.errors.missing`
  return `${KEY}.errors.load`
}

/** The refusals over the lectures a section has: its own, and the courses screen's older one. */
const PROTECTED = ['SEC_PROTECTED_LECTURES', 'protected_lectures']

/**
 * An action refused: the server's code in the interface's words, else the
 * page's own. Refused over its lectures, the page says what stays as it is
 * for that action.
 */
export function actionError(error, fallback) {
  const own = `${KEY}.errors.protected.${fallback}`
  if (PROTECTED.includes(apiErrorCode(error)) && i18n.global.te(own)) return i18n.global.t(own)
  return describeApiError(error, { fallbackKey: `${KEY}.errors.${fallback}` })
}

/** The fields the panel marks, and the reasons it has words for. */
const MARKED_FIELDS = [
  'section_name',
  'section_number',
  'capacity',
  'parent_section_id',
  'meetings_per_week',
  'meeting_minutes',
]
const REASONS = ['required', 'taken', 'format', 'range', 'invalid', 'theory_has_no_parent']

/**
 * The field errors of a refused save, as the panel shows them: field → reason
 * code. A reason the server gave in its own words reads as «not valid»; a
 * field the panel does not mark is left to the general message.
 */
export function fieldErrors(error) {
  const errors = error?.data?.errors
  if (!errors || typeof errors !== 'object') return {}
  const out = {}
  for (const [field, reasons] of Object.entries(errors)) {
    if (!MARKED_FIELDS.includes(field)) continue
    const reason = String(Array.isArray(reasons) ? reasons[0] : reasons)
    out[field] = REASONS.includes(reason) ? reason : 'invalid'
  }
  return out
}

/** A share as a percentage, for the screen. */
export function sharePercent(share) {
  return Math.round((Number(share) || 0) * 100)
}
