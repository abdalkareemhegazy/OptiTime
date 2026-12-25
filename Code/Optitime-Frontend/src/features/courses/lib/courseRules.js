/** What a course may be: the server's own bounds and choices, and what follows from them. */

/** Taught in classrooms, in labs, or both; its sections follow. */
export const CATEGORIES = ['theoretical', 'practical', 'mixed']
/** A section meets in a classroom or in a lab. */
export const SECTION_TYPES = ['room', 'lab']
/** Letters on the student's scale, or pass (P) and no pass (NP). */
export const GRADING_MODES = ['letter', 'pass_fail']

/** Hours a section is taught in a week. */
export const MAX_HOURS = 30
/** What a student earns for a course; 0 for one that earns none. */
export const MAX_CREDIT_HOURS = 30
export const MAX_LEVEL = 10
export const MAX_YEAR_LEVEL = 10
export const MAX_SECTIONS = 40
export const MAX_SECTION_CAPACITY = 5000
export const MAX_DESCRIPTION = 5000
export const MAX_NAME = 190
export const MAX_SECTION_NAME = 120
/**
 * A section may say how it is taught rather than leave it to the credit hours:
 * how many times a week it meets, and for how long each time. A three-credit
 * course can be one three-hour theory session and an hour and a half of lab,
 * so length and credit are kept apart.
 */
export const MAX_MEETINGS = 12
export const MIN_MEETING_MINUTES = 15
export const MAX_MEETING_MINUTES = 480
/**
 * Codes are identifiers the server upper-cases and keeps up to 50 characters.
 * Any script is accepted, as it is there: a stricter rule here would stop a
 * course whose existing code does not fit from ever being saved again.
 */
export const CODE_PATTERN = /^.{1,50}$/u

/** The kinds of section a category takes. */
export function sectionTypesFor(category) {
  if (category === 'practical') return ['lab']
  if (category === 'mixed') return ['room', 'lab']
  return ['room']
}

/** The hours a week a section of this kind is taught: its kind's own, else the course's. */
export function weeklyHours(course, type) {
  const own = type === 'lab' ? course.lab_consumed_hours : course.room_consumed_hours
  return Math.max(
    1,
    Number(own === '' || own === null || own === undefined ? course.required_hours : own) || 0,
  )
}

/**
 * Lectures a section's week makes, as the generator plans them: as many as
 * the section states, else one. A section is one lecture as long as its
 * teaching takes, whatever its hours (a three-hour course is one three-hour
 * lecture, not three of an hour); the generator splits it only when no
 * stretch of the week can hold it, which cannot be known here.
 */
export function meetingsFor(section) {
  const stated = Number(section?.meetings_per_week) || 0
  return stated > 0 ? Math.min(stated, MAX_MEETINGS) : 1
}

/** The sections that are held: a cancelled one is kept for its history alone. */
export const heldSections = (course) =>
  (course.sections || []).filter((section) => !section.cancelled)

/** The hours a week a course's sections teach, those somebody teaches, each what its kind carries. */
export const teachingHours = (course) =>
  heldSections(course)
    .filter((section) => section.instructor_ids.length)
    .reduce((sum, section) => sum + weeklyHours(course, section.section_type), 0)
