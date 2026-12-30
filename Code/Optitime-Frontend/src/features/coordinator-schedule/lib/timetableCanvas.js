/**
 * A timetable drawn as printed pages: days down the side, hours across,
 * each lecture a card with its course, time, group, room and teacher.
 *
 * The pages are drawn straight onto a canvas, so the browser's own text
 * engine shapes Arabic as it does on screen, in the application's font; a
 * week too long for one page is split between days, each page sized to an
 * A4 sheet laid on its side. The printed sheet (PrintSheet) pages a week
 * the same way, with the same numbers.
 */

import { axisOf, breaksOf } from '@/features/coordinator-schedule/lib/boardLayout'
import {
  courseHue,
  laneLayout,
  sessionSpan,
} from '@/features/coordinator-schedule/lib/scheduleBoard'

/** An A4 page on its side at 96 dots an inch, and how it is divided. */
const SHEET = {
  width: 1120,
  height: 792,
  padding: 28,
  header: 66,
  hourRow: 28,
  footer: 30,
  dayColumn: 110,
  lane: 52,
  leastLane: 30,
}

/** The height the days of one page share. */
const BUDGET = SHEET.height - SHEET.padding * 2 - SHEET.header - SHEET.hourRow - SHEET.footer

/** How many lectures run side by side at most on each day. */
function lanesByDay(days, sessions) {
  const out = new Map()
  for (const day of days ?? []) {
    const layout = laneLayout((sessions ?? []).filter((session) => session.day === day.value))
    out.set(day.value, {
      layout,
      count: Math.max(1, ...[...layout.values()].map((entry) => entry.lanes)),
    })
  }
  return out
}

function rowHeight(count, lane) {
  return Math.max(lane + 12, count * lane + 8)
}

/**
 * The week split into pages between days: as many days on a page as fit at
 * full height; a page whose days still do not fit has its lanes made
 * thinner, down to a floor, rather than cutting a day in two.
 *
 * @returns {Array<{ days: Array<{value: string, label: string}>, lane: number }>}
 */
export function paginateDays(days, sessions) {
  const lanes = lanesByDay(days, sessions)
  const pages = []
  let current = []
  let used = 0
  for (const day of days ?? []) {
    const height = rowHeight(lanes.get(day.value).count, SHEET.lane)
    if (current.length && used + height > BUDGET) {
      pages.push(current)
      current = []
      used = 0
    }
    current.push(day)
    used += height
  }
  if (current.length) pages.push(current)
  return pages.map((pageDays) => {
    const total = pageDays.reduce((sum, day) => sum + lanes.get(day.value).count, 0)
    const fitting = Math.floor((BUDGET - pageDays.length * 8) / Math.max(1, total))
    return {
      days: pageDays,
      lane: Math.max(SHEET.leastLane, Math.min(SHEET.lane, fitting)),
    }
  })
}

/* ---- Drawing --------------------------------------------------------------------------- */

const FONT = 'Cairo, "Segoe UI", system-ui, sans-serif'
const INK = '#14162e'
const MUTED = '#5b6081'
const FAINT = '#9298b8'
const LINE = '#d5d9ee'
const HAIR = '#eef0f8'
const BRAND = '#6d5efc'

/** Text cut to a width, with an ellipsis where it was cut. */
function fit(ctx, value, width) {
  const text = `${value ?? ''}`
  if (width <= 0) return ''
  if (ctx.measureText(text).width <= width) return text
  let low = 0
  let high = text.length
  while (low < high) {
    const middle = (low + high + 1) >> 1
    if (ctx.measureText(`${text.slice(0, middle)}…`).width <= width) low = middle
    else high = middle - 1
  }
  return low ? `${text.slice(0, low).trimEnd()}…` : ''
}

function roundRect(ctx, x, y, width, height, radius) {
  ctx.beginPath()
  ctx.roundRect(x, y, width, height, radius)
}

/**
 * Draws one page.
 *
 * @param {object} page
 * @returns {HTMLCanvasElement}
 */
function drawPage({
  title,
  subtitle,
  days,
  lane,
  sessions,
  lanes,
  axis,
  breaks,
  showTeacher,
  rtl,
  texts,
  count,
  scale,
}) {
  const { width: W, height: H, padding: P } = SHEET
  const canvas = document.createElement('canvas')
  canvas.width = W * scale
  canvas.height = H * scale
  const ctx = canvas.getContext('2d')
  ctx.scale(scale, scale)
  ctx.fillStyle = '#ffffff'
  ctx.fillRect(0, 0, W, H)

  const left = P
  const right = W - P
  const inner = right - left
  // A box's left edge, from its distance to the page's start side (the right, in Arabic).
  const boxX = (offset, width) => (rtl ? right - offset - width : left + offset)
  // A point at a distance from the start side.
  const at = (offset) => (rtl ? right - offset : left + offset)

  const write = (value, x, y, { font, color = INK, align = 'start', max = 0, ltr = false }) => {
    ctx.save()
    ctx.direction = ltr ? 'ltr' : rtl ? 'rtl' : 'ltr'
    ctx.font = `${font} ${FONT}`
    ctx.fillStyle = color
    // An explicit side, whatever the text's own direction.
    const side =
      align === 'start'
        ? rtl
          ? 'right'
          : 'left'
        : align === 'end'
          ? rtl
            ? 'left'
            : 'right'
          : 'center'
    ctx.textAlign = side
    ctx.textBaseline = 'alphabetic'
    ctx.fillText(max ? fit(ctx, value, max) : `${value ?? ''}`, x, y)
    ctx.restore()
  }

  /* -- The head: the mark, the title, how many lectures -- */
  const markX = boxX(0, 30)
  const mark = ctx.createLinearGradient(markX, P, markX + 30, P + 30)
  mark.addColorStop(0, BRAND)
  mark.addColorStop(1, '#a855f7')
  ctx.fillStyle = mark
  roundRect(ctx, markX, P, 30, 30, 9)
  ctx.fill()
  write('O', markX + 15, P + 21, { font: '900 15px', color: '#ffffff', align: 'center' })
  write('OptiTime', at(38), P + 21, {
    font: '900 15px',
    color: '#4a32cf',
    ltr: true,
    align: 'start',
  })

  const stampWidth = 96
  write(title, at(150), P + 18, { font: '900 21px', max: inner - 150 - stampWidth - 16 })
  write(subtitle, at(150), P + 40, {
    font: '700 12px',
    color: MUTED,
    max: inner - 150 - stampWidth - 16,
  })

  const stampX = boxX(inner - stampWidth, stampWidth)
  ctx.strokeStyle = '#e7e9f6'
  ctx.lineWidth = 1
  roundRect(ctx, stampX, P - 2, stampWidth, 46, 12)
  ctx.stroke()
  write(count, stampX + stampWidth / 2, P + 20, { font: '900 18px', align: 'center', ltr: true })
  write(texts.lectures, stampX + stampWidth / 2, P + 36, {
    font: '600 10px',
    color: MUTED,
    align: 'center',
  })

  ctx.fillStyle = BRAND
  ctx.fillRect(left, P + 54, inner, 3)

  /* -- The grid -- */
  const top = P + SHEET.header
  const track = inner - SHEET.dayColumn
  const ppx = track / Math.max(60, axis.end - axis.start)
  const rows = days.map((day) => ({ day, height: rowHeight(lanes.get(day.value).count, lane) }))
  const gridHeight = SHEET.hourRow + rows.reduce((sum, row) => sum + row.height, 0)

  ctx.save()
  roundRect(ctx, left, top, inner, gridHeight, 12)
  ctx.clip()

  // The hours across the top.
  ctx.fillStyle = '#eef0ff'
  ctx.fillRect(left, top, inner, SHEET.hourRow)
  for (let minute = axis.start; minute < axis.end; minute += 60) {
    const offset = SHEET.dayColumn + (minute - axis.start) * ppx
    const label = `${String(Math.floor(minute / 60)).padStart(2, '0')}:00`
    write(label, at(offset + 30 * ppx), top + 18, {
      font: '800 11px',
      color: '#4a32cf',
      align: 'center',
      ltr: true,
    })
  }

  let y = top + SHEET.hourRow
  for (const { day, height } of rows) {
    // The day's name, down the side.
    ctx.fillStyle = '#fafbff'
    ctx.fillRect(boxX(0, SHEET.dayColumn), y, SHEET.dayColumn, height)
    write(day.label, at(12), y + height / 2 + 5, { font: '900 13px', max: SHEET.dayColumn - 18 })

    // The hour lines and the breaks.
    ctx.strokeStyle = HAIR
    ctx.lineWidth = 1
    for (let minute = axis.start; minute <= axis.end; minute += 60) {
      const x = Math.round(at(SHEET.dayColumn + (minute - axis.start) * ppx)) + 0.5
      ctx.beginPath()
      ctx.moveTo(x, y)
      ctx.lineTo(x, y + height)
      ctx.stroke()
    }
    for (const band of breaks) {
      const bandWidth = (band.end - band.start) * ppx
      const bx = boxX(SHEET.dayColumn + (band.start - axis.start) * ppx, bandWidth)
      ctx.save()
      ctx.beginPath()
      ctx.rect(bx, y, bandWidth, height)
      ctx.clip()
      ctx.strokeStyle = '#eceef6'
      ctx.lineWidth = 3
      for (let stripe = -height; stripe < bandWidth + height; stripe += 10) {
        ctx.beginPath()
        ctx.moveTo(bx + stripe, y + height)
        ctx.lineTo(bx + stripe + height, y)
        ctx.stroke()
      }
      ctx.restore()
    }

    // The lectures.
    const { layout, count: laneCount } = lanes.get(day.value)
    const first = y + (height - laneCount * lane) / 2
    for (const session of sessions.filter((item) => item.day === day.value)) {
      const span = sessionSpan(session)
      if (!Number.isFinite(span.start)) continue
      const cardWidth = Math.max(30, (span.end - span.start) * ppx - 2)
      const cardX = boxX(SHEET.dayColumn + (span.start - axis.start) * ppx + 1, cardWidth)
      const cardY = first + (layout.get(session.id)?.lane ?? 0) * lane + 2
      const cardHeight = lane - 4
      const hue = courseHue(session.course_code || session.course_id || session.id)

      ctx.save()
      roundRect(ctx, cardX, cardY, cardWidth, cardHeight, 7)
      ctx.fillStyle = `hsl(${hue}, 90%, 96%)`
      ctx.fill()
      ctx.strokeStyle = `hsl(${hue}, 60%, 80%)`
      ctx.lineWidth = 1
      ctx.stroke()
      ctx.clip()
      ctx.fillStyle = `hsl(${hue}, 70%, 50%)`
      ctx.fillRect(rtl ? cardX + cardWidth - 4 : cardX, cardY, 4, cardHeight)

      const ink = `hsl(${hue}, 55%, 20%)`
      const soft = `hsl(${hue}, 30%, 34%)`
      const textStart = rtl ? cardX + cardWidth - 9 : cardX + 9
      const textEnd = rtl ? cardX + 6 : cardX + cardWidth - 6
      const room = cardWidth - 15
      const time = `${session.start}–${session.end}`
      const lines = [
        session.course_name || '',
        [session.section_name, session.room_name].filter(Boolean).join(' · '),
        showTeacher ? session.instructor_name || '' : '',
      ].filter(Boolean)

      // Its course and time, then as many of the other lines as the card holds.
      ctx.font = `600 9px ${FONT}`
      const timeWidth = ctx.measureText(time).width + 6
      const codeWidth = room > timeWidth + 30 ? room - timeWidth : room
      write(session.course_code || '—', textStart, cardY + 13, {
        font: '900 10.5px',
        color: ink,
        max: codeWidth,
        ltr: true,
      })
      if (room > timeWidth + 30) {
        write(time, textEnd, cardY + 13, { font: '600 9px', color: soft, ltr: true, align: 'end' })
      }
      let baseline = cardY + 25
      for (const [index, line] of lines.entries()) {
        if (baseline > cardY + cardHeight - 3) break
        write(line, textStart, baseline, {
          font: index === 0 ? '800 10px' : '600 9px',
          color: index === 0 ? ink : soft,
          max: room,
        })
        baseline += index === 0 ? 11.5 : 10.5
      }
      ctx.restore()
    }

    // The line under the day.
    ctx.fillStyle = '#e7e9f6'
    ctx.fillRect(left, y + height - 1, inner, 1)
    y += height
  }
  ctx.restore()

  ctx.strokeStyle = LINE
  ctx.lineWidth = 1
  roundRect(ctx, left + 0.5, top + 0.5, inner - 1, gridHeight - 1, 12)
  ctx.stroke()

  /* -- The foot -- */
  write(texts.generated, at(0), H - P + 4, { font: '600 10px', color: FAINT })
  write(texts.footer, at(inner), H - P + 4, { font: '600 10px', color: FAINT, align: 'end' })

  return canvas
}

/**
 * One timetable as pages.
 *
 * @param {object} sheet
 * @param {string} sheet.title
 * @param {string} sheet.subtitle
 * @param {Array<object>} sheet.sessions
 * @param {boolean} [sheet.showTeacher]
 * @param {object} options
 * @param {Array<{value: string, label: string}>} options.days
 * @param {Array<object>} options.slots the grid's steps (its breaks)
 * @param {boolean} options.rtl
 * @param {{ lectures: string, generated: string, footer: string, page: (n: number, of: number) => string }} options.texts
 * @param {number} [options.scale]
 * @returns {Promise<HTMLCanvasElement[]>}
 */
export async function drawTimetable(sheet, { days, slots, rtl, texts, scale = 2 }) {
  // The application's font, in the weights the pages use, before a word is drawn.
  try {
    await Promise.all(
      ['600', '700', '800', '900'].map((weight) => document.fonts?.load(`${weight} 12px Cairo`)),
    )
  } catch {
    // The page's fallback font draws Arabic too.
  }
  const sessions = sheet.sessions ?? []
  const axis = axisOf(slots, sessions)
  const breaks = breaksOf(slots)
  const lanes = lanesByDay(days, sessions)
  const pages = paginateDays(days, sessions)
  return pages.map((page, index) =>
    drawPage({
      title: sheet.title,
      subtitle:
        pages.length > 1
          ? `${sheet.subtitle} · ${texts.page(index + 1, pages.length)}`
          : sheet.subtitle,
      days: page.days,
      lane: page.lane,
      sessions: sessions.filter((session) => page.days.some((day) => day.value === session.day)),
      lanes,
      axis,
      breaks,
      showTeacher: sheet.showTeacher !== false,
      rtl,
      texts,
      count: sessions.length,
      scale,
    }),
  )
}
