/**
 * The teaching staff, as this page reasons about them.
 *
 * The weekly load is the number the timetable turns on: every section an
 * instructor holds becomes one session per required hour, each session filling
 * one slot, and the generator refuses to place more than the instructor's
 * maximum weekly hours. An instructor already booked beyond that maximum makes
 * the whole timetable impossible, so the load, not the name, leads each row.
 */

export const MIN_WEEKLY_HOURS = 0
export const MAX_WEEKLY_HOURS = 60
export const EMAIL_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/
export const MIN_PASSWORD_LENGTH = 8

function text(value) {
  return String(value ?? '').trim()
}

export function initialsOf(name) {
  // Titles say nothing about who this is.
  const words = text(name)
    .replace(/^(د\.|أ\.د\.|أ\.|dr\.?|prof\.?|mr\.?|ms\.?|mrs\.?)\s*/i, '')
    .split(/\s+/)
    .filter(Boolean)
  if (!words.length) return '?'
  const letters =
    words.length === 1 ? [...words[0]].slice(0, 2) : [[...words[0]][0], [...words[1]][0]]
  return letters.join('').toUpperCase()
}

function localizedName(entity, locale) {
  if (!entity) return ''
  const own = text(locale === 'ar' ? entity.name_ar : entity.name_en)
  return own || text(locale === 'ar' ? entity.name_en : entity.name_ar) || text(entity.code)
}

function hours(minutes) {
  return Math.round(((Number(minutes) || 0) / 60) * 10) / 10
}

/** Department id → its own and its faculty's name, for the row and the editor. */
export function buildDepartmentIndex(faculties, locale) {
  const index = new Map()
  for (const faculty of faculties || []) {
    const facultyName = localizedName(faculty, locale)
    for (const department of faculty.departments || []) {
      index.set(department.id, {
        facultyId: faculty.id,
        facultyName,
        departmentName: localizedName(department, locale),
      })
    }
  }
  return index
}

/**
 * How an instructor's booked hours sit against the hours they accept.
 *
 * over    — already past the maximum: the generator cannot place them
 * tight   — at or near the maximum, with little room for another section
 * ok      — inside the range they agreed to
 * under   — below the minimum they expect to teach
 * free    — holding nothing yet
 */
export function loadStateOf({ plannedHours, minHours, maxHours, plannedSections }) {
  if (maxHours > 0 && plannedHours > maxHours) return 'over'
  if (!plannedSections) return 'free'
  if (maxHours > 0 && plannedHours >= maxHours * 0.9) return 'tight'
  if (minHours > 0 && plannedHours < minHours) return 'under'
  return 'ok'
}

/** Everything a row, the editor header and the dialogs display. */
export function decorateInstructor(row, { locale, departmentIndex }) {
  const place = departmentIndex.get(row.department_id ?? '') ?? null
  const minHours = Number(row.min_work_hours_per_week) || 0
  const maxHours = Number(row.max_work_hours_per_week) || 0
  const plannedHours = hours(row.planned_weekly_minutes)
  const plannedSections = Number(row.planned_sections_count) || 0
  const blockedHours = hours(row.availability?.unavailable_minutes)

  return {
    id: row.id,
    row,
    userId: row.user_id,
    name: row.name,
    email: row.email,
    avatar: row.avatar_url ?? '',
    initials: initialsOf(row.name),
    specializationId: row.specialization_id ?? '',
    specializationName: localizedName(row.specialization, locale),
    departmentId: row.department_id ?? '',
    departmentName: place?.departmentName ?? '',
    facultyId: place?.facultyId ?? '',
    facultyName: place?.facultyName ?? '',
    isActive: row.is_active !== false,
    lastLoginAt: row.last_login_at ?? null,

    minHours,
    maxHours,
    sections: Number(row.sections_count) || 0,
    plannedSections,
    plannedHours,
    // Filled proportion of the maximum, capped so the bar never overflows.
    loadRatio: maxHours > 0 ? Math.min(1, plannedHours / maxHours) : 0,
    overBy: maxHours > 0 ? Math.max(0, Math.round((plannedHours - maxHours) * 10) / 10) : 0,
    loadState: loadStateOf({ plannedHours, minHours, maxHours, plannedSections }),

    hasAvailability: Boolean(row.availability?.has_profile),
    blockedHours,
    preferredHours: hours(row.availability?.preferred_minutes),
  }
}

const SORTERS = {
  name: (a, b) => a.name.localeCompare(b.name),
  load: (a, b) => b.plannedHours - a.plannedHours || a.name.localeCompare(b.name),
  free: (a, b) =>
    b.maxHours - b.plannedHours - (a.maxHours - a.plannedHours) || a.name.localeCompare(b.name),
  sections: (a, b) => b.sections - a.sections || a.name.localeCompare(b.name),
  specialization: (a, b) =>
    a.specializationName.localeCompare(b.specializationName) || a.name.localeCompare(b.name),
}

/**
 * @param {{ query?: string, status?: string, load?: string, specialization?: string, sort?: string }} options
 *   status: all | active | inactive
 *   load: all | over | under | free | noAvailability
 */
export function filterInstructors(
  views,
  { query = '', status = 'all', load = 'all', specialization = '', sort = 'name' } = {},
) {
  const needle = query.trim().toLowerCase()
  const result = views.filter((view) => {
    if (status === 'active' && !view.isActive) return false
    if (status === 'inactive' && view.isActive) return false
    if (load === 'over' && view.loadState !== 'over') return false
    if (load === 'under' && !['under', 'free'].includes(view.loadState)) return false
    if (load === 'free' && view.loadState !== 'free') return false
    if (load === 'noAvailability' && view.hasAvailability) return false
    if (specialization && view.specializationId !== specialization) return false
    if (!needle) return true
    return [
      view.name,
      view.email,
      view.specializationName,
      view.departmentName,
      view.facultyName,
    ].some((value) =>
      String(value || '')
        .toLowerCase()
        .includes(needle),
    )
  })
  return result.sort(SORTERS[sort] || SORTERS.name)
}

export function directoryTotals(views) {
  return views.reduce(
    (totals, view) => ({
      all: totals.all + 1,
      active: totals.active + (view.isActive ? 1 : 0),
      inactive: totals.inactive + (view.isActive ? 0 : 1),
      over: totals.over + (view.loadState === 'over' ? 1 : 0),
      free: totals.free + (view.loadState === 'free' ? 1 : 0),
      withoutAvailability: totals.withoutAvailability + (view.hasAvailability ? 0 : 1),
      plannedHours: Math.round((totals.plannedHours + view.plannedHours) * 10) / 10,
      sections: totals.sections + view.sections,
    }),
    {
      all: 0,
      active: 0,
      inactive: 0,
      over: 0,
      free: 0,
      withoutAvailability: 0,
      plannedHours: 0,
      sections: 0,
    },
  )
}
