/**
 * The requirements between the courses of a department, or of a programme's
 * study plan in force: each course with what it needs before it, what is
 * studied with it, what it opens, and all that hangs on it either way.
 */
import { compareCodes } from '@/lib/formats'
import { folded, localName } from '@/lib/names'

/** The figures over the map: every course, and how it stands among the others. */
export const KINDS = ['needing', 'free', 'opening']

/** What no student could meet, or only out of order. */
export const LACKS = ['loop', 'later', 'archived', 'outside']

const byCode = (a, b) => compareCodes(a.code, b.code)

/** The links into or out of each course. */
function indexed(links, end) {
  const index = new Map()
  for (const link of links) index.set(link[end], [...(index.get(link[end]) ?? []), link])
  return (id) => index.get(id) ?? []
}

/** Every course reached from one, going one way along the links. */
function reached(id, step, end) {
  const found = new Set()
  const open = [id]
  while (open.length) {
    for (const link of step(open.pop())) {
      const next = link[end]
      if (next === id || found.has(next)) continue
      found.add(next)
      open.push(next)
    }
  }
  return found
}

/** The groups a course's requirements stand in: all of them, and of each any one. */
function groupsOf(links, byId) {
  const groups = new Map()
  for (const link of links) {
    const item = { course: byId.get(link.from), grade: link.grade }
    groups.set(link.group, [...(groups.get(link.group) ?? []), item])
  }
  return [...groups.entries()]
    .sort(([a], [b]) => a - b)
    .map(([, items]) => items.sort((a, b) => byCode(a.course, b.course)))
}

/** Whether a group among these cannot be met: every one of its courses is in the way. */
const stuck = (groups, inTheWay) =>
  groups.some((group) => group.every((item) => inTheWay(item.course)))

/**
 * Whether a course comes too late for the one that needs it: by the terms of
 * the plan, where one studied with it may share its term; else by their years.
 */
function tooLate(needed, course, shared) {
  if (needed.semester && course.semester) return needed.semester >= course.semester + shared
  return needed.year !== null && course.year !== null && needed.year > course.year
}

/** The longest run of courses, each needing the one before it. */
function longestRun(courses, into) {
  const best = new Map()
  const runTo = (id, path) => {
    if (best.has(id)) return best.get(id)
    let run = []
    for (const link of into(id)) {
      if (link.soft || path.has(link.from)) continue
      const before = runTo(link.from, new Set([...path, id]))
      if (before.length > run.length) run = before
    }
    run = [...run, id]
    best.set(id, run)
    return run
  }
  return courses.reduce((longest, course) => {
    const run = course.other ? [] : runTo(course.id, new Set())
    return run.length > longest.length ? run : longest
  }, [])
}

/**
 * @param {Record<string, any>} answer what the server sends
 * @param {string} locale
 */
export function mapOf(answer, locale) {
  const inLoop = new Set(answer.loops.flat())
  const courses = answer.nodes
    .map((node) => ({
      id: node.id,
      code: node.code,
      name: localName(node, locale),
      year: node.level,
      /** Where it stands on the map: its year, or on a plan's own page its term. */
      stage: node.level,
      /** The term of its study plan, when one is followed. */
      semester: node.semester,
      hours: node.credit_hours,
      category: node.category,
      archived: !node.is_active,
      /** Of another department; or, following a plan, outside it. */
      other: node.external,
      department: node.department ? localName(node.department, locale) : '',
      words: folded(`${node.code} ${node.name_ar} ${node.name_en}`),
      loop: inLoop.has(node.id),
    }))
    .sort(byCode)
  const byId = new Map(courses.map((course) => [course.id, course]))
  const links = answer.edges
    .filter((edge) => byId.has(edge.from) && byId.has(edge.to))
    .map((edge) => ({
      key: `${edge.from}>${edge.to}>${edge.type}`,
      from: edge.from,
      to: edge.to,
      /** Studied with it, or before it. */
      soft: edge.type === 'corequisite',
      group: edge.group_no,
      grade: edge.min_grade ?? '',
    }))
  const into = indexed(links, 'to')
  const outOf = indexed(links, 'from')
  const equals = (id) =>
    (answer.equivalents[id] ?? []).map((item) => ({
      id: item.course_id,
      code: item.code,
      name: localName(item, locale),
      archived: !item.is_active,
      direction: item.direction,
    }))
  // Outside the plan, yet a course of the plan counts for it.
  const stoodFor = new Set(
    courses
      .filter((course) => !course.other)
      .flatMap((course) => equals(course.id))
      .filter((item) => item.direction !== 'counts_for_this')
      .map((item) => item.id),
  )

  for (const course of courses) {
    const needed = into(course.id)
    course.needs = groupsOf(
      needed.filter((link) => !link.soft),
      byId,
    )
    course.withs = groupsOf(
      needed.filter((link) => link.soft),
      byId,
    )
    course.opens = outOf(course.id)
      .map((link) => ({ course: byId.get(link.to), soft: link.soft }))
      .sort((a, b) => byCode(a.course, b.course))
    course.equals = equals(course.id)
    course.before = reached(course.id, into, 'from')
    course.after = reached(course.id, outOf, 'to')
  }

  const tests = {
    loop: (course) => course.loop,
    later: (course) =>
      stuck(course.needs, (other) => tooLate(other, course, 0)) ||
      stuck(course.withs, (other) => tooLate(other, course, 1)),
    archived: (course) =>
      !course.archived && stuck([...course.needs, ...course.withs], (other) => other.archived),
    outside: (course) =>
      Boolean(answer.plan) &&
      stuck([...course.needs, ...course.withs], (other) => other.other && !stoodFor.has(other.id)),
  }
  for (const course of courses) {
    course.lacks = course.other ? [] : LACKS.filter((lack) => tests[lack](course))
  }

  const own = courses.filter((course) => !course.other)
  return {
    courses,
    own,
    byId,
    links,
    longest: longestRun(courses, into).map((id) => byId.get(id)),
    /** The course the most others hang on. */
    key: own.reduce(
      (most, course) => (course.after.size > (most?.after.size ?? 0) ? course : most),
      null,
    ),
  }
}

/** One test a narrowing, true where the course stays. */
export const TESTS = {
  kind: (course, kind) =>
    ({
      needing: course.needs.length + course.withs.length > 0,
      free: course.needs.length + course.withs.length === 0,
      opening: course.opens.length > 0,
    })[kind],
  lack: (course, lack) => course.lacks.includes(lack),
}

/** The courses of one's path: all it hangs on, itself, and all that hangs on it. */
export const pathOf = (course) => new Set([...course.before, course.id, ...course.after])

/**
 * What a course of a path is to the one it is the path of: needed by it at
 * once (with the grade asked, or as one of several that will do), studied with
 * it, before that; or opened by it at once, or after that.
 *
 * @returns {{ key: string, grade?: string, or?: any[] }}
 */
export function relationOf(course, chosen) {
  if (course.id === chosen.id) return { key: 'itself' }
  for (const [key, groups] of [
    ['needed', chosen.needs],
    ['with', chosen.withs],
  ]) {
    const group = groups.find((items) => items.some((item) => item.course.id === course.id))
    if (!group) continue
    const { grade } = group.find((item) => item.course.id === course.id)
    const others = group.map((item) => item.course).filter((one) => one.id !== course.id)
    return { key, grade, or: others }
  }
  const opened = chosen.opens.find((item) => item.course.id === course.id)
  if (opened) return { key: opened.soft ? 'openedWith' : 'opened' }
  return { key: chosen.before.has(course.id) ? 'before' : 'after' }
}

/** The side of a path a course is on, for its colour. */
export const sideOf = (course, chosen) => {
  if (course.id === chosen.id) return 'itself'
  return chosen.before.has(course.id) ? 'before' : 'after'
}
