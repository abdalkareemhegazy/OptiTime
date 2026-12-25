/**
 * Requirements as they are drawn: the courses in their stages of study (the years
 * of a department's map, the terms of a plan),
 * the lines between them, and the ones that count for each other. Each thing
 * done gives another drawing and leaves the one before as it was, so it can be
 * taken back.
 *
 * @typedef {{ key: string, from: string, to: string, soft: boolean, group: number, grade: string }} Line
 *   `to` needs `from`; soft, the two may be studied together; lines of one
 *   group into one course: any of them will do
 * @typedef {{ key: string, from: string, to: string, both: boolean }} Pair
 *   passing `from` counts for `to`, and `both` ways round
 * @typedef {{
 *   courses: Map<string, any>, columns: Array<{ stage: number|null, ids: string[] }>,
 *   spots: Map<string, { x: number, y: number }>, lines: Line[], pairs: Pair[],
 * }} Drawing the courses in their years, in order; and, drawn freely, where the hand put each
 */
import { columnsOf, untangled } from '@/features/requirements/lib/mapOrder'
import { stagesFor } from '@/features/requirements/lib/spread'
import { compareCodes } from '@/lib/formats'

/** What a line says, chosen before it is drawn: passed before, studied with, or counts for. */
export const PENS = ['needs', 'with', 'equals']
/** Years to draw in, whether or not there is a course in them yet. */
const STAGES = 4
export const MAX_STAGE = 10
/** The server's: requirements of one kind a course may have, and courses any of which will do. */
const MOST_GROUPS = 10
const MOST_OF_ONE = 12

/** A name no other has, on this page or in a drawing kept from before it. */
const since = Date.now().toString(36)
let serial = 0
const another = (what) => `${what}-${since}-${(serial += 1)}`

/**
 * What a course of the board may have done to it. Its requirements are not
 * drawn where they are not this person's (`fixed`: another department's
 * course on its map, or one they may not change); it is not moved where its
 * place is not theirs (`still`). Said, or else it follows from being another's.
 */
export const isFixed = (course) => course.fixed ?? Boolean(course.external)
export const isStill = (course) => course.still ?? Boolean(course.external)

/** The stages there can be: a department's years, or as many terms as a plan may have. */
export const mostOf = (drawing) => drawing.most ?? MAX_STAGE

/** A plan's stage is a term, two to a year: a course outside it stands in the first of its own year. */
const TERMS_A_YEAR = 2
export const firstTermOf = (year) => (year ? (year - 1) * TERMS_A_YEAR + 1 : null)
export const stageOfLevel = (drawing, level) =>
  drawing.kind === 'term' ? firstTermOf(level) : level

/** The drawing as it begins: what the server has. */
export function begun(answer) {
  const courses = new Map(
    [...answer.nodes]
      .sort((a, b) => compareCodes(a.code, b.code))
      .map((node) => [node.id, { ...node, stage: node.level }]),
  )
  const lines = answer.edges.map((edge) => ({
    key: `${edge.from}>${edge.to}`,
    from: edge.from,
    to: edge.to,
    soft: edge.type === 'corequisite',
    group: edge.group_no,
    grade: edge.min_grade ?? '',
  }))
  // Each pair is told by both its courses: once is enough. The others are not on this map.
  const pairs = new Map()
  for (const [id, items] of Object.entries(answer.equivalents)) {
    for (const item of items) {
      if (!courses.has(item.course_id) || !courses.has(id)) continue
      const onward = item.direction === 'counts_for_other'
      const [from, to] = onward ? [id, item.course_id] : [item.course_id, id]
      const key = [id, item.course_id].sort().join('=')
      pairs.set(key, { key, from, to, both: item.direction === 'both' })
    }
  }
  const stages = Array.from({ length: STAGES }, (_, at) => at + 1)
  return tidied({
    courses,
    columns: columnsOf([...courses.values()], stages),
    spots: new Map(),
    lines,
    pairs: [...pairs.values()],
  })
}

/** Its courses in the order that crosses the fewest lines; drawn freely, each to find its place again. */
export const tidied = (drawing) => ({
  ...drawing,
  columns: untangled(drawing.columns, drawing.lines),
  spots: new Map(),
})

/* ---- The years ------------------------------------------------------------------------------ */

export const lastStage = (drawing) =>
  Math.max(0, ...drawing.columns.map((column) => column.stage ?? 0))

const inOrder = (columns) =>
  [...columns].sort((a, b) => (a.stage ?? Infinity) - (b.stage ?? Infinity))

/** Another year after the last. */
export const withStage = (drawing) => ({
  ...drawing,
  columns: inOrder([...drawing.columns, { stage: lastStage(drawing) + 1, ids: [] }]),
})

/** The last year gone, when there is nothing in it. */
export const withoutStage = (drawing) => ({
  ...drawing,
  columns: drawing.columns.filter((column) => column.stage !== lastStage(drawing)),
})

/** Every course that has no year given one, from the lines between them. */
export function shared(drawing) {
  const stages = Math.max(1, lastStage(drawing))
  // A plan's course comes no earlier than the year it is suggested for.
  const floor = drawing.kind === 'term' ? (course) => firstTermOf(course.level) ?? 1 : undefined
  let next = drawing
  for (const [id, stage] of stagesFor(drawing, stages, mostOf(drawing), drawing.perStage, floor)) {
    next = moved(next, id, stage)
  }
  return tidied(next)
}

/** The courses that have no year yet. */
export const stageless = (drawing) =>
  [...drawing.courses.values()].filter((course) => !course.external && course.stage === null)

/* ---- What may be drawn ------------------------------------------------------------------- */

/**
 * Whether a course hangs on another already: '' when it does not, 'with' by
 * courses studied together alone, 'needs' once one of them is passed first.
 */
function hangs(lines, id, on) {
  const seen = new Map([[on, '']])
  const open = [on]
  while (open.length) {
    const here = open.pop()
    for (const line of lines.filter((one) => one.from === here)) {
      const how = seen.get(here) === 'needs' || !line.soft ? 'needs' : 'with'
      if (seen.get(line.to) === how || seen.get(line.to) === 'needs') continue
      seen.set(line.to, how)
      open.push(line.to)
    }
  }
  return id === on ? '' : (seen.get(id) ?? '')
}

const tieOf = (drawing, a, b) =>
  [...drawing.lines, ...drawing.pairs].find(
    (one) => (one.from === a && one.to === b) || (one.from === b && one.to === a),
  )

/**
 * Why a line cannot be drawn, or ''.
 *
 * @param {Drawing} drawing
 * @param {{ from: string, to: string, pen: string }} line
 */
export function refusal(drawing, { from, to, pen }) {
  if (from === to) return 'self'
  const [needed, course] = [drawing.courses.get(from), drawing.courses.get(to)]
  if (isFixed(course)) return 'theirs'
  if (pen === 'equals' && isFixed(needed)) return 'theirs'
  if (tieOf(drawing, from, to)) return 'there'
  if (pen === 'equals') return ''
  if (!needed.is_active) return 'archived'
  const round = hangs(drawing.lines, from, to)
  if (round === 'needs' || (round && pen === 'needs')) return 'loop'
  const groups = new Set(
    drawing.lines
      .filter((one) => one.to === to && one.soft === (pen === 'with'))
      .map((one) => one.group),
  )
  return groups.size >= MOST_GROUPS ? 'full' : ''
}

/* ---- What is drawn ------------------------------------------------------------------------- */

const freeGroup = (drawing, to, soft) =>
  Math.max(
    0,
    ...drawing.lines.filter((one) => one.to === to && one.soft === soft).map((one) => one.group),
  ) + 1

/** A line drawn; of requirements, one the course needs beside the others. */
export function drawn(drawing, { from, to, pen }) {
  if (pen === 'equals') {
    const pair = { key: [from, to].sort().join('='), from, to, both: true }
    return { ...drawing, pairs: [...drawing.pairs, pair] }
  }
  const soft = pen === 'with'
  const line = { key: `${from}>${to}`, from, to, soft, group: freeGroup(drawing, to, soft) }
  return { ...drawing, lines: [...drawing.lines, { ...line, grade: '' }] }
}

/** A line or a pair taken out. */
export const erased = (drawing, key) => ({
  ...drawing,
  lines: drawing.lines.filter((line) => line.key !== key),
  pairs: drawing.pairs.filter((pair) => pair.key !== key),
})

/** What a line says. */
export const penOf = (tie) => {
  if ('both' in tie) return 'equals'
  return tie.soft ? 'with' : 'needs'
}

/** A line made to say something else. */
export function redrawn(drawing, tie, pen) {
  return drawn(erased(drawing, tie.key), { from: tie.from, to: tie.to, pen })
}

const changed = (list, key, what) =>
  list.map((one) => (one.key === key ? { ...one, ...what } : one))

/** The lowest grade a line asks for, or the way a pair counts. */
export const withGrade = (drawing, key, grade) => ({
  ...drawing,
  lines: changed(drawing.lines, key, { grade }),
})
export const withWay = (drawing, key, way) => ({
  ...drawing,
  pairs: changed(drawing.pairs, key, way),
})

/** A line made one of those any of which will do; with no other line, one needed by itself. */
export function withOther(drawing, line, other) {
  const group = other ? other.group : freeGroup(drawing, line.to, line.soft)
  return { ...drawing, lines: changed(drawing.lines, line.key, { group }) }
}

/** The other requirements of the same kind its course has, for a line to stand with: one line each. */
export function othersOf(drawing, line) {
  const beside = drawing.lines.filter(
    (one) => one.to === line.to && one.soft === line.soft && one.key !== line.key,
  )
  const groups = [...new Set(beside.map((one) => one.group))]
  return groups
    .map((group) => beside.filter((one) => one.group === group))
    .filter((group) => group[0].group === line.group || group.length < MOST_OF_ONE)
}

/* ---- Courses ------------------------------------------------------------------------------- */

/** The years without a course; those with no year have a column only while there are any. */
const columnsBut = (drawing, id) =>
  drawing.columns
    .map(({ stage, ids }) => ({ stage, ids: ids.filter((one) => one !== id) }))
    .filter(({ stage, ids }) => stage !== null || ids.length)

/** A course put in a year, at a place among the others. */
function standing(drawing, id, stage, at = Infinity) {
  let columns = columnsBut(drawing, id)
  if (!columns.some((column) => column.stage === stage)) {
    columns = inOrder([...columns, { stage, ids: [] }])
  }
  columns.find((column) => column.stage === stage).ids.splice(at, 0, id)
  const courses = new Map(drawing.courses)
  courses.set(id, { ...courses.get(id), stage })
  return { ...drawing, columns, courses }
}

/**
 * What being put in a stage makes of a course: on a department's map, its
 * year; on a plan's, a course of the plan (of the group asked for, if it was
 * outside it), and a new one is suggested for the year of its term.
 */
function settled(drawing, course, stage, into) {
  if (drawing.kind !== 'term') return { level: stage }
  const year = course.fresh && stage ? { level: Math.ceil(stage / TERMS_A_YEAR) } : {}
  if (!course.external) return year
  return { ...year, external: false, brought: false, group: into || course.group || null }
}

export function moved(drawing, id, stage, at = Infinity, into = '') {
  const settles = settled(drawing, drawing.courses.get(id), stage, into)
  return written(standing(drawing, id, stage, at), id, settles)
}

/** A course put somewhere on the free board. */
export const spotted = (drawing, id, spot) => ({
  ...drawing,
  spots: new Map(drawing.spots).set(id, spot),
})

/**
 * Another department's course, brought on to be drawn from: in its own year,
 * and only here until a line ties it to one of these.
 */
export function brought(drawing, node) {
  const courses = new Map(drawing.courses).set(node.id, { ...node, brought: true })
  return standing({ ...drawing, courses }, node.id, stageOfLevel(drawing, node.level))
}

/** Those brought on that have no line yet: nothing keeps them on this map. */
export function looseOf({ courses, lines, pairs }) {
  const tied = new Set([...lines, ...pairs].flatMap((one) => [one.from, one.to]))
  return [...courses.values()].filter((course) => course.brought && !tied.has(course.id))
}

/** A course there was not, at the foot of a year, with what is known of it; its card is written afterwards. */
export function added(drawing, stage, known = {}) {
  const id = another('new')
  const course = {
    id,
    fresh: true,
    code: '',
    name_ar: '',
    name_en: '',
    credit_hours: 3,
    required_hours: 3,
    category: 'theoretical',
    external: false,
    department: null,
    is_active: true,
    ...known,
  }
  const courses = new Map(drawing.courses).set(id, course)
  return { id, drawing: moved({ ...drawing, courses }, id, stage) }
}

export function written(drawing, id, what) {
  const courses = new Map(drawing.courses)
  courses.set(id, { ...courses.get(id), ...what })
  return { ...drawing, courses }
}

/** A course added in the drawing, or brought to it, taken out of it with its lines. */
export function removed(drawing, id) {
  const courses = new Map(drawing.courses)
  courses.delete(id)
  const apart = (one) => one.from !== id && one.to !== id
  return {
    ...drawing,
    courses,
    columns: columnsBut(drawing, id),
    lines: drawing.lines.filter(apart),
    pairs: drawing.pairs.filter(apart),
  }
}

/**
 * The code that would come next in a course's year, the way the department
 * numbers its own: after SE214, SE215; '' when there is none to go by.
 */
export function nextCode(drawing, course, among = [...drawing.courses.values()]) {
  // A plan's courses are of many departments, each numbered by its own suggested years.
  const plan = drawing.kind === 'term'
  const ours = (one) => (plan ? one.department_id === course.department_id : !one.external)
  const yearOf = (one) => (plan ? one.level : one.stage)
  const stage = yearOf(course)
  const codes = among.flatMap((one) => {
    const [, letters, digits] = String(one.code).match(/^(\D+)(\d{2,})$/) ?? []
    return !digits || !ours(one) || one.id === course.id
      ? []
      : [{ letters, digits, stage: yearOf(one) }]
  })
  const often = (letters) => codes.filter((one) => one.letters === letters).length
  const [letters] = codes.map((one) => one.letters).sort((a, b) => often(b) - often(a))
  if (!letters) return ''
  const own = codes.filter((one) => one.letters === letters)
  const inYear = own.filter((one) => one.stage === stage).map((one) => Number(one.digits))
  const { length } = own[0].digits
  // The first of a year is numbered by it: SE301.
  const first = stage ? Number(String(stage).padEnd(length, '0')) + 1 : NaN
  let next = inYear.length ? Math.max(...inYear) + 1 : first
  const taken = new Set(own.map((one) => Number(one.digits)))
  while (taken.has(next)) next += 1
  return Number.isNaN(next) ? '' : `${letters}${String(next).padStart(length, '0')}`
}

/** Nothing has been written of it. */
export const isBlank = (course) =>
  course.fresh && !course.code && !course.name_ar && !course.name_en

/** What a course added in the drawing still lacks: fields, each with why. */
export function lackingOf(drawing, course) {
  const lacking = {}
  for (const field of ['code', 'name_ar', 'name_en']) {
    if (!String(course[field]).trim()) lacking[field] = 'required'
  }
  if (!Number(course.required_hours)) lacking.required_hours = 'hours'
  if (course.credit_hours === '') lacking.credit_hours = 'required'
  // Of two with one code, the one that came later is told.
  const all = [...drawing.courses.values()]
  const before = all.slice(
    0,
    all.findIndex((one) => one.id === course.id),
  )
  if (course.code && before.some((one) => !one.external && one.code === course.code)) {
    lacking.code = 'taken'
  }
  return lacking
}
