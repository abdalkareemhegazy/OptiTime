/**
 * What a printed document says, as strips one under another: its title and
 * facts, tables whose titles are said again at the head of each page they go
 * on to, figures, paragraphs, and the lines to sign. A strip is never cut by
 * the end of a page, and the title of a table never stands alone at one.
 */
import { ink } from '@/lib/paper'
import { PAGE, PIECES, paintFigures, paintSignatures } from '@/lib/paperPage'
import { savePdf } from '@/lib/paperPdf'

/** The heights of what a document is made of. */
const TITLE = 40
const FACT = 18
const HEADING = { line: 24, under: 16 }
const HEAD = 26
const ROW = { least: 22, line: 12 }
const PARAGRAPH = 17

const SIZE = 10
/** About the words of a cell, and how many lines they may take. */
const ASIDE = 6
const MOST_LINES = 2

/**
 * @typedef {{
 *   height: number,
 *   paint: (pen: any, top: number) => void,
 *   holds?: number, what must stand on the same page under it
 *   again?: Strip, what is painted before it when it begins a page
 *   fresh?: boolean, it begins a page
 *   bare?: boolean, only room between two parts: none is left at the head of a page
 * }} Strip
 * @typedef {{
 *   key: string, label: string,
 *   width?: number, grow?: number, its dots, or its share of what the others leave
 *   centre?: boolean, ltr?: boolean,
 *   tick?: boolean, an empty square to be ticked by hand
 *   blank?: boolean, left empty, to be written in by hand
 * }} Column
 */

const GAP = { height: 16, bare: true, paint: () => {} }

/* ---- The title, and the facts under it, two abreast ----------------------------------------- */

function titleStrips(pen, { title, code = '', facts = [], fresh = false }) {
  const { inner } = pen
  const half = inner / 2
  const aside = code ? pen.measure(code, 11, 800) + 24 : 0
  const rows = Array.from({ length: Math.ceil(facts.length / 2) }, (_, at) =>
    facts.slice(at * 2, at * 2 + 2),
  )
  return [
    {
      height: TITLE,
      holds: FACT * rows.length,
      fresh,
      paint(on, top) {
        on.text(on.fit(title, inner - aside - 24, 19, 800), on.from(0), top + 18, {
          size: 19,
          weight: 800,
          color: 'band',
        })
        if (!code) return
        on.pill(code, on.from(inner - aside / 2), top + 18, {
          size: 11,
          height: 24,
          wash: 'brandWash',
          color: 'head',
        })
      },
    },
    ...rows.map((row) => ({
      height: FACT,
      paint(on, top) {
        row.forEach(([label, value], at) => {
          const from = at * half
          const said = `${label}:`
          const width = on.measure(said, SIZE, 600) + 6
          on.text(said, on.from(from), top + FACT / 2, { size: SIZE, color: 'faint' })
          on.text(
            on.fit(value, half - width - 12, SIZE, 700),
            on.from(from + width),
            top + FACT / 2,
            {
              size: SIZE,
              weight: 700,
            },
          )
        })
      },
    })),
    GAP,
  ]
}

function paragraphStrips(pen, { text }) {
  const lines = pen.lines(text, pen.inner, 10.5)
  return [
    ...lines.map((line) => ({
      height: PARAGRAPH,
      paint: (on, top) => on.text(line, on.from(0), top + PARAGRAPH / 2, { size: 10.5 }),
    })),
    GAP,
  ]
}

/* ---- A table -------------------------------------------------------------------------------- */

/** The columns with the dots each takes: those that grow share what the others leave. */
function measured(columns, inner) {
  const left = inner - columns.reduce((sum, { width = 0 }) => sum + width, 0)
  const shares = columns.reduce((sum, { grow = 0 }) => sum + grow, 0)
  let offset = 0
  return columns.map((column) => {
    const width = column.width ?? (left * column.grow) / shares
    const placed = { ...column, width, offset }
    offset += width
    return placed
  })
}

/** Where a cell's words stand, from the reading side or in its middle. */
const placeOf = (pen, { centre, offset, width }) =>
  centre
    ? { x: pen.from(offset + width / 2), align: 'center' }
    : { x: pen.from(offset + ASIDE), align: pen.startAlign }

function cellLines(pen, { key, width, ltr, tick, blank }, row) {
  if (tick || blank) return []
  const room = width - ASIDE * 2
  if (ltr) return [pen.fit(row[key], room, SIZE)]
  const lines = pen.lines(row[key], room, SIZE)
  return lines.length > MOST_LINES
    ? [
        ...lines.slice(0, MOST_LINES - 1),
        pen.fit(lines.slice(MOST_LINES - 1).join(' '), room, SIZE),
      ]
    : lines
}

function square(pen, { offset, width }, middle) {
  const side = 11
  pen.ctx.strokeStyle = ink('faint')
  pen.ctx.strokeRect(pen.from(offset + width / 2) - side / 2, middle - side / 2, side, side)
}

function rowStrip(pen, columns, row, index) {
  const cells = columns.map((column) => cellLines(pen, column, row))
  const most = Math.max(1, ...cells.map((lines) => lines.length))
  const height = ROW.least + (most - 1) * ROW.line
  return {
    height,
    paint(on, top) {
      if (index % 2) {
        on.ctx.fillStyle = ink('zebra')
        on.ctx.fillRect(PAGE.pad, top, on.inner, height)
      }
      on.ctx.fillStyle = ink('lineSoft')
      on.ctx.fillRect(PAGE.pad, top + height - 1, on.inner, 1)
      columns.forEach((column, at) => {
        if (column.tick) square(on, column, top + height / 2)
        const { x, align } = placeOf(on, column)
        const first = top + height / 2 - ((cells[at].length - 1) * ROW.line) / 2
        cells[at].forEach((line, down) =>
          on.text(line, x, first + down * ROW.line, {
            size: SIZE,
            align,
            ...(column.ltr && { dir: 'ltr' }),
          }),
        )
      })
    },
  }
}

const headStrip = (columns) => ({
  height: HEAD,
  holds: ROW.least + ROW.line,
  paint(on, top) {
    on.ctx.fillStyle = ink('head')
    on.ctx.beginPath()
    on.ctx.roundRect(PAGE.pad, top, on.inner, HEAD, [8, 8, 0, 0])
    on.ctx.fill()
    for (const column of columns) {
      const { x, align } = placeOf(on, column)
      const label = on.fit(column.label, column.width - ASIDE, 9.5, 800)
      on.text(label, x, top + HEAD / 2, { size: 9.5, weight: 800, color: 'white', align })
    }
  },
})

/** A table under its title, with a line of what it is; `fresh` begins a page. */
function tableStrips(pen, { title, under = '', columns, rows, fresh = false }) {
  const placed = measured(columns, pen.inner)
  const head = headStrip(placed)
  return [
    {
      height: HEADING.line + (under ? HEADING.under : 0),
      holds: HEAD + head.holds,
      fresh,
      paint(on, top) {
        on.text(on.fit(title, on.inner, 12, 800), on.from(0), top + 10, {
          size: 12,
          weight: 800,
          color: 'band',
        })
        if (under)
          on.text(on.fit(under, on.inner, 9.5), on.from(0), top + 27, { size: 9.5, color: 'muted' })
      },
    },
    head,
    ...rows.map((row, index) => ({ ...rowStrip(pen, placed, row, index), again: head })),
    GAP,
  ]
}

const pieceStrips = (height, paint) => [{ height, paint: (on, top) => paint(on, top) }, GAP]

/** Each part of a document, by its name, as the strips it comes to. */
const PARTS = {
  title: titleStrips,
  paragraph: paragraphStrips,
  table: tableStrips,
  figures: (_, { figures }) =>
    pieceStrips(PIECES.figures, (on, top) => paintFigures(on, figures, top)),
  signatures: (_, { labels }) =>
    pieceStrips(PIECES.signatures, (on, top) => paintSignatures(on, labels, top)),
}

/* ---- On their pages ------------------------------------------------------------------------- */

/** @param {Strip[]} strips @param {number} room what a page holds */
function paged(strips, room) {
  const pages = [[]]
  let left = room
  for (const strip of strips) {
    const begun = pages.at(-1).length > 0
    const fits = strip.height + (strip.holds ?? 0) <= left
    if (strip.bare && !(begun && fits)) continue
    if (begun && (strip.fresh || !fits)) {
      pages.push(strip.again ? [strip.again] : [])
      left = room - (strip.again?.height ?? 0)
    }
    pages.at(-1).push(strip)
    left -= strip.height
  }
  return pages
}

/**
 * A document of titles, tables and lines to sign, made a PDF.
 *
 * @param {any} document as savePdf reads it, but for `lay`, with its `parts`:
 *   `{ is: 'title' | 'paragraph' | 'table' | 'figures' | 'signatures', ... }`
 * @param {string} fileName
 */
export function saveTables({ parts, ...document }, fileName) {
  const lay = (pen, { top, bottom }) => {
    const strips = parts.flatMap(({ is, ...part }) => PARTS[is](pen, part))
    const pages = paged(strips, bottom - top)
    return {
      count: pages.length,
      paint(on, page) {
        let y = top
        for (const strip of pages[page]) {
          strip.paint(on, y)
          y += strip.height
        }
      },
    }
  }
  return savePdf({ ...document, lay }, fileName)
}
