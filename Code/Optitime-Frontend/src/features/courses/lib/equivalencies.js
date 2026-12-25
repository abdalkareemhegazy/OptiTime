/**
 * A course's equivalent courses (Phase 4, step 4): passing one counts as
 * passing the other. Seen from one course, each equivalent counts one way:
 *
 *   both              passing either counts for the other
 *   counts_for_this   passing the other course counts for this one
 *   counts_for_other  passing this course counts for the other one
 *
 * Only a pair written down counts: equivalencies do not chain.
 */

export const DIRECTIONS = ['both', 'counts_for_this', 'counts_for_other']
export const MAX_EQUIVALENCIES = 30
export const MAX_NOTES = 500

/** The arrow each direction is drawn with, read from this course. */
export const DIRECTION_ICONS = {
  both: 'bi bi-arrow-left-right',
  counts_for_this: 'bi bi-box-arrow-in-down',
  counts_for_other: 'bi bi-box-arrow-up',
}

function direction(value) {
  return DIRECTIONS.includes(value) ? value : 'both'
}

/** A course's equivalencies from the API, as the row keeps them. */
export function equivalenciesFromApi(apiCourse) {
  return (Array.isArray(apiCourse?.equivalencies) ? apiCourse.equivalencies : [])
    .filter((item) => item && item.course_id)
    .map((item) => ({
      course_id: String(item.course_id),
      direction: direction(item.direction),
      notes: item.notes ? String(item.notes) : '',
    }))
}

/** The request body's list. */
export function equivalenciesToApi(items) {
  return (items || [])
    .filter((item) => item && item.course_id)
    .map((item) => ({
      course_id: item.course_id,
      direction: direction(item.direction),
      notes: String(item.notes ?? '').trim() || null,
    }))
}

export function copyEquivalencies(items) {
  return (items || []).map((item) => ({ ...item }))
}

/** Every course the list names. */
export function equivalentIds(items) {
  return (items || []).map((item) => item.course_id)
}

/**
 * The list with what each course is, for display.
 *
 * @param {Map<string, {code: string, name: string, archived?: boolean, departmentId?: string}>} courseIndex
 */
export function describeEquivalencies(items, courseIndex) {
  return (items || []).map((item) => {
    const course = courseIndex.get(item.course_id)
    return {
      id: item.course_id,
      code: course?.code || '',
      name: course?.name || '',
      archived: Boolean(course?.archived),
      departmentId: course?.departmentId || '',
      missing: !course,
      direction: direction(item.direction),
      notes: item.notes || '',
    }
  })
}
