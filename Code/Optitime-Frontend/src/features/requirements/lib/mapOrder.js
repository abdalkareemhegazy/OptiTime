/**
 * The order courses stand in on the map: a column a stage of study (a year, or
 * a term of a plan), and in it what keeps the lines apart.
 */

/**
 * The stages there are, each with its courses; those with none last.
 *
 * @param {any[]} courses in the order of their codes
 * @param {number[]} [stages] stages to have a column whether or not a course is in them
 */
export function columnsOf(courses, stages = []) {
  const all = [...new Set([...stages, ...courses.map((course) => course.stage)])]
  return all
    .sort((a, b) => (a ?? Infinity) - (b ?? Infinity))
    .map((stage) => ({
      stage,
      ids: courses.filter((one) => one.stage === stage).map((one) => one.id),
    }))
}

const average = (numbers) => numbers.reduce((sum, one) => sum + one, 0) / numbers.length

/**
 * The columns with their courses in the order that crosses the fewest lines:
 * a few sweeps each way, a course near the ones it is tied to in the columns
 * beside it; then, within a year, what is needed above what needs it.
 */
export function untangled(columns, links) {
  const sorted = columns.map(({ stage, ids }) => ({ stage, ids: [...ids] }))
  const columnOf = new Map(sorted.flatMap(({ ids }, at) => ids.map((id) => [id, at])))
  const row = new Map()
  const number = ({ ids }) => ids.forEach((id, at) => row.set(id, at))
  sorted.forEach(number)

  const sweep = (at, near, side) => {
    const column = sorted[at]
    const pull = new Map(
      column.ids.map((id) => {
        const tied = links
          .filter((link) => link[near.of] === id)
          .map((link) => link[near.other])
          .filter((other) => Math.sign(columnOf.get(other) - at) === side)
          .map((other) => row.get(other))
        return [id, tied.length ? average(tied) : row.get(id)]
      }),
    )
    column.ids.sort((a, b) => pull.get(a) - pull.get(b) || row.get(a) - row.get(b))
    number(column)
  }
  for (let pass = 0; pass < 4; pass += 1) {
    for (let at = 1; at < sorted.length; at += 1) sweep(at, { of: 'to', other: 'from' }, -1)
    for (let at = sorted.length - 2; at >= 0; at -= 1) sweep(at, { of: 'from', other: 'to' }, 1)
  }

  for (const [at, column] of sorted.entries()) {
    const inside = links.filter(
      (link) => columnOf.get(link.from) === at && columnOf.get(link.to) === at,
    )
    // As many passes as there are courses: a loop among them ends too.
    for (let pass = 0; pass < column.ids.length; pass += 1) {
      const wrong = inside.find((link) => row.get(link.from) > row.get(link.to))
      if (!wrong) break
      column.ids.splice(row.get(wrong.to), 1)
      column.ids.splice(column.ids.indexOf(wrong.from) + 1, 0, wrong.to)
      number(column)
    }
  }
  return sorted
}
