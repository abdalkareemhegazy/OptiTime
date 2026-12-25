/**
 * A study plan as the requirements board draws it: its courses in their
 * terms, each in its group, and those outside it that they need, in the first
 * term of their own year, dashed. Every line between two courses on the board
 * is the university's: drawn here, it changes for every plan. A course that
 * joins the plan comes with its lines; one that leaves stays only while a
 * course of the plan needs it.
 */
import {
  brought,
  firstTermOf,
  moved,
  removed,
  tidied,
  written,
} from '@/features/requirements/lib/drawing'
import {
  freshOf,
  tieChangesOf,
  tiesBodyOf,
  tiesOver,
} from '@/features/requirements/lib/drawingChanges'
import { columnsOf } from '@/features/requirements/lib/mapOrder'
import { compareCodes } from '@/lib/formats'

/** The server's: terms a plan may have. */
const MAX_TERMS = 20

/** A name no other has, on this page or in a drawing kept from before it. */
const since = Date.now().toString(36)
let serial = 0
const another = () => `group-${since}-${(serial += 1)}`

const lineOf = (edge) => ({
  key: `${edge.from}>${edge.to}`,
  from: edge.from,
  to: edge.to,
  soft: edge.type === 'corequisite',
  group: edge.group_no,
  grade: edge.min_grade ?? '',
})
const pairOf = (pair) => ({
  key: [pair.from, pair.to].sort().join('='),
  from: pair.from,
  to: pair.to,
  both: pair.both,
})

/**
 * What a plan is drawn among: every course of the university, outside the
 * plan until it joins, with its department and in how many other
 * programmes' plans it is; and every line and pair.
 *
 * @param {Record<string, any>} answer `GET /study-plans/{id}/drawing`
 */
export function universityOf(answer) {
  const departments = new Map(
    answer.places.flatMap((college) => college.departments).map((one) => [one.id, one]),
  )
  const draws = answer.draws_in === null ? null : new Set(answer.draws_in)
  const courses = new Map(
    answer.courses.map((course) => [
      course.id,
      {
        ...course,
        external: true,
        department: departments.get(course.department_id) ?? null,
        needed_by: course.programs,
        // Its requirements are this person's to draw where they may change its department's courses.
        fixed: draws !== null && !draws.has(course.department_id),
        still: false,
      },
    ]),
  )
  return { courses, lines: answer.edges.map(lineOf), pairs: answer.pairs.map(pairOf) }
}

/** The drawing as it begins: what the server has. */
export function planBegun(answer, university = universityOf(answer)) {
  const courses = new Map()
  for (const group of answer.groups) {
    for (const entry of group.courses) {
      const course = university.courses.get(entry.course_id)
      courses.set(course.id, {
        ...course,
        external: false,
        stage: entry.recommended_semester,
        group: group.id,
        entry: entry.id,
      })
    }
  }
  for (const line of university.lines) {
    if (courses.has(line.to) && !courses.has(line.from)) {
      const course = university.courses.get(line.from)
      courses.set(course.id, { ...course, stage: firstTermOf(course.level) })
    }
  }
  const sorted = new Map([...courses].sort(([, a], [, b]) => compareCodes(a.code, b.code)))
  const on = (tie) => sorted.has(tie.from) && sorted.has(tie.to)
  const terms = Array.from({ length: answer.program.duration_semesters }, (_, at) => at + 1)
  return tidied({
    kind: 'term',
    perStage: 1,
    most: MAX_TERMS,
    courses: sorted,
    columns: columnsOf([...sorted.values()], terms),
    spots: new Map(),
    lines: university.lines.filter(on),
    pairs: university.pairs.filter(on),
    groups: answer.groups.map((group) => ({
      key: group.id,
      id: group.id,
      type: group.type,
      name_ar: group.name_ar,
      name_en: group.name_en,
      min: group.min_credit_hours,
    })),
  })
}

/* ---- Courses joining and leaving ------------------------------------------------------------------ */

const inPlan = (drawing, id) => {
  const course = drawing.courses.get(id)
  return Boolean(course) && !course.external
}

/**
 * A course that came onto the board, with the university's lines between it
 * and the courses there; of the plan, with what it needs from outside it.
 */
export function arrived(drawing, id, university) {
  let next = drawing
  const there = (other) => next.courses.has(other)
  const touching = (tie) => (tie.from === id && there(tie.to)) || (tie.to === id && there(tie.from))
  const known = new Set([...next.lines, ...next.pairs].map((tie) => tie.key))
  const fresh = (ties) => ties.filter((tie) => touching(tie) && !known.has(tie.key))
  next = {
    ...next,
    lines: [...next.lines, ...fresh(university.lines)],
    pairs: [...next.pairs, ...fresh(university.pairs)],
  }
  if (!inPlan(next, id)) return next
  for (const line of university.lines.filter((one) => one.to === id && !there(one.from))) {
    const course = university.courses.get(line.from)
    next = brought(next, { ...course, stage: firstTermOf(course.level) })
    next = written(next, course.id, { brought: false })
    next = { ...next, lines: [...next.lines, line] }
  }
  return next
}

/** Those outside the plan that no course of it needs any longer, unless the hand put them there. */
function pruned(drawing) {
  let next = drawing
  for (;;) {
    const loose = [...next.courses.values()].find(
      (course) =>
        course.external &&
        !course.brought &&
        !next.lines.some((line) => line.from === course.id && inPlan(next, line.to)),
    )
    if (!loose) return next
    next = removed(next, loose.id)
  }
}

/** A course of the plan let go: it stays outside it while one of its courses needs it. */
export function left(drawing, id) {
  const course = drawing.courses.get(id)
  if (course.fresh) return pruned(removed(drawing, id))
  const needed = drawing.lines.some((line) => line.from === id && inPlan(drawing, line.to))
  const next = needed
    ? written(moved(drawing, id, firstTermOf(course.level)), id, { external: true, group: null })
    : removed(drawing, id)
  return pruned(next)
}

/* ---- Its groups ------------------------------------------------------------------------------ */

/** Another group, at the end, with the names a group of its type starts with. */
export function withGroup(drawing, type, names) {
  const group = { key: another(), id: null, type, ...names[type], min: 0 }
  return { drawing: { ...drawing, groups: [...drawing.groups, group] }, key: group.key }
}

export const groupWritten = (drawing, key, what) => ({
  ...drawing,
  groups: drawing.groups.map((group) => (group.key === key ? { ...group, ...what } : group)),
})

/** A group a place up or down. */
export function groupMoved(drawing, key, by) {
  const groups = [...drawing.groups]
  const at = groups.findIndex((group) => group.key === key)
  const to = Math.max(0, Math.min(groups.length - 1, at + by))
  groups.splice(to, 0, ...groups.splice(at, 1))
  return { ...drawing, groups }
}

/** A group taken out; its courses go to another, or leave the plan. */
export function withoutGroup(drawing, key, to = '') {
  let next = { ...drawing, groups: drawing.groups.filter((group) => group.key !== key) }
  for (const course of drawing.courses.values()) {
    if (course.external || course.group !== key) continue
    next = to ? written(next, course.id, { group: to }) : left(next, course.id)
  }
  return next
}

/** The credit hours a group's courses hold. */
export const heldBy = (drawing, key) =>
  [...drawing.courses.values()]
    .filter((course) => !course.external && course.group === key)
    .reduce((sum, course) => sum + (Number(course.credit_hours) || 0), 0)

/* ---- What it changed ------------------------------------------------------------------------- */

const GROUP_FIELDS = ['type', 'name_ar', 'name_en', 'min']

/**
 * Each thing that is another than it was: a course added, joined, left,
 * moved to another term or to another group; a group added, changed,
 * removed, or the groups put in another order; and the lines.
 */
export function planChangesOf(before, now) {
  const courses = [...now.courses.values()].flatMap((course) => {
    const { id } = course
    if (course.fresh) return [{ key: id, what: 'added', id, stage: course.stage }]
    if (!inPlan(now, id)) return []
    if (!inPlan(before, id)) return [{ key: id, what: 'joined', id, stage: course.stage }]
    const was = before.courses.get(id)
    if (was.stage !== course.stage) return [{ key: id, what: 'moved', id, stage: course.stage }]
    if (was.group !== course.group) return [{ key: id, what: 'regrouped', id, group: course.group }]
    return []
  })
  const gone = [...before.courses.values()]
    .filter((course) => !course.external && !inPlan(now, course.id))
    .map(({ id }) => ({ key: id, what: 'left', id }))

  const were = new Map(before.groups.map((group) => [group.key, group]))
  const are = new Set(now.groups.map((group) => group.key))
  const groups = now.groups.flatMap((group) => {
    const was = were.get(group.key)
    if (!was) return [{ key: `group:${group.key}`, what: 'groupAdded', group: group.key }]
    const same = GROUP_FIELDS.every((field) => was[field] === group[field])
    return same ? [] : [{ key: `group:${group.key}`, what: 'groupChanged', group: group.key }]
  })
  const dropped = before.groups
    .filter((group) => !are.has(group.key))
    .map((group) => ({ key: `group:${group.key}`, what: 'groupRemoved', group: group.key }))
  const order = (drawing) =>
    drawing.groups
      .map((group) => group.key)
      .filter((key) => were.has(key) && are.has(key))
      .join()
  const ordered = order(before) === order(now) ? [] : [{ key: 'groups', what: 'groupsOrdered' }]

  return [...courses, ...gone, ...groups, ...dropped, ...ordered, ...tieChangesOf(before, now)]
}

/** The plan as the server takes it: its groups whole, each with its courses in their order, and what was drawn. */
export function planBodyOf(answer, before, now) {
  const order = now.columns.flatMap((column) => column.ids)
  const coursesOf = (key) =>
    order
      .map((id) => now.courses.get(id))
      .filter((course) => !course.external && course.group === key)
      .map((course) => ({
        id: course.entry ?? null,
        course_id: course.id,
        recommended_semester: course.stage,
      }))
  return {
    stamp: answer.stamp,
    courses: freshOf(now, (course) => ({
      level: course.level,
      department_id: course.department_id,
    })),
    ...tiesBodyOf(before, now),
    groups: now.groups.map((group) => ({
      id: group.id,
      type: group.type,
      name_ar: group.name_ar,
      name_en: group.name_en,
      min_credit_hours: Number(group.min) || 0,
      courses: coursesOf(group.key),
    })),
  }
}

/**
 * The same changes over the plan as it is now, where it still has what they
 * are about: its groups as they were drawn, each course in or out of it, in
 * its term and group, and the lines.
 */
export function planRedrawnOver(fresh, before, now, university) {
  const known = new Set(fresh.groups.map((group) => group.id))
  let drawing = {
    ...fresh,
    spots: now.spots,
    groups: now.groups.map((group) => (known.has(group.id) ? group : { ...group, id: null })),
  }
  for (const change of planChangesOf(before, now)) {
    const course = now.courses.get(change.id)
    if (change.what === 'added') {
      drawing = { ...drawing, courses: new Map(drawing.courses).set(change.id, course) }
      drawing = moved(drawing, change.id, course.stage)
    } else if (change.what === 'joined' && university.courses.has(change.id)) {
      if (!drawing.courses.has(change.id))
        drawing = brought(drawing, university.courses.get(change.id))
      drawing = arrived(
        moved(drawing, change.id, course.stage, Infinity, course.group),
        change.id,
        university,
      )
    } else if (change.what === 'left' && inPlan(drawing, change.id)) {
      drawing = left(drawing, change.id)
    } else if (['moved', 'regrouped'].includes(change.what) && inPlan(drawing, change.id)) {
      drawing = written(moved(drawing, change.id, course.stage), change.id, { group: course.group })
    }
  }
  return tiesOver(drawing, before, now)
}
