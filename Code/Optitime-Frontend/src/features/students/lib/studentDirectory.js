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

import { initialsOf, localName } from '@/lib/names'

export const STUDY_STATUSES = ['regular', 'suspended', 'graduated']

/** The record filter: local or international, or records still missing essentials. */
export const RECORD_FILTERS = ['all', 'local', 'international', 'incomplete']
export const MAX_COMPLETED_HOURS = 400
export const MAX_YEAR_LEVEL = 12
export const EMAIL_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/

export const UNIVERSITY_NUMBER_PATTERN = /^[A-Za-z0-9][A-Za-z0-9\-/_]{1,39}$/

/** A student this close to the finish line is treated as graduating. */
const GRADUATING_RATIO = 0.9

/**
 * Department id → its own and its faculty's name, plus the two numbers the
 * faculty sets for its programme: how many hours graduate, and how many years
 * the degree runs.
 */
export function buildDepartmentIndex(faculties, locale) {
  const index = new Map()
  for (const faculty of faculties || []) {
    const facultyName = localName(faculty, locale)
    for (const department of faculty.departments || []) {
      index.set(department.id, {
        facultyId: faculty.id,
        facultyName,
        facultyColor: faculty.color || '',
        facultyActive: faculty.is_active !== false,
        departmentName: localName(department, locale),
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
function placementOf({ isActive, studyStatus, departmentId, yearLevel, programmeYears }) {
  if (studyStatus === 'graduated') return 'graduated'
  if (studyStatus === 'suspended') return 'suspended'
  if (!isActive) return 'inactive'
  if (!departmentId) return 'noDepartment'
  if (programmeYears > 0 && yearLevel > programmeYears) return 'offProgramme'
  return 'ready'
}

/** A placement a coordinator should act on, rather than one that is simply by design. */
const BLOCKING_PLACEMENTS = ['noDepartment', 'offProgramme']

/**
 * Everything a row, the editor header and the dialogs display.
 *
 * Names are already localized inside the department index, so this needs no
 * locale of its own.
 */
export function decorateStudent(row, { departmentIndex, locale = 'ar' }) {
  const place = departmentIndex.get(row.department_id ?? '') ?? null
  const completedHours = Number(row.completed_hours) || 0
  const yearLevel = Number(row.year_level) || 0
  // Measured against their own programme; the faculty's numbers stand in for
  // a student who is in none yet.
  const program = row.program || null
  const graduationHours = program
    ? Number(program.total_credit_hours) || 0
    : (place?.graduationHours ?? 0)
  const programmeYears = program
    ? (program.level_thresholds || []).length ||
      Math.ceil((Number(program.duration_semesters) || 0) / 2)
    : (place?.programmeYears ?? 0)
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

  const details = row.details ?? null

  return {
    id: row.id,
    name: row.name ?? '',
    nameEn: row.name_en ?? '',
    phone: row.phone ?? '',
    email: row.email ?? '',
    avatar: row.avatar_url ?? '',
    initials: initialsOf(row.name),
    universityNumber: row.university_number ?? '',
    departmentId,
    departmentName: place?.departmentName ?? '',
    programId: row.program_id ?? '',
    programCode: program?.code ?? '',
    programName: program ? localName(program, locale) : '',
    // The year their hours put them in, when their programme says.
    expectedLevel: Number(row.expected_level) || 0,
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

    // Their own record, as far as a list knows it.
    gender: details?.gender ?? '',
    residency: details?.residency ?? '',
    nationality: details?.nationality ?? '',
    certificateType: details?.certificate_type ?? '',
    missing: Array.isArray(details?.missing) ? details.missing : [],
    incomplete: (details?.missing?.length ?? 0) > 0,
  }
}
