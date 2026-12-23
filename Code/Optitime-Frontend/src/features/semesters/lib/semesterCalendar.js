/**
 * The academic calendar, as this page reasons about it.
 *
 * Semesters sit inside academic years. One semester at a time is the current
 * one: course offerings, the timetable board, teaching loads and the weekly
 * screens all read "the current semester", so a second one switched on would
 * leave them disagreeing about which term they are in. Each semester is in one
 * of seven phases, moved one at a time. And a semester holds its offerings, its
 * timetables, every lecture in them and the marks on those lectures, all of
 * which the database deletes along with it — so each row leads with what
 * stands inside it.
 */

import { SEMESTER_STATUSES, statusIndex } from '@/lib/semesters'
import { suggestPeriods, toDraftPeriod } from '@/features/semesters/lib/examPeriods'
import { localName, text } from '@/lib/names'
import { addDays } from '@/lib/clock'

/** Codes are identifiers; the server trims them and keeps up to 50 characters. */
export const CODE_PATTERN = /^.{1,50}$/u
export const MAX_NAME_LENGTH = 150
/** A term longer than two years is a typing slip, as on the server. */
export const MAX_DAYS = 730
/** "2026/2027": two years, the second right after the first. */
const YEAR_CODE_PATTERN = /^(\d{4})\/(\d{4})$/
const DAY_MS = 86400000

/** 'YYYY-MM-DD' → a UTC midnight date, so day arithmetic never drifts by a timezone. */
export function toDay(value) {
  const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(text(value))
  if (!match) return null
  const date = new Date(Date.UTC(Number(match[1]), Number(match[2]) - 1, Number(match[3])))
  return Number.isNaN(date.getTime()) ? null : date
}

export function daysBetween(from, to) {
  const start = toDay(from)
  const end = toDay(to)
  if (!start || !end) return 0
  return Math.round((end.getTime() - start.getTime()) / DAY_MS)
}

/** Teaching weeks between two days, both counted: a part week is a week (as on the server). */
export function weeksBetween(from, to) {
  if (!toDay(from) || !toDay(to)) return 0
  const days = daysBetween(from, to) + 1
  return days > 0 ? Math.ceil(days / 7) : 0
}

/**
 * Where a term sits against today: still to come, running, or over. A row with
 * no dates at all is "undated" and cannot be placed on the calendar.
 */
export function phaseOf({ start, end, today }) {
  const from = toDay(start)
  const to = toDay(end)
  const now = toDay(today)
  if (!from || !to || !now) return 'undated'
  if (now.getTime() < from.getTime()) return 'upcoming'
  if (now.getTime() > to.getTime()) return 'finished'
  return 'running'
}

/** "2026-2027", "2026 / 27" → "2026/2027"; '' when it names no two consecutive years. */
export function normalizeYearCode(value) {
  const match = /^\s*(\d{4})\s*[/\-–_ ]\s*(\d{2}|\d{4})\s*$/u.exec(text(value))
  if (!match) return ''
  const first = Number(match[1])
  const second = match[2].length === 2 ? Number(match[1].slice(0, 2) + match[2]) : Number(match[2])
  return second === first + 1 ? `${first}/${second}` : ''
}

/** Everything the register, a term's details and the delete question show. */
export function decorateSemester(row, { today, codeById = new Map(), locale = 'ar' } = {}) {
  const start = text(row?.start_date).slice(0, 10)
  const end = text(row?.end_date).slice(0, 10)
  const isCurrent = row?.is_active === true
  const phase = phaseOf({ start, end, today })

  // Inclusive of both end days: a term that starts and ends today lasts a day.
  const days = start && end ? daysBetween(start, end) + 1 : 0
  const elapsed =
    phase === 'finished' ? days : phase === 'running' ? daysBetween(start, today) + 1 : 0
  const remaining = Math.max(0, days - elapsed)

  const offerings = Number(row?.offerings_count) || 0
  const plans = Number(row?.plans_count) || 0
  const lectures = Number(row?.lectures_count) || 0
  const jobs = Number(row?.jobs_count) || 0
  const overlaps = Array.isArray(row?.overlaps) ? row.overlaps : []
  const status = SEMESTER_STATUSES.includes(row?.status) ? row.status : 'planning'

  const hasContent = offerings + plans + lectures + jobs > 0
  const examPeriods = Array.isArray(row?.exam_periods) ? row.exam_periods : []
  const periodOf = (id) => (id && examPeriods.find((period) => period.id === id)) || null

  return {
    id: row?.id ?? '',
    row,
    code: text(row?.code),
    name: localName(row, locale),
    nameAr: text(row?.name_ar),
    nameEn: text(row?.name_en),
    type: text(row?.type),
    yearId: row?.academic_year_id ?? '',
    academicYear: text(row?.academic_year),
    start,
    end,
    classesStart: text(row?.classes_start_date),
    classesEnd: text(row?.classes_end_date),
    // The finals' first and last day, which the exams phase follows.
    examsStart: text(row?.exams_start_date),
    examsEnd: text(row?.exams_end_date),
    // Every exam period, earliest first.
    examPeriods,
    weeksCount: row?.weeks_count ?? null,
    isCurrent,
    phase,
    // The badge a card wears: being the current term outranks where it sits.
    state: isCurrent ? 'current' : phase,
    status,
    statusIndex: statusIndex(status),
    closed: status === 'closed',
    // In its exams phase, the period it is sitting.
    sitting: status === 'exams' ? periodOf(row?.exam_period_id) : null,
    due: row?.due ?? null,
    duePeriod: periodOf(row?.due_period_id),
    windows: Array.isArray(row?.windows) ? row.windows : [],
    lostTeachingDays: Number(row?.lost_teaching_days) || 0,
    // …and the ones an exam period pauses teaching on.
    examPauseDays: Number(row?.exam_pause_days) || 0,
    days,
    remaining,

    offerings,
    activeOfferings: Number(row?.active_offerings_count) || 0,
    plans,
    publishedPlans: Number(row?.published_plans_count) || 0,
    lectures,
    graded: Number(row?.graded_count) || 0,
    hasContent,

    overlaps,
    overlapCodes: overlaps.map((id) => codeById.get(id)).filter(Boolean),
    // Worth saying out loud: the term everything is planned in is already over,
    // or has not started, or nothing has been offered in it yet.
    currentEnded: isCurrent && phase === 'finished',
    currentNotStarted: isCurrent && phase === 'upcoming',
    currentEmpty: isCurrent && offerings === 0,
  }
}

/* ---- Suggestions for a new year or semester ------------------------------------------------ */

/** The year after the latest one, 1 September to 31 August; this year's if there are none. */
export function suggestYear(years, today) {
  const latest = [...years].sort((a, b) => b.code.localeCompare(a.code))[0]
  let first
  if (latest && YEAR_CODE_PATTERN.test(latest.code)) {
    first = Number(latest.code.slice(0, 4)) + 1
  } else {
    const now = toDay(today) ?? new Date()
    first = now.getUTCMonth() >= 8 ? now.getUTCFullYear() : now.getUTCFullYear() - 1
  }
  // Begins the day after the latest year ends, when that is later than 1 September.
  const september = `${first}-09-01`
  const after = latest ? addDays(latest.ends_on, 1) : ''
  return {
    code: `${first}/${first + 1}`,
    starts_on: after && after > september ? after : september,
    ends_on: `${first + 1}-08-31`,
  }
}

const NAMES_AR = { fall: 'الفصل الأول', spring: 'الفصل الثاني', summer: 'الفصل الصيفي' }
const NAMES_EN = { fall: 'Fall', spring: 'Spring', summer: 'Summer' }
/** Teaching weeks a term of each kind usually has, and the weeks of finals after them. */
const LENGTHS = { fall: [16, 2], spring: [16, 2], summer: [7, 1] }

/**
 * A new semester of `type` in `year`: the day after the year's last semester
 * ends (or the year's first day), so many teaching weeks, then the finals, all
 * inside the year; with its code, both names, and its exam periods — a
 * midterm, the practicals, the finals.
 */
export function suggestSemester({ year, type, semesters = [] }) {
  if (!year) return null
  const inYear = semesters
    .filter((row) => row.academic_year_id === year.id)
    .sort((a, b) => b.end_date.localeCompare(a.end_date))
  const after = inYear[0] ? addDays(inYear[0].end_date, 1) : ''
  let start = after && after > year.starts_on ? after : year.starts_on
  if (start > year.ends_on) start = year.starts_on

  const [teaching, exams] = LENGTHS[type] ?? LENGTHS.fall
  const clamp = (day) => (day > year.ends_on ? year.ends_on : day)
  const classesEnd = clamp(addDays(start, teaching * 7 - 1))
  const examsStart = clamp(addDays(classesEnd, 1))
  const end = clamp(addDays(examsStart, exams * 7 - 1))
  const calendarYear = start.slice(0, 4)
  const term = {
    start_date: start,
    end_date: end,
    classes_start_date: start,
    classes_end_date: classesEnd,
  }

  return {
    type,
    code: `${calendarYear}-${type.toUpperCase()}`,
    name_ar: `${NAMES_AR[type] ?? NAMES_AR.fall} ${year.code}`,
    name_en: `${NAMES_EN[type] ?? NAMES_EN.fall} ${calendarYear}`,
    ...term,
    exam_periods: suggestPeriods(term),
  }
}

/** A semester's stored periods as editor rows. */
export function draftPeriodsOf(row) {
  return (Array.isArray(row?.exam_periods) ? row.exam_periods : []).map(toDraftPeriod)
}

/** The first kind of term the year does not have yet: fall, then spring, then summer. */
export function nextTypeFor(year, semesters = []) {
  const taken = new Set(
    semesters.filter((row) => row.academic_year_id === year?.id).map((row) => row.type),
  )
  return ['fall', 'spring', 'summer'].find((type) => !taken.has(type)) ?? 'fall'
}
