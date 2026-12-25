/**
 * A course's requirements, as the server keeps them (Phase 4, step 3).
 *
 * Two kinds: prerequisites, passed before the course, and co-requisites,
 * taken with it at the latest. Each kind is a list of groups: every group is
 * needed, and within a group any one course will do. A prerequisite may ask
 * for a minimum letter, which is read on each student's own scale.
 *
 *   [[A ≥ C], [B, D]]   →   A with C or better, and one of B or D
 */
import { compareCodes } from '@/lib/formats'

export const MAX_GROUPS = 10
export const MAX_PER_GROUP = 12
export const KINDS = ['prerequisites', 'corequisites']

/** The groups a row keeps for a kind. */
export const ROW_FIELD = {
  prerequisites: 'prerequisite_groups',
  corequisites: 'corequisite_groups',
}

/** Groups made tidy: ids as text, empty groups gone, a grade only where one may be. */
function cleanGroups(groups, withGrade) {
  return (Array.isArray(groups) ? groups : [])
    .map((group) =>
      (Array.isArray(group) ? group : [])
        .filter((item) => item && item.course_id)
        .map((item) => ({
          course_id: String(item.course_id),
          min_grade: withGrade && item.min_grade ? String(item.min_grade) : null,
        })),
    )
    .filter((group) => group.length > 0)
}

/**
 * A course's requirements from the API. An older answer has only the flat
 * list, every course of which is needed: one group each.
 */
export function requirementsFromApi(apiCourse) {
  return {
    prerequisites: cleanGroups(apiCourse?.requirements?.prerequisites, true),
    corequisites: cleanGroups(apiCourse?.requirements?.corequisites, false),
  }
}

/** The request body's groups for a kind. */
export function groupsToApi(groups, withGrade) {
  return cleanGroups(groups, withGrade).map((group) =>
    group.map((item) =>
      withGrade
        ? { course_id: item.course_id, min_grade: item.min_grade || null }
        : { course_id: item.course_id },
    ),
  )
}

/** Every course a kind names, once. */
export function flatIds(groups) {
  return [...new Set((groups || []).flat().map((item) => item.course_id))]
}

/** A copy of the groups, safe to edit. */
export function copyGroups(groups) {
  return (groups || []).map((group) => group.map((item) => ({ ...item })))
}

/* ---- Loops -------------------------------------------------------------------------------- */

/**
 * Course id → what it requires, as edges `{ to, type }`. `override` puts a
 * course's unsaved requirements in place of its saved ones.
 */
export function requirementEdges(rows, override = null) {
  const graph = new Map()
  for (const row of rows || []) {
    const own = override && override.id === row.id
    const pre = own ? override.prerequisites : row.prerequisite_groups
    const co = own ? override.corequisites : row.corequisite_groups
    graph.set(row.id, [
      ...flatIds(pre).map((to) => ({ to, type: 'prerequisite' })),
      ...flatIds(co).map((to) => ({ to, type: 'corequisite' })),
    ])
  }
  return graph
}

/**
 * The knots: courses that can each reach the others through requirements.
 * A knot held together by at least one prerequisite can never be entered —
 * each of its courses waits for another to be passed first. Two courses that
 * are each other's co-requisites are simply taken together, which is fine.
 *
 * @param {Map<string, {to: string, type: string}[]>} graph
 * @returns {string[][]} the knots holding a prerequisite
 */
function requirementLoops(graph) {
  // Tarjan's strongly connected components, without recursion.
  let counter = 0
  const index = new Map()
  const low = new Map()
  const onStack = new Set()
  const stack = []
  const knots = []

  for (const start of graph.keys()) {
    if (index.has(start)) continue
    const work = [[start, 0]]
    index.set(start, counter)
    low.set(start, counter)
    counter += 1
    stack.push(start)
    onStack.add(start)

    while (work.length) {
      const frame = work[work.length - 1]
      const [node, position] = frame
      const edges = graph.get(node) || []
      if (position < edges.length) {
        frame[1] += 1
        const next = edges[position].to
        if (!index.has(next)) {
          index.set(next, counter)
          low.set(next, counter)
          counter += 1
          stack.push(next)
          onStack.add(next)
          work.push([next, 0])
        } else if (onStack.has(next)) {
          low.set(node, Math.min(low.get(node), index.get(next)))
        }
        continue
      }
      work.pop()
      if (work.length) {
        const parent = work[work.length - 1][0]
        low.set(parent, Math.min(low.get(parent), low.get(node)))
      }
      if (low.get(node) === index.get(node)) {
        const members = []
        let member
        do {
          member = stack.pop()
          onStack.delete(member)
          members.push(member)
        } while (member !== node)
        const inside = new Set(members)
        const heldByPrerequisite = members.some((id) =>
          (graph.get(id) || []).some((edge) => edge.type === 'prerequisite' && inside.has(edge.to)),
        )
        if (heldByPrerequisite) knots.push(members.sort())
      }
    }
  }
  return knots
}

/** Every course caught in a knot that no student can ever enter. */
export function coursesOnLoops(rows) {
  return new Set(requirementLoops(requirementEdges(rows)).flat())
}

/**
 * Whether requiring `candidateId` of `courseId`, as `type`, would tie a knot
 * no student can enter. As a prerequisite: when the candidate already leads
 * back to the course at all. As a co-requisite: only when the way back passes
 * through a prerequisite somewhere.
 */
export function closesLoop(graph, courseId, candidateId, type) {
  // A course not saved yet is required by nothing, so nothing leads back to it.
  if (!courseId) return false
  if (candidateId === courseId) return true
  const needsPrerequisite = type !== 'prerequisite'
  const seen = new Set()
  const queue = [[candidateId, false]]
  while (queue.length) {
    const [node, sawPrerequisite] = queue.shift()
    if (node === courseId) {
      if (sawPrerequisite || !needsPrerequisite) return true
      continue
    }
    const key = `${node}|${sawPrerequisite ? 1 : 0}`
    if (seen.has(key)) continue
    seen.add(key)
    for (const edge of graph.get(node) || []) {
      queue.push([edge.to, sawPrerequisite || edge.type === 'prerequisite'])
    }
  }
  return false
}

/* ---- Reading them ------------------------------------------------------------------------- */

/**
 * The groups with what each course is, for display.
 *
 * @param {Map<string, {id: string, code: string, name: string, archived?: boolean}>} courseIndex
 */
export function describeGroups(groups, courseIndex) {
  return (groups || []).map((group) =>
    group.map((item) => {
      const course = courseIndex.get(item.course_id)
      return {
        id: item.course_id,
        code: course?.code || '',
        name: course?.name || '',
        archived: Boolean(course?.archived),
        missing: !course,
        minGrade: item.min_grade || null,
      }
    }),
  )
}

/** The courses that require this one, and how. */
export function requiredByOf(rows, courseId, courseIndex) {
  if (!courseId) return []
  const found = []
  for (const row of rows || []) {
    if (row.id === courseId) continue
    const type = flatIds(row.prerequisite_groups).includes(courseId)
      ? 'prerequisite'
      : flatIds(row.corequisite_groups).includes(courseId)
        ? 'corequisite'
        : null
    if (!type) continue
    const course = courseIndex.get(row.id)
    found.push({ id: row.id, code: course?.code || row.code || '', name: course?.name || '', type })
  }
  return found.sort((a, b) => compareCodes(a.code, b.code))
}

/**
 * The requirements as one sentence's pieces: groups joined by "and", the
 * courses of a group by "or", in brackets when there is more than one group.
 *
 * @param {(key: string, params?: object) => string} word  a translator for the joining words
 */
export function sentenceOf(described, word) {
  const many = described.length > 1
  return described
    .map((group) => {
      const items = group.map((item) =>
        item.minGrade ? word('atLeast', { code: item.code, grade: item.minGrade }) : item.code,
      )
      const joined = items.join(` ${word('or')} `)
      return many && items.length > 1 ? `(${joined})` : joined
    })
    .join(` ${word('and')} `)
}
