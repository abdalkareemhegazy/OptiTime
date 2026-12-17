/**
 * Splitting a directory up by college.
 *
 * Four screens — rooms, equipment, teaching staff and students — all answer the
 * same first question: which college is this about? They each hold a different
 * kind of row, but every row reaches a faculty the same way, either by carrying
 * a `faculty_id` of its own (a room, a piece of equipment) or by inheriting one
 * from its department (a person). So the grouping lives here once rather than
 * four times, and the boxes on those pages cannot start disagreeing about what
 * belongs where.
 *
 * A row with no faculty is not an error. A lecture hall used by everyone and a
 * projector from the central store belong to no college on purpose, so they get
 * a box of their own instead of being hidden or forced into one.
 */

import { localName, text } from '@/lib/names'

/** The key used for rows that belong to no faculty. */
export const NO_FACULTY = '__none__'

/**
 * "Show all", chosen on the college picker. It cannot be the empty string:
 * an empty choice is what puts the picker up, so "show all" used to leave
 * the picker exactly where it was.
 */
export const ALL_FACULTIES = '__all__'

const DEFAULT_COLOR = '#5a43f0'

/**
 * The faculty a row belongs to, '' when it belongs to none.
 *
 * Rooms and equipment own a `faculty_id` outright; people inherit one from
 * their department and their directories spell it `facultyId`. Both are read
 * here so neither side has to be renamed to use the same boxes.
 */
function facultyIdOf(row) {
  return text(row?.faculty_id ?? row?.facultyId ?? row?.row?.faculty_id)
}

/**
 * Builds one box per faculty, plus a box for whatever belongs to no faculty.
 *
 * @param {Array<object>} rows       the directory, already decorated for display
 * @param {Array<object>} faculties  the structure, in its own order
 * @param {object} options
 * @param {string} options.locale
 * @param {string} options.sharedName   what to call the no-faculty box
 * @param {(row: object) => boolean} [options.countIf]  rows worth a second number
 * @returns {Array<{id,name,count,extra,color,isShared,empty}>}
 */
export function facultyGroups(rows, faculties, { locale, sharedName, countIf } = {}) {
  const list = Array.isArray(rows) ? rows : []
  const tally = new Map()

  const bump = (key, row) => {
    if (!tally.has(key)) tally.set(key, { count: 0, extra: 0 })
    const entry = tally.get(key)
    entry.count += 1
    if (typeof countIf === 'function' && countIf(row)) entry.extra += 1
  }

  for (const row of list) {
    bump(facultyIdOf(row) || NO_FACULTY, row)
  }

  return facultyBoxes(tally, faculties, { locale, sharedName })
}

/**
 * The same boxes when the rows are counted elsewhere (a list the server pages).
 *
 * @param {Map<string, {count: number, extra: number}>} tally by faculty id, NO_FACULTY for none
 */
export function facultyBoxes(tally, faculties, { locale, sharedName } = {}) {
  const groups = (Array.isArray(faculties) ? faculties : []).map((faculty) => {
    const entry = tally.get(text(faculty.id)) ?? { count: 0, extra: 0 }
    return {
      id: text(faculty.id),
      name: localName(faculty, locale),
      count: entry.count,
      extra: entry.extra,
      color: /^#[0-9a-f]{6}$/i.test(text(faculty.color)) ? faculty.color : DEFAULT_COLOR,
      isShared: false,
      empty: entry.count === 0,
    }
  })

  // The shared box is only worth showing when something is actually in it.
  const shared = tally.get(NO_FACULTY)
  if (shared) {
    groups.push({
      id: NO_FACULTY,
      name: text(sharedName),
      count: shared.count,
      extra: shared.extra,
      color: '#5b6081',
      isShared: true,
      empty: false,
    })
  }

  return groups
}

/**
 * Keeps the rows of one box.
 *
 * `selected` is '' for "no box chosen yet", which returns everything so a page
 * can still show a full list when it wants one.
 */
export function inFaculty(rows, selected) {
  const list = Array.isArray(rows) ? rows : []
  const key = text(selected)
  if (!key || key === ALL_FACULTIES) return list
  if (key === NO_FACULTY) return list.filter((row) => !facultyIdOf(row))
  return list.filter((row) => facultyIdOf(row) === key)
}
