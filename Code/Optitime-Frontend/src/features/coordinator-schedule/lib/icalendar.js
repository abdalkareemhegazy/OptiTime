/**
 * Lectures as an iCalendar file (.ics) for Google Calendar, Outlook or a
 * phone: each lecture one event repeating weekly — every other week for an
 * odd- or even-week one — from its first sitting until the teaching weeks
 * end, with the sittings that fall on a holiday or in an exam pause left out.
 * Times are floating (the reader's own clock), as a timetable means them.
 */

import { heldOn } from '@/features/coordinator-schedule/lib/weekPattern'
import {
  examPauseOn,
  holidayOn,
  teachingSpan,
  weekdayOf,
} from '@/features/coordinator-schedule/lib/requestDates'
import { normalizeWeeks } from '@/features/coordinator-schedule/lib/weekPattern'
import { fromYmd, toYmd } from '@/lib/clock'

/** Text as iCalendar holds it: backslash, semicolon, comma and line breaks escaped. */
function escapeText(value) {
  return `${value ?? ''}`
    .replace(/\\/g, '\\\\')
    .replace(/;/g, '\\;')
    .replace(/,/g, '\\,')
    .replace(/\r?\n/g, '\\n')
}

/** Lines past 75 octets are folded, as the standard asks. */
function fold(line) {
  const bytes = new TextEncoder().encode(line)
  if (bytes.length <= 75) return line
  const out = []
  let current = ''
  let size = 0
  for (const char of line) {
    const width = new TextEncoder().encode(char).length
    if (size + width > (out.length ? 74 : 75)) {
      out.push(current)
      current = ''
      size = 0
    }
    current += char
    size += width
  }
  out.push(current)
  return out.join('\r\n ')
}

const stamp = (date, hhmm) => `${toYmd(date).replace(/-/g, '')}T${hhmm.replace(':', '')}00`

/**
 * @param {Array<object>} sessions
 * @param {object} options
 * @param {object} options.term the semester (dates, holidays, exam periods)
 * @param {string} options.name the calendar's name
 * @param {(session: object) => string} options.describe a lecture's description
 * @returns {string} the file's text, or '' when the term has no dates
 */
export function buildIcs(sessions, { term, name, describe }) {
  const span = teachingSpan(term)
  const first = fromYmd(span.start)
  const last = fromYmd(span.end)
  if (!first || !last || last < first) return ''

  const now = new Date()
  const dtstamp = `${now.toISOString().replace(/[-:]/g, '').slice(0, 15)}Z`
  const lines = [
    'BEGIN:VCALENDAR',
    'VERSION:2.0',
    'PRODID:-//OptiTime//Timetable Studio//AR',
    'CALSCALE:GREGORIAN',
    'METHOD:PUBLISH',
    `X-WR-CALNAME:${escapeText(name)}`,
  ]

  for (const session of sessions ?? []) {
    const weeks = normalizeWeeks(session.week_pattern)
    // The first sitting: the lecture's weekday, in a week it is held.
    let date = new Date(first)
    let guard = 0
    while (guard < 21 && (weekdayOf(date) !== session.day || !heldOn(weeks, term, toYmd(date)))) {
      date = new Date(date.getFullYear(), date.getMonth(), date.getDate() + 1)
      guard += 1
    }
    if (guard >= 21 || date > last) continue

    const step = weeks === 'every' ? 7 : 14
    const skipped = []
    for (
      let day = new Date(date);
      day <= last;
      day = new Date(day.getFullYear(), day.getMonth(), day.getDate() + step)
    ) {
      if (holidayOn(day, term) || examPauseOn(day, term)) skipped.push(stamp(day, session.start))
    }

    lines.push(
      'BEGIN:VEVENT',
      `UID:${session.id}@optitime`,
      `DTSTAMP:${dtstamp}`,
      `DTSTART:${stamp(date, session.start)}`,
      `DTEND:${stamp(date, session.end)}`,
      `RRULE:FREQ=WEEKLY;INTERVAL=${step / 7};UNTIL=${toYmd(last).replace(/-/g, '')}T235959`,
      ...(skipped.length ? [`EXDATE:${skipped.join(',')}`] : []),
      `SUMMARY:${escapeText([session.course_code, session.course_name].filter(Boolean).join(' · '))}`,
      `LOCATION:${escapeText(session.room_name || '')}`,
      `DESCRIPTION:${escapeText(describe ? describe(session) : '')}`,
      'END:VEVENT',
    )
  }
  lines.push('END:VCALENDAR')
  return `${lines.map(fold).join('\r\n')}\r\n`
}
