/**
 * The student body, as this page reasons about it.
 *
 * Two numbers decide everything shown here. The first is whether the student
 * will be placed on a timetable at all: the generator only seats a student who
 * is active, regular, and belongs to a department, and only into a course whose
 * year range covers them. The second is how far through the degree they are —
 * their completed hours against the graduation hours their own faculty sets.
 * Neither number was visible anywhere before, so a student who could never be
 * scheduled looked exactly like one who could.
 */

export const STUDY_STATUSES = ['regular', 'suspended', 'graduated']
export const MAX_COMPLETED_HOURS = 400
export const MAX_YEAR_LEVEL = 10
export const EMAIL_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/
export const MIN_PASSWORD_LENGTH = 8
export const UNIVERSITY_NUMBER_PATTERN = /^[A-Za-z0-9][A-Za-z0-9\-/_]{1,39}$/

/** A student this close to the finish line is treated as graduating. */
const GRADUATING_RATIO = 0.9

function text(value) {
  return String(value ?? '').trim()
}

export function initialsOf(name) {
  const words = text(name).split(/\s+/).filter(Boolean)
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

/**
 * Department id → its own and its faculty's name, plus the two numbers the
 * faculty sets for its programme: how many hours graduate, and how many years
 * the degree runs.
 */
export function buildDepartmentIndex(faculties, locale) {
  const index = new Map()
  for (const faculty of faculties || []) {
    const facultyName = localizedName(faculty, locale)
    for (const department of faculty.departments || []) {
      index.set(department.id, {
        facultyId: faculty.id,
        facultyName,
        facultyColor: faculty.color || '',
        facultyActive: faculty.is_active !== false,
        departmentName: localizedName(department, locale),
        graduationHours: Number(faculty.graduation_hours) || 0,
        programmeYears: Number(faculty.studying_level) || 0,
      })
    }
  }
  return index
}

/**
 * Why a student will or will not appear on a generated timetable.
 *
 * ready         — active, regular, in a department: the generator can seat them
 * noDepartment  — nothing links them to a course, so they are never considered
 * offProgramme  — their year is past the length of their own faculty's degree
 * inactive      — the account is switched off
 * suspended     — enrolment is paused
 * graduated     — finished; they hold no seat by design
 */
export function placementOf({ isActive, studyStatus, departmentId, yearLevel, programmeYears }) {
  if (studyStatus === 'graduated') return 'graduated'
  if (studyStatus === 'suspended') return 'suspended'
  if (!isActive) return 'inactive'
  if (!departmentId) return 'noDepartment'
  if (programmeYears > 0 && yearLevel > programmeYears) return 'offProgramme'
  return 'ready'
}

/** A placement a coordinator should act on, rather than one that is simply by design. */
export const BLOCKING_PLACEMENTS = ['noDepartment', 'offProgramme']

/**
 * Everything a row, the editor header and the dialogs display.
 *
 * Names are already localized inside the department index, so this needs no
 * locale of its own.
 */
export function decorateStudent(row, { departmentIndex }) {
  const place = departmentIndex.get(row.department_id ?? '') ?? null
  const completedHours = Number(row.completed_hours) || 0
  const yearLevel = Number(row.year_level) || 0
  const graduationHours = place?.graduationHours ?? 0
  const programmeYears = place?.programmeYears ?? 0
  const studyStatus = row.study_status || 'regular'
  const isActive = row.is_active !== false
  const departmentId = row.department_id ?? ''

  const placement = placementOf({
    isActive,
    studyStatus,
    departmentId,
    yearLevel,
    programmeYears,
  })

  // Without a faculty target there is no progress to show, only hours.
  const progress = graduationHours > 0 ? Math.min(1, completedHours / graduationHours) : 0
  const remainingHours = graduationHours > 0 ? Math.max(0, graduationHours - completedHours) : 0

  return {
    id: row.id,
    row,
    userId: row.user_id,
    name: row.name,
    email: row.email,
    avatar: row.avatar_url ?? '',
    initials: initialsOf(row.name),
    universityNumber: row.university_number ?? '',
    departmentId,
    departmentName: place?.departmentName ?? '',
    facultyId: place?.facultyId ?? '',
    facultyName: place?.facultyName ?? '',
    facultyColor: place?.facultyColor ?? '',
    isActive,
    studyStatus,
    lastLoginAt: row.last_login_at ?? null,

    yearLevel,
    programmeYears,
    completedHours,
    graduationHours,
    hasTarget: graduationHours > 0,
    progress,
    progressPercent: Math.round(progress * 100),
    remainingHours,
    // Everything is done but the record still says they are studying. Somebody
    // already recorded as graduated is not that: their record has caught up, so
    // counting them here made the banner claim a contradiction that was not
    // there and offer a list of people with nothing to fix.
    finished:
      graduationHours > 0 && completedHours >= graduationHours && studyStatus !== 'graduated',
    graduating: studyStatus === 'regular' && graduationHours > 0 && progress >= GRADUATING_RATIO,

    placement,
    blocked: BLOCKING_PLACEMENTS.includes(placement),
    sessions: Number(row.sessions_count) || 0,
    graded: Number(row.graded_count) || 0,
    courses: Number(row.courses_count) || 0,
  }
}

const SORTERS = {
  name: (a, b) => a.name.localeCompare(b.name),
  number: (a, b) =>
    a.universityNumber.localeCompare(b.universityNumber, undefined, { numeric: true }),
  progress: (a, b) => b.progress - a.progress || a.name.localeCompare(b.name),
  behind: (a, b) => a.progress - b.progress || a.name.localeCompare(b.name),
  year: (a, b) => b.yearLevel - a.yearLevel || a.name.localeCompare(b.name),
  hours: (a, b) => b.completedHours - a.completedHours || a.name.localeCompare(b.name),
}

/**
 * @param {{ query?: string, status?: string, placement?: string, department?: string,
 *           year?: string|number, sort?: string }} options
 *   status: all | regular | suspended | graduated | inactive
 *   placement: all | ready | blocked | graduating | finished
 */
export function filterStudents(
  views,
  { query = '', status = 'all', placement = 'all', department = '', year = '', sort = 'name' } = {},
) {
  const needle = query.trim().toLowerCase()
  const yearWanted = Number(year) || 0

  const result = views.filter((view) => {
    if (status === 'inactive' && view.isActive) return false
    if (STUDY_STATUSES.includes(status) && view.studyStatus !== status) return false
    if (placement === 'ready' && view.placement !== 'ready') return false
    if (placement === 'blocked' && !view.blocked) return false
    if (placement === 'graduating' && !view.graduating) return false
    if (placement === 'finished' && !view.finished) return false
    if (department && view.departmentId !== department) return false
    if (yearWanted && view.yearLevel !== yearWanted) return false
    if (!needle) return true
    return [
      view.name,
      view.email,
      view.universityNumber,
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
  const totals = views.reduce(
    (acc, view) => ({
      all: acc.all + 1,
      ready: acc.ready + (view.placement === 'ready' ? 1 : 0),
      blocked: acc.blocked + (view.blocked ? 1 : 0),
      graduating: acc.graduating + (view.graduating ? 1 : 0),
      finished: acc.finished + (view.finished ? 1 : 0),
      regular: acc.regular + (view.studyStatus === 'regular' ? 1 : 0),
      inactive: acc.inactive + (view.isActive ? 0 : 1),
      seats: acc.seats + view.sessions,
      progressSum: acc.progressSum + (view.hasTarget ? view.progress : 0),
      withTarget: acc.withTarget + (view.hasTarget ? 1 : 0),
    }),
    {
      all: 0,
      ready: 0,
      blocked: 0,
      graduating: 0,
      finished: 0,
      regular: 0,
      inactive: 0,
      seats: 0,
      progressSum: 0,
      withTarget: 0,
    },
  )

  return {
    ...totals,
    // Averaged only over students whose faculty actually sets a target.
    averageProgress: totals.withTarget
      ? Math.round((totals.progressSum / totals.withTarget) * 100)
      : 0,
  }
}

/** Year levels actually present, so the filter never offers an empty year. */
export function yearOptions(views) {
  const years = new Set()
  for (const view of views) if (view.yearLevel > 0) years.add(view.yearLevel)
  return [...years].sort((a, b) => a - b)
}
