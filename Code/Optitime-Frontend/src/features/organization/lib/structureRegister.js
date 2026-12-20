/** The structure's register: which rows are shown, under the faculty or the office at the top of their branch. */
import { answering, tally } from '@/lib/narrowing'

/** The two sides of the page, the academic first. */
export const SIDES = ['academic', 'units']

/**
 * How it opens and what it can be narrowed by, for the page's address: the
 * side, the words, the branch (a faculty, or an office at the top), the state
 * and the reason; `open` is the row whose details are, as `kind:id`, and
 * `view` how the side is shown: a list, or drawn ('chart').
 */
export const START = {
  side: 'academic',
  q: '',
  branch: '',
  state: '',
  reason: '',
  open: '',
  view: '',
}

const TESTS = {
  side: (view, side) => view.side === side,
  branch: (view, id) => view.branch === id,
  state: (view, state) => view.state === state,
  reason: (view, key) => view.lacks.includes(key),
}

export const chosen = (views, shown, apart) => answering(views, shown, TESTS, apart)

/** A row's key in the address: a faculty and an office may share no id, but say which it is. */
export const keyOf = (view) => `${view.kind}:${view.id}`

/**
 * The rows under the head of their branch, in its order: a faculty and its
 * departments, an office at the top and every office under it.
 *
 * @returns {Array<{ key: string, rows: any[] }>}
 */
export function grouped(visible) {
  const groups = new Map()
  for (const view of visible) {
    if (!groups.has(view.branch)) groups.set(view.branch, { key: view.branch, rows: [] })
    groups.get(view.branch).rows.push(view)
  }
  return [...groups.values()]
}

/** What is directly under a faculty or an office: its departments, or the offices under it. */
export const childrenOf = (views, view) => views.filter((one) => one.above?.id === view.id)

/** The branches of a side as choices, each with how many rows choosing it would show. */
export function branchesOf(views, shown) {
  const side = views.filter((view) => view.side === shown.side)
  const count = tally(chosen(views, shown, ['branch']), (view) => view.branch)
  return side
    .filter((view) => view.depth === 0)
    .map((view) => ({ value: view.branch, label: view.name, count: count(view.branch) }))
}
