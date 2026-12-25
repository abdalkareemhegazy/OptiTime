/** What a drawing changed: said one by one, sent to the server, and drawn again over a newer map. */
import { brought, drawn, erased, moved, penOf, withGrade, withOther, withWay } from './drawing'

const byKey = (list) => new Map(list.map((one) => [one.key, one]))

/** The courses a line of a group stands with, in a word: the group's number says nothing by itself. */
const besides = (drawing, line) =>
  drawing.lines
    .filter((one) => one.to === line.to && one.soft === line.soft && one.group === line.group)
    .map((one) => one.from)
    .sort()
    .join()

const sameTie = (before, a, now, b) => {
  if (penOf(a) !== penOf(b) || a.from !== b.from) return false
  if ('both' in a) return a.both === b.both
  return a.grade === b.grade && besides(before, a) === besides(now, b)
}

/**
 * Each thing that is another than it was.
 *
 * @param {import('./drawing').Drawing} before
 * @param {import('./drawing').Drawing} now
 * @returns {Array<{ key: string, what: 'added'|'moved'|'drawn'|'erased'|'changed', id?: string, tie?: any, stage?: number|null }>}
 */
export function changesOf(before, now) {
  return [...courseChangesOf(before, now), ...tieChangesOf(before, now)]
}

/** The courses added, and those moved to another stage. */
function courseChangesOf(before, now) {
  return [...now.courses.values()].flatMap((course) => {
    if (course.fresh) return [{ key: course.id, what: 'added', id: course.id }]
    const was = before.courses.get(course.id)
    // Brought from another department, it changes nothing until a line ties it.
    if (!was || was.stage === course.stage) return []
    return [{ key: course.id, what: 'moved', id: course.id, stage: course.stage }]
  })
}

/**
 * The lines and pairs drawn, changed and taken out. One that went with a
 * course leaving the board is not taken out: it is still the university's.
 */
export function tieChangesOf(before, now) {
  const [were, are] = [before, now].map((one) => byKey([...one.lines, ...one.pairs]))
  const ties = [...are.values()].flatMap((tie) => {
    const was = were.get(tie.key)
    if (!was) return [{ key: tie.key, what: 'drawn', tie }]
    return sameTie(before, was, now, tie) ? [] : [{ key: tie.key, what: 'changed', tie }]
  })
  const gone = [...were.values()]
    .filter((tie) => !are.has(tie.key) && now.courses.has(tie.from) && now.courses.has(tie.to))
    .map((tie) => ({ key: tie.key, what: 'erased', tie }))
  return [...ties, ...gone]
}

/** A course's requirements of one kind, as the server takes them: the groups in their order. */
function groupsOf(drawing, id, soft) {
  const groups = new Map()
  for (const line of drawing.lines) {
    if (line.to !== id || line.soft !== soft) continue
    const item = { course: line.from, min_grade: line.grade || null }
    groups.set(line.group, [...(groups.get(line.group) ?? []), item])
  }
  return [...groups.entries()].sort(([a], [b]) => a - b).map(([, items]) => items)
}

/** The drawing's changes as the server takes them: the requirements of each course touched, whole. */
export function bodyOf(answer, before, now) {
  return {
    department_id: answer.department_id,
    stamp: answer.stamp,
    courses: freshOf(now, (course) => ({ level: course.stage })),
    years: changesOf(before, now)
      .filter((change) => change.what === 'moved')
      .map((change) => ({ course: change.id, level: change.stage })),
    ...tiesBodyOf(before, now),
  }
}

/** The courses added in the drawing, as the server makes them, with what else the sheet says of each. */
export const freshOf = (now, more) =>
  [...now.courses.values()]
    .filter((course) => course.fresh)
    .map((course) => ({
      key: course.id,
      code: course.code,
      name_ar: course.name_ar,
      name_en: course.name_en,
      credit_hours: Number(course.credit_hours),
      required_hours: Number(course.required_hours),
      category: course.category,
      ...more(course),
    }))

/** The requirements of every course a line was drawn to or taken from, whole, and the pairs tied or untied. */
export function tiesBodyOf(before, now) {
  const requirement = (tie) => !('both' in tie)
  const ties = tieChangesOf(before, now)
  const touched = [
    ...new Set(
      ties
        .map(({ tie }) => tie)
        .filter(requirement)
        .map((tie) => tie.to),
    ),
  ]
  // A line that became a pair, or the other way round, took the place of one that was.
  const [were, are] = [byKey(before.pairs), byKey(now.pairs)]
  return {
    requirements: touched
      .filter((id) => now.courses.has(id))
      .map((id) => ({
        course: id,
        prerequisites: groupsOf(now, id, false),
        corequisites: groupsOf(now, id, true),
      })),
    equivalents: [
      ...[...were.values()]
        .filter((pair) => !are.has(pair.key))
        .map((pair) => ({ course: pair.to, other: pair.from, direction: null })),
      ...[...are.values()]
        .filter((pair) => {
          const was = were.get(pair.key)
          return !was || was.both !== pair.both || was.from !== pair.from
        })
        .map((pair) => ({
          course: pair.to,
          other: pair.from,
          direction: pair.both ? 'both' : 'counts_for_this',
        })),
    ],
  }
}

/**
 * The same changes over a newer map, where it still has what they are about.
 *
 * @param {import('./drawing').Drawing} fresh the newer map, as it begins
 * @param {import('./drawing').Drawing} before
 * @param {import('./drawing').Drawing} now
 */
export function redrawnOver(fresh, before, now) {
  let drawing = { ...fresh, courses: new Map(fresh.courses), spots: now.spots }
  for (const course of now.courses.values()) {
    if (course.brought && !drawing.courses.has(course.id)) drawing = brought(drawing, course)
  }
  for (const { what, id, stage } of courseChangesOf(before, now)) {
    if (what === 'added') {
      drawing.courses.set(id, now.courses.get(id))
      drawing = moved(drawing, id, now.courses.get(id).stage)
    } else if (drawing.courses.has(id)) drawing = moved(drawing, id, stage)
  }
  return tiesOver(drawing, before, now)
}

/** The lines and pairs drawn, changed and taken out, done again over another drawing that has their courses. */
export function tiesOver(start, before, now) {
  let drawing = start
  for (const { what, tie, key } of tieChangesOf(before, now)) {
    drawing = erased(drawing, key)
    if (what === 'erased' || !drawing.courses.has(tie.from) || !drawing.courses.has(tie.to)) {
      continue
    }
    drawing = drawn(drawing, { from: tie.from, to: tie.to, pen: penOf(tie) })
    if ('both' in tie) {
      drawing = withWay(drawing, key, { both: tie.both, from: tie.from, to: tie.to })
      continue
    }
    drawing = withGrade(drawing, key, tie.grade)
    const beside = now.lines.filter(
      (one) => one.key !== key && one.to === tie.to && one.soft === tie.soft,
    )
    const with_ = beside.find((one) => one.group === tie.group)
    const there = with_ && drawing.lines.find((one) => one.key === with_.key)
    if (there) {
      drawing = withOther(
        drawing,
        drawing.lines.find((one) => one.key === key),
        there,
      )
    }
  }
  return drawing
}

/** The server's reasons for refusing a line that there are words for. */
const SAID = ['loop', 'archived', 'equivalent', 'requirement', 'reach', 'missing']
export const saidOf = (reason) => (SAID.includes(reason) ? reason : 'invalid')

/**
 * What the server refused, by what it is in the drawing: a course added by its
 * id and field, a line by its key.
 *
 * @param {Record<string, string[]>} errors
 * @param {ReturnType<typeof bodyOf>} body
 */
export function refusedOf(errors, body) {
  const refused = {}
  for (const [field, [reason]] of Object.entries(errors ?? {})) {
    const [list, at, name, group, item] = field.split('.')
    const one = body[list]?.[at]
    if (!one) continue
    if (list === 'courses') refused[one.key] = { ...refused[one.key], [name]: reason }
    else if (list === 'equivalents') refused[[one.course, one.other].sort().join('=')] = reason
    else if (list === 'requirements' && item !== undefined) {
      refused[`${one[name][group][item].course}>${one.course}`] = reason
    } else refused[one.course] = reason
  }
  return refused
}
