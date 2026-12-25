/**
 * How the lines of the map run: from a course to the ones that need it, and
 * between those that count for each other. Measured from the reading start;
 * the page mirrors it for Arabic.
 */

const round = (value) => Math.round(value * 10) / 10
const at = ({ x, y }) => `${round(x)},${round(y)}`
const curve = (a, b, c, d) => `M${at(a)} C${at(b)} ${at(c)} ${at(d)}`
/** On to a point, out flat and in flat. */
function flat(from, to) {
  const half = (to.x - from.x) / 2
  return `C${at({ x: from.x + half, y: from.y })} ${at({ x: to.x - half, y: to.y })} ${at(to)}`
}

/** Pixels: how long the point of a line's arrow is, and half of how wide. */
const TIP = { long: 7, half: 4 }
const TIPS = {
  onward: ({ x, y }) => `M${at({ x, y })} l${-TIP.long},${-TIP.half} v${TIP.half * 2} z`,
  back: ({ x, y }) => `M${at({ x, y })} l${TIP.long},${-TIP.half} v${TIP.half * 2} z`,
  down: ({ x, y }) => `M${at({ x, y })} l${-TIP.half},${-TIP.long} h${TIP.half * 2} z`,
  up: ({ x, y }) => `M${at({ x, y })} l${-TIP.half},${TIP.long} h${TIP.half * 2} z`,
}

const middle = (box) => box.y + box.height / 2

/** From a point to another, as a line between two years is. */
export const reach = (start, end) => `M${at(start)} ${flat(start, end)}`

/** From the side of a course facing another to that one's facing side, past what is on its way. */
function between(from, to, how = {}) {
  const { port = 0, arrow = true, back = to.column < from.column, past = [] } = how
  const end = { x: back ? to.x + to.width : to.x, y: middle(to) + port }
  const short = arrow ? TIP.long : 0
  let here = { x: back ? from.x : from.x + from.width, y: middle(from) }
  let d = `M${at(here)}`
  for (const { near, far, y } of past) {
    d += ` ${flat(here, { x: near, y })} H${round(far)}`
    here = { x: far, y }
  }
  return {
    d: `${d} ${flat(here, { x: end.x + (back ? short : -short), y: end.y })}`,
    tip: arrow ? TIPS[back ? 'back' : 'onward'](end) : '',
    end,
  }
}

/** One over the other: from the foot of the one to the top of the other, or the other way. */
function over(from, to, { arrow = true } = {}) {
  const down = to.y > from.y
  const start = { x: from.x + from.width / 2, y: down ? from.y + from.height : from.y }
  const end = { x: to.x + to.width / 2, y: down ? to.y : to.y + to.height }
  const stop = { x: end.x, y: end.y + (arrow ? TIP.long : 0) * (down ? -1 : 1) }
  const half = (stop.y - start.y) / 2
  return {
    d: curve(start, { x: start.x, y: start.y + half }, { x: stop.x, y: stop.y - half }, stop),
    tip: arrow ? TIPS[down ? 'down' : 'up'](end) : '',
    end,
  }
}

/** Between two courses wherever they stand: by the sides that face each other. */
export function anywhere(from, to, how = {}) {
  if (to.x >= from.x + from.width) return between(from, to, { ...how, back: false })
  if (from.x >= to.x + to.width) return between(from, to, { ...how, back: true })
  return over(from, to, how)
}

/** Within a year, out to the side of it: `side` is 1 after it and -1 before it. */
function beside(from, to, side, { port = 0, arrow = true } = {}) {
  const x = side > 0 ? from.x + from.width : from.x
  const bow = x + side * (14 + Math.min(22, Math.abs(to.y - from.y) / 12))
  const end = { x, y: middle(to) + port }
  const start = { x, y: middle(from) }
  const stop = { x: x + side * (arrow ? TIP.long : 0), y: end.y }
  return {
    d: curve(start, { x: bow, y: start.y }, { x: bow, y: end.y }, stop),
    tip: arrow ? TIPS[side > 0 ? 'back' : 'onward'](end) : '',
    end,
  }
}

/**
 * Two courses that count for each other, or with an arrow only one way:
 * between their years, or on the side of the year they share that
 * requirements leave free.
 */
export const tied = (from, to, how) =>
  from.column === to.column ? beside(from, to, -1, how) : between(from, to, how)

/** Pixels beside the courses of a year that a line is past them by. */
const CLEAR = 6

/**
 * How a line gets by the years between its two courses: in each, through the
 * space nearest its way that two courses leave between them, or under them
 * all. Lines from one course go together, and beside those from another.
 *
 * @param {Array<{ x: number, width: number, top: number, count: number }>} columns
 * @param {{ step: number, gap: number, head: number }} rows
 */
export function passer(columns, { step, gap, head }) {
  const apart = Math.min(4, gap / 3)
  const tracks = new Map()

  function heightIn(column, y, id) {
    const { top, count } = columns[column]
    if (y < top - gap / 2 || y > top + count * step - gap / 2) return y
    const least = top > head ? 0 : 1
    const row = Math.min(count, Math.max(least, Math.round((y - top + gap / 2) / step)))
    const key = `${column} ${row}`
    const ids = tracks.get(key) ?? []
    if (!ids.includes(id)) tracks.set(key, [...ids, id])
    const beside = [0, 1, -1][tracks.get(key).indexOf(id) % 3]
    return top + row * step - gap / 2 + beside * apart
  }

  return (id, from, to, port = 0) => {
    const span = Math.abs(to.column - from.column)
    const way = Math.sign(to.column - from.column)
    const rise = middle(to) + port - middle(from)
    return Array.from({ length: Math.max(0, span - 1) }, (_, at) => {
      const column = from.column + way * (at + 1)
      const { x, width } = columns[column]
      const sides = [x - CLEAR, x + width + CLEAR]
      const [near, far] = way > 0 ? sides : sides.reverse()
      return { near, far, y: heightIn(column, middle(from) + (rise * (at + 1)) / span, id) }
    })
  }
}

/**
 * A line from what is needed to what needs it: out of the side the later
 * years are on, into the side facing the earlier ones. To the next course
 * down the same year it drops straight; further down, it bows out to the side.
 * A year that comes later cannot be needed: the line runs back, and shows it.
 *
 * @param {any} from
 * @param {any} to
 * @param {{ port: number, past: any[] }} how how far from the middle of `to` it
 *   comes in, and how it gets by the years between
 * @returns {{ d: string, tip: string, end: { x: number, y: number } }} the line,
 *   the point of its arrow, and where that is
 */
export function lineOf(from, to, how) {
  if (to.column === from.column && to.row === from.row + 1) {
    const x = from.x + from.width / 2
    const [top, foot] = [
      { x, y: from.y + from.height },
      { x, y: to.y - TIP.long },
    ]
    const end = { x, y: to.y }
    return { d: curve(top, top, foot, foot), tip: TIPS.down(end), end }
  }
  return to.column === from.column ? beside(from, to, 1, how) : between(from, to, how)
}

/** Requirements of one course come in beside one another; the courses of one, any of which will do, at one point. */
export function portsOf(links, boxes) {
  const groups = new Map()
  for (const link of links) {
    const key = `${link.soft} ${link.group}`
    if (!groups.has(link.to)) groups.set(link.to, new Map())
    const into = groups.get(link.to)
    into.set(key, [...(into.get(key) ?? []), boxes.get(link.from).y])
  }
  const ports = new Map()
  for (const [id, into] of groups) {
    const apart = Math.min(12, (boxes.get(id).height - 20) / into.size)
    const high = (ys) => ys.reduce((sum, y) => sum + y, 0) / ys.length
    const order = [...into].sort(([, a], [, b]) => high(a) - high(b)).map(([key]) => key)
    order.forEach((key, index) =>
      ports.set(`${id} ${key}`, (index - (order.length - 1) / 2) * apart),
    )
  }
  return (link) => ports.get(`${link.to} ${link.soft} ${link.group}`) ?? 0
}
