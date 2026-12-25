/** Courses shared out by the lines between them: along their chains, or over the years. */

const TERMS = 2
/** Credit hours a term may always have: two courses. */
const LIGHT = 6

const groupsInto = (lines) => {
  const into = new Map()
  for (const line of lines) {
    const key = `${line.soft} ${line.group}`
    if (!into.has(line.to)) into.set(line.to, new Map())
    const groups = into.get(line.to)
    groups.set(key, [...(groups.get(key) ?? []), line])
  }
  return (id) => [...(into.get(id)?.values() ?? [])]
}

/** How many courses stand one after another before each. */
export function stepsOf(courses, lines) {
  const into = groupsInto(lines)
  const steps = new Map()
  const stepOf = (id, seen) => {
    if (steps.has(id)) return steps.get(id)
    if (seen.has(id)) return 0
    const before = into(id)
      .flat()
      .filter((line) => courses.has(line.from))
      .map((line) => stepOf(line.from, new Set([...seen, id])) + 1)
    const step = Math.max(0, ...before)
    steps.set(id, step)
    return step
  }
  for (const id of courses.keys()) stepOf(id, new Set())
  return steps
}

/** How many courses wait one after another for each: what is most waited for is placed first. */
function waitingFor(courses, lines) {
  const turned = lines.map((line) => ({ ...line, from: line.to, to: line.from, group: line.key }))
  return stepsOf(courses, turned)
}

/**
 * A stage for every course that has none: after all it needs (of several that
 * will do, after the first of them), no earlier than what it is studied with,
 * and the credit hours shared out among the terms. Those that have a stage
 * keep it. A chain too long for the stages there are goes on past them.
 *
 * @param {import('./drawing').Drawing} drawing
 * @param {number} stages
 * @param {number} most stages there can be
 * @param {number} [perStage] terms a stage is: two a year, one a term
 * @param {(course: any) => number} [floor] the first term a course may stand in
 * @returns {Map<string, number>} the stages of the courses that had none
 */
export function stagesFor(drawing, stages, most, perStage = TERMS, floor = () => 1) {
  const own = new Map([...drawing.courses].filter(([, course]) => !course.external))
  const into = groupsInto(drawing.lines)
  const waiting = waitingFor(own, drawing.lines)
  const hoursOf = (course) => Number(course.credit_hours) || 0
  const total = [...own.values()].reduce((sum, course) => sum + hoursOf(course), 0)
  const full = Math.max(LIGHT, Math.ceil(total / (stages * perStage)) + 2)

  /** Each course placed: its term, counted from the first of the first year. */
  const terms = new Map()
  const load = new Map()
  for (const [id, course] of drawing.courses) {
    if (course.external) terms.set(id, (course.stage ?? 0) * perStage)
  }
  const put = (id, term) => {
    terms.set(id, term)
    load.set(term, (load.get(term) ?? 0) + hoursOf(own.get(id)))
  }

  /** The first term a course may stand in; nothing while something it needs is not placed. */
  function earliest(id) {
    let term = 1
    for (const group of into(id)) {
      const placed = group.map((line) => terms.get(line.from))
      if (placed.some((one) => one === undefined)) return null
      term = Math.max(term, Math.min(...placed) + (group[0].soft ? 0 : 1))
    }
    return term
  }

  const left = new Set(own.keys())
  const last = most * perStage
  for (let term = 1; term <= last && left.size; term += 1) {
    const order = [...left].sort(
      (a, b) =>
        waiting.get(b) - waiting.get(a) || own.get(a).code.localeCompare(own.get(b).code, 'en'),
    )
    for (const id of order) {
      const { stage } = own.get(id)
      const first = earliest(id)
      // One that has a stage stands in it, in its last term when it must.
      if (stage !== null) {
        const due = (stage - 1) * perStage + 1
        const ready = first !== null && first <= term
        if (term >= due && (ready || term >= due + perStage - 1)) {
          put(id, term)
          left.delete(id)
        }
        continue
      }
      if (first === null || first > term || term < floor(own.get(id))) continue
      const room = (load.get(term) ?? 0) + hoursOf(own.get(id)) <= full
      // Past the stages there are, only what must be.
      if (room || term >= stages * perStage) {
        put(id, term)
        left.delete(id)
      }
    }
  }
  const found = [...own.values()].filter((course) => course.stage === null)
  return new Map(
    found.map(({ id }) => [id, Math.min(most, Math.ceil((terms.get(id) ?? last) / perStage))]),
  )
}
