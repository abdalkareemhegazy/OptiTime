/**
 * The academic calendar as the screen lays it out.
 *
 * The server gives each event in one of three timings: whole `days` (exams,
 * holidays, a term's milestones), a `moment` pair in UTC (windows, turns), or
 * a `clock` time on a `date` (lectures, at the timetable's own hour). Every
 * event is brought to the reader's own days here — `first` and `last`, both
 * included — so the month and the list place them the same way.
 *
 * Weeks run Saturday to Friday, as the weekly screens do.
 */

import { EXAM_LOOK } from '@/features/semesters/lib/examPeriods'
import { WINDOW_LOOK } from '@/features/semesters/lib/windows'
import { dateFormat } from '@/lib/formats'
import { localText } from '@/lib/names'
import { addDays, fromYmd, toYmd, weekStartOf } from '@/lib/clock'

/** What the reader can switch on and off, and the kinds each covers. */
export const FILTERS = ['terms', 'exams', 'holidays', 'windows', 'turns', 'lectures', 'bookings']

const FILTER_OF = {
  milestone: 'terms',
  exam_period: 'exams',
  holiday: 'holidays',
  window: 'windows',
  registration_turn: 'turns',
  lecture: 'lectures',
  booking: 'bookings',
}

export const FILTER_LOOK = {
  terms: { icon: 'bi bi-calendar-range', tone: '#0f766e' },
  exams: { icon: 'bi bi-pencil-square', tone: '#d97706' },
  holidays: { icon: 'bi bi-sun', tone: '#ea580c' },
  windows: { icon: 'bi bi-clock-history', tone: '#0284c7' },
  turns: { icon: 'bi bi-sort-numeric-down', tone: '#4338ca' },
  lectures: { icon: 'bi bi-easel', tone: '#475569' },
  bookings: { icon: 'bi bi-door-open', tone: '#4f46e5' },
}

const MILESTONE_LOOK = {
  term_start: { icon: 'bi bi-flag-fill', tone: '#0f766e' },
  classes_start: { icon: 'bi bi-door-open', tone: '#0d9488' },
  classes_end: { icon: 'bi bi-door-closed', tone: '#0d9488' },
  term_end: { icon: 'bi bi-flag', tone: '#0f766e' },
}

const HOLIDAY_LOOK = {
  official: { icon: 'bi bi-flag', tone: '#ea580c' },
  institutional: { icon: 'bi bi-bank', tone: '#4f46e5' },
  break: { icon: 'bi bi-cup-hot', tone: '#0d9488' },
}

const TURN_LOOK = {
  mine: { icon: 'bi bi-person-check', tone: '#0284c7' },
  group: { icon: 'bi bi-sort-numeric-down', tone: '#4338ca' },
}

const LECTURE_LOOK = {
  theory: { icon: 'bi bi-easel', tone: '#475569' },
  lab: { icon: 'bi bi-pc-display', tone: '#0f766e' },
}

// A room booked: confirmed, or still waiting for the coordinator.
const BOOKING_LOOK = {
  held: { icon: 'bi bi-door-open', tone: '#4f46e5' },
  waiting: { icon: 'bi bi-hourglass-split', tone: '#d97706' },
}

const FALLBACK = { icon: 'bi bi-circle', tone: '#64748b' }

function lookOf(event) {
  switch (event?.kind) {
    case 'milestone':
      return MILESTONE_LOOK[event.type] ?? FALLBACK
    case 'exam_period':
      return EXAM_LOOK[event.type] ?? FALLBACK
    case 'holiday':
      return HOLIDAY_LOOK[event.type] ?? HOLIDAY_LOOK.official
    case 'window':
      return WINDOW_LOOK[event.type] ?? FALLBACK
    case 'registration_turn':
      return TURN_LOOK[event.type] ?? TURN_LOOK.group
    case 'lecture':
      return LECTURE_LOOK[event.type] ?? LECTURE_LOOK.theory
    case 'booking':
      return event.details?.pending ? BOOKING_LOOK.waiting : BOOKING_LOOK.held
    default:
      return FALLBACK
  }
}

/* ---- Days ------------------------------------------------------------------------ */

/** The first day of a month, "2026-10-01". */
export function monthKey(key) {
  return `${String(key).slice(0, 7)}-01`
}

export function shiftMonth(key, months) {
  const date = fromYmd(monthKey(key))
  date.setMonth(date.getMonth() + months)
  return toYmd(date)
}

/**
 * The month as six weeks of seven days, Saturday first, with the days of the
 * months either side filling the first and last weeks.
 */
export function monthGrid(month, today = toYmd()) {
  const first = monthKey(month)
  const start = weekStartOf(first)
  const weeks = []
  for (let w = 0; w < 6; w += 1) {
    const days = []
    for (let d = 0; d < 7; d += 1) {
      const key = addDays(start, w * 7 + d)
      days.push({
        key,
        day: Number(key.slice(8, 10)),
        inMonth: key.slice(0, 7) === first.slice(0, 7),
        isToday: key === today,
      })
    }
    weeks.push(days)
  }
  return weeks
}

/* ---- Events on days --------------------------------------------------------------- */

/** A moment in the reader's own day. */
function localDay(iso) {
  const date = iso ? new Date(iso) : null
  return date && !Number.isNaN(date.getTime()) ? toYmd(date) : ''
}

/** Each event with its own first and last day, its look and the filter it belongs to. */
export function mapCalendar(data) {
  const events = (Array.isArray(data?.events) ? data.events : []).map((raw) => {
    let first
    let last
    if (raw.timing === 'days') {
      first = raw.start
      last = raw.end
    } else if (raw.timing === 'clock') {
      first = raw.date
      last = raw.date
    } else {
      first = localDay(raw.starts_at)
      last = localDay(raw.ends_at) || first
      // A window closing at midnight ends on the day before.
      const end = new Date(raw.ends_at)
      if (last > first && end.getHours() === 0 && end.getMinutes() === 0) last = addDays(last, -1)
    }
    return {
      ...raw,
      first,
      last: last < first ? first : last,
      filter: FILTER_OF[raw.kind] ?? 'terms',
      look: lookOf(raw),
      details: raw.details ?? {},
    }
  })
  return {
    from: data?.from ?? '',
    to: data?.to ?? '',
    terms: Array.isArray(data?.terms) ? data.terms : [],
    events,
    viewer: {
      keeper: data?.viewer?.keeper === true,
      audiences: data?.viewer?.audiences ?? [],
      hasLectures: data?.viewer?.has_lectures === true,
      hasBookings: data?.viewer?.has_bookings === true,
      can: data?.viewer?.can ?? {},
    },
  }
}

/**
 * What kind of thing an event is: an exam period by its type, a window by its
 * kind's names (academic affairs may have added the kind), the rest by kind.
 */
export function kindLabel(event, t, locale) {
  const SM = 'pages.semestersManagement'
  if (event.kind === 'exam_period') return t(`${SM}.editor.periods.types.${event.type}`)
  if (event.kind === 'window') return localText(event.details, 'work', locale) || event.type
  return t(`pages.academicCalendar.kinds.${event.kind}`)
}

export function eventsOn(key, events) {
  return events.filter((event) => event.first <= key && event.last >= key)
}

/** Whether a bar is drawn for the event: everything but a single lecture. */
function isBar(event) {
  return event.kind !== 'lecture'
}

/**
 * Which bars claim a lane first when a week is crowded: the days that change
 * what happens (exams, holidays, a term's milestones, a registration turn)
 * before the long windows that would otherwise fill every lane.
 */
const LANE_RANK = { exam_period: 0, holiday: 1, milestone: 2, registration_turn: 3, window: 4 }

/**
 * One week's bars, each in the first lane free across its days, so that no
 * two overlap; by LANE_RANK, then earlier and longer first. Days keep a count
 * of what did not fit in `lanes` lanes.
 *
 * @returns {{ bars: Array<{ event, from: number, to: number, lane: number, cutStart: boolean, cutEnd: boolean }>, more: number[], lectures: number[] }}
 */
export function layoutWeek(days, events, lanes = 3) {
  const weekFirst = days[0].key
  const weekLast = days[6].key
  const inWeek = events
    .filter((event) => isBar(event) && event.first <= weekLast && event.last >= weekFirst)
    .map((event) => {
      const from = Math.max(
        0,
        days.findIndex((day) => day.key >= event.first),
      )
      let to = days.findIndex((day) => day.key > event.last) - 1
      if (to < 0) to = event.last >= weekLast ? 6 : from
      return { event, from, to }
    })
    .sort(
      (a, b) =>
        (LANE_RANK[a.event.kind] ?? 5) - (LANE_RANK[b.event.kind] ?? 5) ||
        a.from - b.from ||
        b.to - b.from - (a.to - a.from),
    )

  const taken = []
  const bars = []
  const more = [0, 0, 0, 0, 0, 0, 0]
  for (const item of inWeek) {
    let lane = 0
    while ((taken[lane] ?? []).some((span) => span.from <= item.to && span.to >= item.from))
      lane += 1
    ;(taken[lane] ??= []).push(item)
    if (lane < lanes) {
      bars.push({
        ...item,
        lane,
        cutStart: item.event.first < days[item.from].key,
        cutEnd: item.event.last > days[item.to].key,
      })
    } else {
      for (let d = item.from; d <= item.to; d += 1) more[d] += 1
    }
  }

  const lectures = days.map(
    (day) =>
      events.filter(
        (event) => event.kind === 'lecture' && event.first === day.key && !event.details.cancelled,
      ).length,
  )
  return { bars, more, lectures }
}

/**
 * What a day is in the term: in its teaching weeks, a day an exam period
 * pauses the lectures, a day classes are off.
 */
export function dayShade(key, terms, events) {
  const teaching = terms.some(
    (term) =>
      term.classes_start_date &&
      term.classes_end_date &&
      term.classes_start_date <= key &&
      term.classes_end_date >= key,
  )
  const inTerm = terms.some((term) => term.start_date <= key && term.end_date >= key)
  const off = events.some(
    (event) =>
      event.kind === 'holiday' &&
      event.details.affects_classes !== false &&
      event.first <= key &&
      event.last >= key,
  )
  const exams = events.some(
    (event) => event.kind === 'exam_period' && event.first <= key && event.last >= key,
  )
  return { teaching, inTerm, off, exams }
}

/** Which teaching week of its term a day falls in, from the first day of classes. */
export function teachingWeek(key, term) {
  const start = fromYmd(term?.classes_start_date)
  const end = fromYmd(term?.classes_end_date)
  const day = fromYmd(key)
  if (!start || !end || !day || day < start || day > end) return null
  return Math.floor((day - start) / (7 * 86400000)) + 1
}

/* ---- Words ------------------------------------------------------------------------ */

export function sayDay(key, locale, options = { weekday: 'long', day: 'numeric', month: 'long' }) {
  const date = fromYmd(key)
  return date ? dateFormat(locale, options).format(date) : ''
}

export function sayMonth(key, locale) {
  const date = fromYmd(key)
  return date ? dateFormat(locale, { month: 'long', year: 'numeric' }).format(date) : ''
}

/** The weekday names, Saturday first. */
export function weekdayNames(locale, width = 'short') {
  const saturday = new Date(2026, 8, 26)
  return Array.from({ length: 7 }, (_, i) => {
    const date = new Date(saturday)
    date.setDate(saturday.getDate() + i)
    return dateFormat(locale, { weekday: width }).format(date)
  })
}

/** When an event is, in as few words as say it. */
export function sayWhen(event, locale) {
  if (event.timing === 'clock') return `${event.from}–${event.to}`
  if (event.timing === 'moment') {
    const format = dateFormat(locale, {
      day: 'numeric',
      month: 'short',
      hour: '2-digit',
      minute: '2-digit',
    })
    const start = new Date(event.starts_at)
    if (event.starts_at === event.ends_at) return format.format(start)
    return format.formatRange(start, new Date(event.ends_at))
  }
  const first = fromYmd(event.first)
  const last = fromYmd(event.last)
  const format = dateFormat(locale, { day: 'numeric', month: 'short' })
  return event.first === event.last ? format.format(first) : format.formatRange(first, last)
}

/**
 * The key for "N days" as Arabic counts them: two has its own word, and from
 * eleven the noun is singular. English uses the same words for all three.
 */
export function dayCountKey(key, count) {
  if (count === 2) return `${key}Two`
  if (count >= 11) return `${key}Many`
  return key
}

/** Whole days from one day to another (0 on the day itself). */
export function daysFrom(fromKey, toKey) {
  const from = fromYmd(fromKey)
  const to = fromYmd(toKey)
  if (!from || !to) return 0
  return Math.round((to - from) / 86400000)
}
