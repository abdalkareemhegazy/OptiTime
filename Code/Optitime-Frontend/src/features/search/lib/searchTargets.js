/**
 * Where each kind of result lives, and what it looks like.
 *
 * A result is not a page of its own: every one of these things is a row on a
 * screen that already exists. So opening a result means going to that screen
 * with the search already filled in, which is what a person would have done by
 * hand — and it leaves them somewhere they can carry on working rather than on
 * a dead end.
 */
const TARGETS = {
  course: { path: '/admin/courses', icon: 'bi bi-journal-bookmark', needs: 'courses.view' },
  room: { path: '/admin/rooms', icon: 'bi bi-door-open', needs: 'rooms.view' },
  instructor: {
    path: '/admin/instructors',
    icon: 'bi bi-person-video3',
    needs: 'instructors.view',
  },
  student: { path: '/admin/students', icon: 'bi bi-mortarboard', needs: 'users.view' },
  user: { path: '/admin/users', icon: 'bi bi-people', needs: 'users.view' },
  department: { path: '/admin/organization', icon: 'bi bi-diagram-3', needs: 'departments.view' },
  faculty: { path: '/admin/organization', icon: 'bi bi-bank', needs: 'faculties.view' },
  specialization: {
    path: '/admin/specialities',
    icon: 'bi bi-bookmark-star',
    needs: 'specializations.view',
  },
  semester: { path: '/admin/semesters', icon: 'bi bi-calendar-range', needs: 'semesters.view' },
}

/**
 * Whether this person can find anything at all.
 *
 * The server would answer a teacher's search with nothing every time, because
 * every group inside is gated. Rather than offer a box that can only ever say
 * "nothing matches", the box itself is left out for roles that hold none of
 * these permissions.
 */
export function canSearchAnything(permissions) {
  const held = new Set(permissions ?? [])
  return Object.values(TARGETS).some((target) => held.has(target.needs))
}

export function iconFor(type) {
  return TARGETS[type]?.icon ?? 'bi bi-dot'
}

/**
 * The route that opens a result.
 *
 * The screen is told what was searched for, not which row was chosen: its own
 * search box then holds the same words, so the person sees why they landed
 * where they did and can widen or narrow it from there.
 */
export function routeFor(item, type) {
  const target = TARGETS[type]
  if (!target) return null
  // The name, not the badge: a room's badge is its kind ("lab"), which as a
  // search term would match every lab in the university.
  const needle = `${item?.title || item?.badge || ''}`.trim()

  return { path: target.path, query: needle ? { q: needle } : {} }
}

/** Every kind this build knows how to open. */
export function knownTypes() {
  return Object.keys(TARGETS)
}

/**
 * The results as one flat list, in the order the keyboard walks them.
 *
 * @returns {Array<{type: string, item: object, index: number}>}
 */
export function flatten(groups) {
  const rows = []
  for (const group of groups ?? []) {
    for (const item of group.items ?? []) {
      rows.push({ type: group.type, item, index: rows.length })
    }
  }
  return rows
}
