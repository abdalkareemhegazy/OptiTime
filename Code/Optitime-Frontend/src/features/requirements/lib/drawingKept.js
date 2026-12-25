/**
 * What is drawn and not saved, kept on this device: a window closed by mistake
 * loses nothing. One drawing a department.
 */
const placeOf = (departmentId) => `ot.board.${departmentId}`
const packed = ({ courses, spots, ...drawing }) => ({
  ...drawing,
  courses: [...courses.values()],
  spots: [...spots],
})
const unpacked = ({ courses, spots, ...drawing }) => ({
  ...drawing,
  courses: new Map(courses.map((course) => [course.id, course])),
  spots: new Map(spots),
})

/** @param {{ first: import('./drawing').Drawing, drawing: import('./drawing').Drawing, free: boolean }} work */
export function keep(departmentId, { first, drawing, free }) {
  try {
    const work = { at: Date.now(), free, first: packed(first), drawing: packed(drawing) }
    localStorage.setItem(placeOf(departmentId), JSON.stringify(work))
  } catch {
    // No room, or a private window: the drawing lasts while the board is open.
  }
}

export function kept(departmentId) {
  try {
    const work = JSON.parse(localStorage.getItem(placeOf(departmentId)))
    return work && { ...work, first: unpacked(work.first), drawing: unpacked(work.drawing) }
  } catch {
    return null
  }
}

export function letGo(departmentId) {
  try {
    localStorage.removeItem(placeOf(departmentId))
  } catch {
    // Nothing was kept.
  }
}
