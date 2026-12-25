/**
 * Where each course stands on the map: a column a year, one year after
 * another in reading order, and a line from each course to the ones that need
 * it. Measured from the reading start; the page mirrors it for Arabic.
 */
import { anywhere, lineOf, passer, portsOf, tied } from '@/features/requirements/lib/mapLines'
import { columnsOf, untangled } from '@/features/requirements/lib/mapOrder'
import { stepsOf } from '@/features/requirements/lib/spread'

/**
 * Pixels. The whole map keeps its boxes low, a name of two lines with its
 * code beside it; a path has the code under the name, and while it is short,
 * room to say what each course is to the one chosen. Drawn on, the years
 * stand apart, for the lines to be taken hold of, and those with no year
 * further, for another year to be asked for before them.
 */
const SIZES = {
  low: { height: 50, rowGap: 12, colGap: 44, least: 132 },
  close: { height: 66, rowGap: 14, colGap: 34, least: 112 },
  roomy: { height: 80, rowGap: 24, colGap: 40, least: 112 },
  board: { height: 64, rowGap: 14, colGap: 72, least: 140, head: 60, aside: 36 },
}
const WIDEST = 236
/** A course on the free board, and the steps it is carried by. */
const FREE = { width: 190, height: 64, gap: 24, snap: 8 }
/** Courses of a path in one year, for its boxes to have room. */
const MOST_ROOMY = 6
const HEAD = 40
/** Around them, with room for the lines that stay within a year; the board has some on both sides of it. */
const PADS = { board: { start: 44, end: 84 } }
const PAD = { start: 4, end: 30 }

/**
 * Columns of courses in their order, placed across a width.
 *
 * @param {Array<{ stage: number|null, ids: string[] }>} columns
 * @param {any[]} links those between them
 * @param {number} across the pixels there are; with too few, the map is wider
 * @param {keyof typeof SIZES} look
 */
export function placed(columns, links, across, look) {
  const size = SIZES[look]
  const head = size.head ?? HEAD
  const pad = PADS[look] ?? PAD
  const aside = columns.some(({ stage }) => stage === null) ? (size.aside ?? 0) : 0
  const gaps = Math.max(0, columns.length - 1) * size.colGap + aside
  const width = Math.min(
    WIDEST,
    Math.max(size.least, (across - pad.start - pad.end - gaps) / Math.max(1, columns.length)),
  )
  const used = columns.length * width + gaps
  const start = Math.max(pad.start, (across - pad.end - used) / 2)
  const xOf = (column) =>
    start + column * (width + size.colGap) + (columns[column].stage === null ? aside : 0)

  const step = size.height + size.rowGap
  const tall = (count) => Math.max(0, count * step - size.rowGap)
  const tallest = Math.max(0, ...columns.map(({ ids }) => tall(ids.length)))
  // A short path stands like a tree: each year's courses about the same middle.
  const dropOf = (ids) => (look === 'roomy' ? (tallest - tall(ids.length)) / 2 : 0)
  const boxes = new Map(
    columns.flatMap(({ ids }, column) =>
      ids.map((id, row) => {
        const [x, y] = [xOf(column), head + dropOf(ids) + row * step]
        return [id, { column, row, x, y, width, height: size.height }]
      }),
    ),
  )
  const portOf = portsOf(links, boxes)
  const past = passer(
    columns.map(({ ids }, column) => ({
      x: xOf(column),
      width,
      top: head + dropOf(ids),
      count: ids.length,
    })),
    { step, gap: size.rowGap, head },
  )
  const run = ({ from, to }, { pair = false, arrow = true, port = 0 } = {}) => {
    const ends = [boxes.get(from), boxes.get(to)]
    const how = { arrow, port, past: past(from, ...ends, port) }
    return pair ? tied(...ends, how) : lineOf(...ends, how)
  }
  return {
    look,
    head,
    step,
    boxes,
    /** How a line runs from one of them to another; as a `pair`, between two that count for each other. */
    run,
    columns: columns.map(({ stage, ids }, column) => ({
      stage,
      count: ids.length,
      x: xOf(column),
      width,
    })),
    lines: links.map((link) => {
      const { column } = boxes.get(link.to)
      const back = column < boxes.get(link.from).column
      return { ...link, ...run(link, { port: portOf(link) }), back, column }
    }),
    width: Math.max(across, pad.start + used + pad.end),
    height: head + tallest + PAD.start,
  }
}

/* ---- Without years ------------------------------------------------------------------------------ */

/** A place on the free board: no nearer its edge than it can be taken hold of, and a step at a time. */
export const snapped = ({ x, y }) => {
  const step = (value) => Math.max(FREE.gap, Math.round(value / FREE.snap) * FREE.snap)
  return { x: step(x), y: step(y) }
}

/** The place under another, for the next of several put one after another. */
export const below = ({ x, y }) => ({ x, y: y + FREE.height + FREE.gap })

/**
 * Where courses nobody has put anywhere stand: along their chains, what needs
 * nothing first; and those with no line at all in rows under the others.
 */
function found(courses, links, across) {
  const tiedTo = new Set(links.flatMap((link) => [link.from, link.to]))
  const linked = new Map([...courses].filter(([id]) => tiedTo.has(id)))
  const steps = stepsOf(linked, links)
  const inSteps = [...linked.values()].map((course) => ({
    id: course.id,
    stage: steps.get(course.id),
  }))
  const chains = placed(untangled(columnsOf(inSteps), links), links, across, 'board')
  const spots = new Map([...chains.boxes].map(([id, { x, y }]) => [id, snapped({ x, y: y - 36 })]))

  const foot = linked.size ? chains.height + FREE.gap : FREE.gap
  const room = Math.max(1, Math.floor((across - FREE.gap) / (FREE.width + FREE.gap)))
  const alone = [...courses.keys()].filter((id) => !tiedTo.has(id))
  alone.forEach((id, index) => {
    const [row, column] = [Math.floor(index / room), index % room]
    spots.set(id, {
      x: FREE.gap + column * (FREE.width + FREE.gap),
      y: foot + row * (FREE.height + FREE.gap),
    })
  })
  return spots
}

/**
 * Courses where the hand put them, each of the others where its lines would
 * have it.
 *
 * @param {import('./drawing').Drawing} drawing
 * @param {number} across
 */
export function scattered({ courses, spots, lines }, across) {
  const lacking = [...courses.keys()].some((id) => !spots.has(id))
  const others = lacking ? found(courses, lines, across) : new Map()
  const boxes = new Map(
    [...courses.keys()].map((id) => {
      const { width, height } = FREE
      return [id, { ...(spots.get(id) ?? others.get(id)), width, height }]
    }),
  )
  const all = [...boxes.values()]
  const portOf = portsOf(lines, boxes)
  const run = ({ from, to }, how) => anywhere(boxes.get(from), boxes.get(to), how)
  return {
    look: 'free',
    boxes,
    run,
    columns: [],
    lines: lines.map((line) => ({ ...line, ...run(line, { port: portOf(line) }) })),
    width: Math.max(across, ...all.map((box) => box.x + box.width + FREE.gap * 2)),
    height: Math.max(0, ...all.map((box) => box.y + box.height + FREE.gap * 4)),
  }
}

/**
 * The map laid out across a width.
 *
 * @param {any[]} courses the ones shown, in the order of their codes
 * @param {any[]} links those between them
 * @param {number} across
 * @param {{ path?: boolean, stages?: number[] }} [how] whether these are one
 *   course's path; the stages to have a column even with no course in them
 */
export function layOut(courses, links, across, { path = false, stages = [] } = {}) {
  const columns = untangled(columnsOf(courses, stages), links)
  const short = columns.every(({ ids }) => ids.length <= MOST_ROOMY)
  return placed(columns, links, across, path ? (short ? 'roomy' : 'close') : 'low')
}
