/**
 * The structure drawn: a side as the tree it is, under the institution. The
 * first level, from the top, with more than one stands side by side; every
 * level under that is listed under its head.
 */

/**
 * The side's rows as a tree, in the register's order: each with what is
 * directly under it. A row comes after the one it is under, so its head is
 * always there before it.
 *
 * @param {any[]} views the rows of one side
 * @returns {Array<{ view: any, children: any[] }>}
 */
export function treeOf(views) {
  const nodes = new Map()
  const roots = []
  for (const view of views) {
    const node = { view, children: [] }
    nodes.set(view.id, node)
    const head = view.depth ? nodes.get(view.above?.id) : null
    ;(head ? head.children : roots).push(node)
  }
  return roots
}

/** How many stand side by side: the first level, from the top, with more than one. */
export function columnsOf(roots) {
  let level = roots
  while (level.length === 1 && level[0].children.length) level = level[0].children
  return level.length
}
