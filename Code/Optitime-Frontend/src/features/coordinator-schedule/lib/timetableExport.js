/**
 * Taking a timetable out: an Excel workbook (each timetable as the board
 * draws it, then the lectures, the teachers' loads and the rooms' use), a
 * calendar file, or a PDF of printed sheets.
 */

import { buildXlsx, saveBytes, XLSX_TYPE } from '@/lib/xlsx'
import { axisOf, breaksOf } from '@/features/coordinator-schedule/lib/boardLayout'
import { buildIcs } from '@/features/coordinator-schedule/lib/icalendar'
import {
  courseHue,
  laneLayout,
  sessionMinutes,
  sessionSpan,
} from '@/features/coordinator-schedule/lib/scheduleBoard'
import { drawTimetable } from '@/features/coordinator-schedule/lib/timetableCanvas'
import { normalizeWeeks } from '@/features/coordinator-schedule/lib/weekPattern'
import { toTime } from '@/lib/clock'

/** A file name a disk takes: the subject's words joined by dashes, nothing a system refuses. */
export function fileNameOf(...parts) {
  return parts
    .filter(Boolean)
    .join(' ')
    .replace(/[<>:"/\\|?*\p{Cc}]+/gu, '-')
    .replace(/\s+/g, '-')
    .slice(0, 96)
}

const DAY_ORDER = ['sat', 'sun', 'mon', 'tue', 'wed', 'thu', 'fri']

/* ---- Excel: each timetable as the board draws it ---------------------------------------- */

const INK = '14162E'
const MUTED = '5B6081'
const BRAND = '4A32CF'
const LINE = 'C9CEE8'
const HAIR = 'E3E6F2'
const HEAD = 'EEF0FF'
const SIDE = 'F5F6FD'
const ALT = 'F9FAFE'
const BREAK = 'EEEFF4'

/** One of the board's course colours, as Excel takes it: 'RRGGBB'. */
function hsl(hue, saturation, lightness) {
  const s = saturation / 100
  const l = lightness / 100
  const a = s * Math.min(l, 1 - l)
  const channel = (n) => {
    const k = (n + hue / 30) % 12
    const value = l - a * Math.max(-1, Math.min(k - 3, 9 - k, 1))
    return Math.round(value * 255)
      .toString(16)
      .padStart(2, '0')
  }
  return `${channel(0)}${channel(8)}${channel(4)}`.toUpperCase()
}

/**
 * Times kept left to right in an Arabic cell, which takes no markup: a mark
 * either side, and either side of the dash between, so 08:00–10:00 does not
 * come out as 10:00–08:00.
 */
function ltr(text) {
  return `‎${text}‎`.replace(/–/g, '‎–‎')
}

function gcd(a, b) {
  let x = Math.abs(a)
  let y = Math.abs(b)
  while (y) [x, y] = [y, x % y]
  return x
}

/** The part of the course a lecture is, as its card on the board says. */
function componentOf(session) {
  const value = `${session.section_component || ''}`
  if (['theory', 'lab', 'tutorial'].includes(value)) return value
  return session.is_lab ? 'lab' : 'theory'
}

/**
 * One timetable as a sheet, laid out as the board's days are: the hours
 * across the top, the days down the side, a day as many rows as it has
 * lectures at once, and each lecture one cell across its hours, in its
 * course's colour, saying its course and kind, its name, when and where, and
 * who teaches it. The heads stay in view as it scrolls, and it prints on A4
 * pages on their side, as wide as the page, with its heads on each.
 *
 * @param {{ title: string, subtitle: string, sessions: Array<object>, showTeacher?: boolean }} sheet
 */
function timetableSheet(sheet, { days, slots, rtl, t, texts }) {
  const sessions = (sheet.sessions ?? []).filter((session) =>
    Number.isFinite(sessionSpan(session).start),
  )
  const axis = axisOf(slots, sessions)
  const breaks = breaksOf(slots)
  // The columns as fine as the lectures need: a half hour where they start on
  // the half hour, a quarter where a quarter does.
  let unit = 60
  for (const session of sessions) {
    const span = sessionSpan(session)
    unit = gcd(gcd(unit, span.start - axis.start), span.end - axis.start)
  }
  for (const band of breaks) unit = gcd(gcd(unit, band.start - axis.start), band.end - axis.start)
  unit = Math.max(5, unit || 60)
  const columns = Math.max(1, Math.round((axis.end - axis.start) / unit))
  const columnAt = (minute) => 1 + Math.round((minute - axis.start) / unit)
  const side = rtl ? 'right' : 'left'

  const cells = []
  const merges = []
  const heights = {}
  const at = (row) => (cells[row] ??= [])
  const span = (row, from, to, cell) => {
    at(row)[from] = cell
    for (let column = from + 1; column <= to; column += 1) at(row)[column] = { s: cell.s }
    if (to > from) merges.push([row, from, row, to])
  }

  // The title, and what the sheet is of.
  span(0, 0, columns, {
    runs: [
      { text: 'OptiTime  ', b: true, sz: 11, color: BRAND },
      { text: sheet.title || texts.wholeWeek, b: true, sz: 14, color: INK },
    ],
    s: { align: { h: side, v: 'center', rtl } },
  })
  heights[0] = 26
  span(1, 0, columns, {
    runs: [
      {
        text: [sheet.subtitle, texts.count(sessions.length)].filter(Boolean).join(' · '),
        sz: 9.5,
        color: MUTED,
      },
    ],
    s: { align: { h: side, v: 'center', rtl } },
  })
  heights[1] = 18

  // The hours across: each from its hour to the next.
  const HEAD_ROW = 2
  const headStyle = {
    fill: HEAD,
    border: { color: LINE },
    align: { h: 'center', v: 'center', wrap: true },
  }
  at(HEAD_ROW)[0] = {
    runs: [{ text: `${texts.cornerTime} · ${texts.cornerDay}`, b: true, sz: 9, color: BRAND }],
    s: headStyle,
  }
  for (let hour = axis.start; hour < axis.end; hour += 60) {
    const end = Math.min(hour + 60, axis.end)
    span(HEAD_ROW, columnAt(hour), columnAt(end) - 1, {
      runs: [
        { text: ltr(toTime(hour)), b: true, sz: 10, color: INK },
        { text: `\n${ltr(`${rtl ? '←' : '→'} ${toTime(end)}`)}`, sz: 8, color: MUTED },
      ],
      s: headStyle,
    })
  }
  heights[HEAD_ROW] = 32

  // The days down the side, each its rows of lectures.
  const inBreak = (column) => {
    const from = axis.start + (column - 1) * unit
    return breaks.some((band) => band.start <= from && from + unit <= band.end)
  }
  let row = HEAD_ROW + 1
  days.forEach((day, dayIndex) => {
    const ofDay = sessions.filter((session) => session.day === day.value)
    const layout = laneLayout(ofDay)
    const lanes = Math.max(1, ...[...layout.values()].map((entry) => entry.lanes))
    const last = row + lanes - 1

    const dayStyle = {
      fill: SIDE,
      border: { color: LINE },
      align: { h: 'center', v: 'center', wrap: true, rtl },
    }
    at(row)[0] = {
      runs: [
        { text: day.label, b: true, sz: 11, color: INK },
        { text: `\n${texts.count(ofDay.length)}`, sz: 8.5, color: MUTED },
      ],
      s: dayStyle,
    }
    for (let r = row + 1; r <= last; r += 1) at(r)[0] = { s: dayStyle }
    if (last > row) merges.push([row, 0, last, 0])

    // The day's empty cells: its hours, its breaks, a line above and below it.
    for (let r = row; r <= last; r += 1) {
      for (let column = 1; column <= columns; column += 1) {
        const sides = ['left', 'right']
        if (r === row) sides.push('top')
        if (r === last) sides.push('bottom')
        const fill = inBreak(column) ? BREAK : dayIndex % 2 ? ALT : undefined
        at(r)[column] = {
          s: {
            ...(fill ? { fill } : {}),
            border: { color: r === last ? LINE : HAIR, sides },
          },
        }
      }
      heights[r] = ofDay.length ? 62 : 30
    }

    // Its lectures, each across its hours in its own row.
    for (const session of ofDay) {
      const { start, end } = sessionSpan(session)
      const lane = layout.get(session.id)?.lane ?? 0
      const hue = courseHue(session.course_code || session.course_id || session.id)
      const weeks = normalizeWeeks(session.week_pattern)
      const where = [
        ltr(`${session.start}–${session.end}`),
        session.room_name,
        weeks === 'every' ? '' : t(`pages.coordinatorWeeklySchedule.grid.weeksName.${weeks}`),
      ]
        .filter(Boolean)
        .join(' · ')
      span(row + lane, columnAt(start), Math.max(columnAt(start), columnAt(end) - 1), {
        runs: [
          { text: session.course_code || '—', b: true, sz: 9.5, color: hsl(hue, 60, 28) },
          {
            text: `  ${t(`pages.coordinatorWeeklySchedule.grid.types.${componentOf(session)}`)}`,
            sz: 8.5,
            color: hsl(hue, 45, 38),
          },
          { text: `\n${session.course_name || ''}`, b: true, sz: 9.5, color: INK },
          { text: `\n${where}`, sz: 8.5, color: MUTED },
          sheet.showTeacher !== false && session.instructor_name
            ? { text: `\n${session.instructor_name}`, sz: 8.5, color: MUTED }
            : null,
        ].filter(Boolean),
        s: {
          fill: hsl(hue, 90, 95),
          border: { color: hsl(hue, 55, 62), style: 'medium' },
          align: { h: side, v: 'center', wrap: true, rtl },
        },
      })
    }
    row = last + 1
  })

  // An hour about twenty characters wide, the days' names fifteen.
  const width = Math.max(3, Math.round((unit / 60) * 20 * 10) / 10)
  return {
    name: sheet.title || texts.wholeWeek,
    rtl,
    cells,
    merges,
    heights,
    widths: [15, ...Array.from({ length: columns }, () => width)],
    freeze: { rows: HEAD_ROW + 1, columns: 1 },
    print: { landscape: true, fitWidth: true, repeatRows: HEAD_ROW + 1 },
  }
}

/**
 * The workbook: a sheet for each timetable asked for, drawn as the board
 * draws it; then one sheet of every lecture in the week's order, and, when
 * given, the teachers' loads and the rooms' use.
 *
 * @param {Array<{ title: string, subtitle: string, sessions: Array<object>, showTeacher?: boolean }>} sheets
 * @param {object} options
 * @param {Array<{value: string, label: string}>} options.days
 * @param {Array<object>} options.slots the grid's steps (its breaks)
 * @param {(key: string, params?: object) => string} options.t
 * @param {(day: string) => string} options.dayName
 * @param {Array<object>} [options.teachers] from studioMetrics.teacherLoads
 * @param {Array<object>} [options.rooms] from studioMetrics.roomUsage
 * @param {boolean} options.rtl
 * @param {{ wholeWeek: string, cornerTime: string, cornerDay: string, count: (n: number) => string }} options.texts
 * @param {string} options.fileName
 */
export async function exportXlsx(sheets, options) {
  const { t, dayName, teachers = [], rooms = [], rtl, fileName } = options
  const K = 'pages.timetableStudio.export.columns'
  // A lecture in several of the timetables asked for is one row of the list.
  const sessions = [
    ...new Map(sheets.flatMap((sheet) => sheet.sessions ?? []).map((s) => [s.id, s])).values(),
  ]
  const sorted = sessions.sort(
    (a, b) =>
      DAY_ORDER.indexOf(a.day) - DAY_ORDER.indexOf(b.day) ||
      `${a.start}`.localeCompare(`${b.start}`) ||
      `${a.course_code}`.localeCompare(`${b.course_code}`),
  )
  const weeksText = (session) =>
    t(`pages.coordinatorWeeklySchedule.grid.weeksName.${normalizeWeeks(session.week_pattern)}`)

  const tables = [
    {
      name: t(`${K}.sheetLectures`),
      rtl,
      header: [
        t(`${K}.day`),
        t(`${K}.start`),
        t(`${K}.end`),
        t(`${K}.hours`),
        t(`${K}.code`),
        t(`${K}.course`),
        t(`${K}.section`),
        t(`${K}.teacher`),
        t(`${K}.room`),
        t(`${K}.weeks`),
      ],
      rows: sorted.map((session) => [
        dayName(session.day),
        session.start,
        session.end,
        Math.round((sessionMinutes(session) / 60) * 100) / 100,
        session.course_code || '',
        session.course_name || '',
        session.section_name || '',
        session.instructor_name || '',
        session.room_name || '',
        weeksText(session),
      ]),
      widths: [12, 8, 8, 8, 10, 34, 18, 26, 22, 14],
    },
  ]
  if (teachers.length) {
    tables.push({
      name: t(`${K}.sheetTeachers`),
      rtl,
      header: [
        t(`${K}.teacher`),
        t(`${K}.lectures`),
        t(`${K}.hours`),
        t(`${K}.days`),
        t(`${K}.limit`),
      ],
      rows: teachers.map((teacher) => [
        teacher.name,
        teacher.lectures,
        teacher.hours,
        teacher.days,
        teacher.max ?? '',
      ]),
      widths: [30, 12, 10, 10, 12],
    })
  }
  if (rooms.length) {
    tables.push({
      name: t(`${K}.sheetRooms`),
      rtl,
      header: [t(`${K}.room`), t(`${K}.seats`), t(`${K}.hours`), t(`${K}.share`)],
      rows: rooms.map((room) => [
        room.name,
        room.capacity,
        Math.round((room.minutes / 60) * 10) / 10,
        Math.round(room.share * 1000) / 10,
      ]),
      widths: [28, 10, 10, 12],
    })
  }
  const timetables = sheets
    .filter((sheet) => (sheet.sessions ?? []).length)
    .map((sheet) => timetableSheet(sheet, options))
  saveBytes(await buildXlsx([...timetables, ...tables]), `${fileName}.xlsx`, XLSX_TYPE)
}

/** The lectures as a calendar file; false when the term has no dates to hang them on. */
export function exportIcs(sessions, { term, name, describe, fileName }) {
  const text = buildIcs(sessions, { term, name, describe })
  if (!text) return false
  saveBytes(new TextEncoder().encode(text), `${fileName}.ics`, 'text/calendar;charset=utf-8')
  return true
}

/**
 * Timetables as one PDF: each a page of A4 on its side, or several when a
 * week is too long for one, drawn page by page as the board draws them.
 *
 * @param {Array<{ title: string, subtitle: string, sessions: Array<object>, showTeacher?: boolean }>} sheets
 * @param {object} options
 * @param {Array<{value: string, label: string}>} options.days
 * @param {Array<object>} options.slots
 * @param {boolean} options.rtl
 * @param {object} options.texts what the pages say: see drawTimetable
 * @param {string} options.fileName
 */
export async function exportPdf(sheets, { days, slots, rtl, texts, fileName }) {
  const { jsPDF } = await import('jspdf')
  const pdf = new jsPDF({ orientation: 'landscape', unit: 'mm', format: 'a4', compress: true })
  const width = pdf.internal.pageSize.getWidth()
  const height = pdf.internal.pageSize.getHeight()
  let first = true
  for (const sheet of sheets) {
    for (const canvas of await drawTimetable(sheet, { days, slots, rtl, texts })) {
      if (!first) pdf.addPage('a4', 'landscape')
      first = false
      // The page is drawn at A4's own proportions, so it covers the sheet exactly.
      pdf.addImage(canvas.toDataURL('image/jpeg', 0.9), 'JPEG', 0, 0, width, height)
    }
  }
  pdf.save(`${fileName}.pdf`)
}
