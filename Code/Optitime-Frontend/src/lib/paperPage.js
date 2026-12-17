/**
 * A printed page of the system, drawn straight onto a canvas so the browser's
 * own text engine shapes Arabic as on screen, in the application's font (a
 * PDF's own fonts break Arabic apart): a pen that places text and shapes from
 * the reading side, the page's navy band with the system's mark, the
 * institution, what the pages are and the page's number, and its foot.
 */

import { brandIconSvg } from '@/lib/brandIcon'
import { ink } from '@/lib/paper'

/** Whose papers they are: on each page's foot, and in what a file says of itself. */
export const SYSTEM = 'OptiTime'
/** A4 at 96 dots an inch, and a page's margin, band, mark and foot. */
export const PAGE = Object.freeze({ short: 794, long: 1123, pad: 32, band: 60, mark: 50, foot: 26 })
/** The room a row of figures takes, and a row of lines to sign. */
export const PIECES = Object.freeze({ figures: 58, signatures: 64 })

function fontOf(size, weight = 600) {
  return `${weight} ${size}px Cairo, "Segoe UI", Tahoma, sans-serif`
}

export async function fontsReady() {
  try {
    await Promise.all(
      ['600', '700', '800'].map((weight) => document.fonts?.load(`${weight} 12px Cairo`)),
    )
  } catch {
    // The page's fallback font draws Arabic too.
  }
}

/**
 * The mark for a page's band: the astrolabe in white and gold on the band's
 * own navy, with no square around it; none where the browser would not let a
 * page it is drawn on be read back, which a PDF needs.
 */
export async function markPicture() {
  const svg = brandIconSvg(new Date(), { tile: false, bare: true }).replace(
    '<svg ',
    '<svg width="256" height="256" ',
  )
  const picture = new Image()
  picture.src = `data:image/svg+xml;charset=utf-8,${encodeURIComponent(svg)}`
  try {
    await picture.decode()
    const probe = document.createElement('canvas')
    probe.width = 8
    probe.height = 8
    probe.getContext('2d').drawImage(picture, 0, 0, 8, 8)
    probe.toDataURL()
    return picture
  } catch {
    return null
  }
}

/** A pen for one page (or for measuring): text and shapes placed from the reading side. */
export function penFor(ctx, { width, rtl }) {
  const inner = width - PAGE.pad * 2
  const pen = {
    ctx,
    rtl,
    inner,
    /** The x of a distance from the reading side's margin. */
    from: (offset) => (rtl ? width - PAGE.pad - offset : PAGE.pad + offset),
    startAlign: rtl ? 'right' : 'left',
    endAlign: rtl ? 'left' : 'right',
    text(value, x, y, { size = 10, weight = 600, color = 'text', align, dir } = {}) {
      ctx.font = fontOf(size, weight)
      ctx.fillStyle = ink(color)
      ctx.direction = dir ?? (rtl ? 'rtl' : 'ltr')
      ctx.textAlign = align ?? pen.startAlign
      ctx.textBaseline = 'middle'
      ctx.fillText(`${value ?? ''}`, x, y)
    },
    measure(value, size, weight = 600) {
      ctx.font = fontOf(size, weight)
      return ctx.measureText(`${value ?? ''}`).width
    },
    /** Text cut to a width, with an ellipsis. */
    fit(value, room, size, weight = 600) {
      const whole = `${value ?? ''}`
      if (pen.measure(whole, size, weight) <= room) return whole
      let cut = whole
      while (cut.length > 1 && pen.measure(`${cut}…`, size, weight) > room) cut = cut.slice(0, -1)
      return `${cut}…`
    },
    /** Text broken at its spaces into the lines a width holds; a word too long for it is cut, and no dot between two facts is left hanging at a line's end. */
    lines(value, room, size, weight = 600) {
      const lines = []
      for (const word of `${value ?? ''}`.split(/\s+/).filter(Boolean)) {
        const last = lines.length ? `${lines[lines.length - 1]} ${word}` : ''
        if (last && pen.measure(last, size, weight) <= room) lines[lines.length - 1] = last
        else lines.push(word)
      }
      return (lines.length ? lines : ['']).map((line) =>
        pen.fit(line.replace(/ ·$/, ''), room, size, weight),
      )
    },
    box(x, y, w, h, radius, color) {
      ctx.fillStyle = ink(color)
      ctx.beginPath()
      ctx.roundRect(x, y, w, h, radius)
      ctx.fill()
    },
    /** A word on a wash, its middle at (x, y): a letter, a code, a part of a grade. */
    pill(value, x, y, { size = 9.5, wash, color, height = 17, dir = 'ltr' }) {
      const w = Math.max(30, pen.measure(value, size, 800) + 16)
      pen.box(x - w / 2, y - height / 2, w, height, height / 2, wash)
      pen.text(value, x, y + 0.5, { size, weight: 800, color, align: 'center', dir })
      return w
    },
  }
  return pen
}

/**
 * The band at the head of every page: navy with a gold line under it; the
 * mark, the institution (or the system, when it has no name on record) and
 * what the pages are on the reading side; the page's number and when the
 * pages were made on the other.
 */
export function paintBand(pen, { mark, institution, heading, page, generated }) {
  const { ctx, rtl, inner } = pen
  const { pad, band, mark: size } = PAGE
  ctx.save()
  ctx.beginPath()
  ctx.roundRect(pad, pad, inner, band, 12)
  ctx.clip()
  ctx.fillStyle = ink('band')
  ctx.fillRect(pad, pad, inner, band)
  ctx.fillStyle = ink('gold')
  ctx.fillRect(pad, pad + band - 3, inner, 3)
  ctx.restore()
  const middle = pad + (band - 3) / 2
  if (mark)
    ctx.drawImage(mark, rtl ? pen.from(8) - size : pen.from(8), middle - size / 2, size, size)
  const names = pen.from(8 + size + 6)
  pen.text(pen.fit(institution || SYSTEM, inner * 0.56, 13.5, 800), names, middle - 9, {
    size: 13.5,
    weight: 800,
    color: 'white',
  })
  pen.text(heading, names, middle + 11, { size: 10, weight: 700, color: 'goldLight' })
  const end = pen.from(inner - 16)
  pen.text(page, end, middle - 9, { size: 10, weight: 800, color: 'white', align: pen.endAlign })
  pen.text(generated, end, middle + 11, { size: 9, color: 'brandSoft', align: pen.endAlign })
}

/** The foot of every page: a hairline, what the pages are of, and the system's name. */
export function paintFoot(pen, { about, height }) {
  const { ctx, inner } = pen
  const { pad, foot } = PAGE
  ctx.fillStyle = ink('lineSoft')
  ctx.fillRect(pad, height - pad - foot + 4, inner, 1)
  const y = height - pad - foot / 2 + 4
  pen.text(about, pen.from(0), y, { size: 8.5, weight: 700, color: 'faint' })
  pen.text(SYSTEM, pen.from(inner), y, {
    size: 8.5,
    weight: 800,
    color: 'faint',
    align: pen.endAlign,
    dir: 'ltr',
  })
}

/**
 * A few figures across the page, each on a card of its own with what it counts.
 *
 * @param {Array<{ label: string, shown: string }>} figures
 */
export function paintFigures(pen, figures, top) {
  const gap = 8
  const card = (pen.inner - gap * (figures.length - 1)) / Math.max(1, figures.length)
  const height = PIECES.figures - gap
  figures.forEach((figure, at) => {
    const start = pen.from(at * (card + gap))
    const x = pen.rtl ? start - card : start
    const middle = x + card / 2
    pen.box(x, top, card, height, 8, 'lineSoft')
    pen.box(x + 1, top + 1, card - 2, height - 2, 7, 'zebra')
    pen.text(figure.shown, middle, top + 17, {
      size: 15,
      weight: 800,
      color: 'band',
      align: 'center',
      dir: 'ltr',
    })
    pen.text(pen.fit(figure.label, card - 10, 9, 700), middle, top + 36, {
      size: 9,
      weight: 700,
      color: 'muted',
      align: 'center',
    })
  })
}

/** Who signs, across the page, each over a line of their own. */
export function paintSignatures(pen, labels, top) {
  const { ctx } = pen
  const slot = pen.inner / Math.max(1, labels.length)
  labels.forEach((label, at) => {
    const middle = pen.from(at * slot + slot / 2)
    pen.text(label, middle, top + 8, { size: 9.5, weight: 700, color: 'muted', align: 'center' })
    ctx.strokeStyle = ink('lineStrong')
    ctx.setLineDash([3, 3])
    ctx.beginPath()
    ctx.moveTo(middle - slot / 2 + 22, top + 46)
    ctx.lineTo(middle + slot / 2 - 22, top + 46)
    ctx.stroke()
    ctx.setLineDash([])
  })
}
