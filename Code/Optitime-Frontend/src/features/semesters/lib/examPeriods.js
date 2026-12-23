/**
 * A term's exam periods: midterms, practical exams, finals and make-ups, as
 * many as the term has. Each may pause teaching while it runs — a midterm
 * week with no lectures — or leave the lectures going, as practicals held in
 * the lab sessions do.
 *
 * The server keeps them on the semester and answers with them sorted by their
 * first day; "the exams" of the phases and the mark-entry window are the
 * finals'.
 */

import { daysBetween, toDay } from '@/features/semesters/lib/semesterCalendar'
import { addDays } from '@/lib/clock'

/** In the order a term usually meets them. */
export const EXAM_TYPES = ['midterm', 'practical', 'final', 'makeup']

export const EXAM_LOOK = {
  midterm: { icon: 'bi bi-hourglass-split', tone: '#6366f1' },
  practical: { icon: 'bi bi-pc-display-horizontal', tone: '#0891b2' },
  final: { icon: 'bi bi-pencil-square', tone: '#d97706' },
  makeup: { icon: 'bi bi-arrow-repeat', tone: '#db2777' },
}

/** Whether a period of each kind pauses teaching unless told otherwise (as on the server). */
const PAUSES_BY_DEFAULT = { midterm: false, practical: false, final: true, makeup: false }

/**
 * The names the server gives a period left unnamed. A period whose name is
 * still its kind's is shown with the name field empty, so changing its kind
 * changes its name too.
 */
export const DEFAULT_NAMES = {
  midterm: ['الامتحانات النصفية', 'Midterm exams'],
  practical: ['الامتحانات العملية', 'Practical exams'],
  final: ['الامتحانات النهائية', 'Final exams'],
  makeup: ['الامتحانات التكميلية', 'Make-up exams'],
}

export const MAX_EXAM_PERIODS = 12
export const MAX_PERIOD_NAME = 150

let serial = 0
/** A key for a row in the editor that has no id yet. */
function rowKey() {
  serial += 1
  return `xp-${Date.now().toString(36)}-${serial}`
}

function ymd(value) {
  const text = String(value ?? '')
  return /^\d{4}-\d{2}-\d{2}/.test(text) ? text.slice(0, 10) : ''
}

/** One period from the API. */
export function mapExamPeriod(apiRow) {
  const type = EXAM_TYPES.includes(apiRow?.type) ? apiRow.type : 'final'
  return {
    id: apiRow?.id ?? '',
    type,
    name_ar: apiRow?.name_ar ?? DEFAULT_NAMES[type][0],
    name_en: apiRow?.name_en ?? DEFAULT_NAMES[type][1],
    starts_on: ymd(apiRow?.starts_on),
    ends_on: ymd(apiRow?.ends_on),
    days: Number(apiRow?.days) || 0,
    suspends_classes: apiRow?.suspends_classes === true,
  }
}

/** A stored period as an editor row: its names blank while they are its kind's own. */
export function toDraftPeriod(period) {
  const [ar, en] = DEFAULT_NAMES[period.type] ?? ['', '']
  return {
    key: period.id || rowKey(),
    id: period.id || '',
    type: period.type,
    name_ar: period.name_ar === ar ? '' : period.name_ar,
    name_en: period.name_en === en ? '' : period.name_en,
    starts_on: period.starts_on,
    ends_on: period.ends_on,
    suspends_classes: period.suspends_classes === true,
  }
}

/** An editor row as the API takes it; unnamed periods are named by the server. */
export function examPeriodPayload(row) {
  return {
    ...(row.id ? { id: row.id } : {}),
    type: row.type,
    name_ar: String(row.name_ar ?? '').trim() || null,
    name_en: String(row.name_en ?? '').trim() || null,
    starts_on: ymd(row.starts_on),
    ends_on: ymd(row.ends_on),
    suspends_classes: row.suspends_classes === true,
  }
}

/** A period's name in the page's language. */
export function examPeriodName(period, locale) {
  const [ar, en] = DEFAULT_NAMES[period?.type] ?? ['', '']
  const name =
    locale === 'ar' ? period?.name_ar || period?.name_en : period?.name_en || period?.name_ar
  return String(name || (locale === 'ar' ? ar : en) || '').trim()
}

/** Days from its first to its last, both counted. */
export function periodDays(period) {
  return toDay(period?.starts_on) && toDay(period?.ends_on)
    ? Math.max(0, daysBetween(period.starts_on, period.ends_on) + 1)
    : 0
}

/**
 * Where a new period of `type` usually sits in a term, as days: a midterm
 * week in the middle of the teaching weeks (a second one two-thirds through),
 * the practicals in the last fortnight of teaching, the finals from the day
 * after teaching to the end of the term, and make-ups in the days after the
 * finals.
 *
 * @param {{ start_date, end_date, classes_start_date, classes_end_date }} term
 * @param {Array<{ type, starts_on, ends_on }>} existing
 */
function suggestPeriod(type, term, existing = []) {
  const start = term?.classes_start_date || term?.start_date
  const teachingEnd = term?.classes_end_date || term?.end_date
  const end = term?.end_date || teachingEnd
  if (!toDay(start) || !toDay(end) || !toDay(teachingEnd)) return { starts_on: '', ends_on: '' }
  const clamp = (day) => (day < start ? start : day > end ? end : day)
  const teachingDays = Math.max(1, daysBetween(start, teachingEnd) + 1)
  const sameKind = existing.filter((row) => row.type === type).length

  let from
  let to
  if (type === 'midterm') {
    const share = sameKind === 0 ? 0.5 : sameKind === 1 ? 0.7 : 0.3
    from = addDays(start, Math.floor(teachingDays * share) - 2)
    to = addDays(from, 4)
  } else if (type === 'practical') {
    from = addDays(teachingEnd, -13)
    to = teachingEnd
  } else if (type === 'final') {
    from = teachingEnd < end ? addDays(teachingEnd, 1) : addDays(end, -13)
    to = end
  } else {
    const finals = existing
      .filter((row) => row.type === 'final' && toDay(row.ends_on))
      .map((row) => row.ends_on)
      .sort()
    const after = finals.length ? addDays(finals[finals.length - 1], 1) : addDays(end, -4)
    from = after
    to = addDays(after, 4)
  }
  from = clamp(from)
  to = clamp(to)
  if (to < from) to = from

  // Another of its kind on those days: the new one follows the last of them.
  const kin = existing.filter(
    (row) => row.type === type && toDay(row.starts_on) && toDay(row.ends_on),
  )
  if (kin.some((row) => from <= row.ends_on && to >= row.starts_on)) {
    const length = daysBetween(from, to)
    const after = addDays(
      kin
        .map((row) => row.ends_on)
        .sort()
        .at(-1),
      1,
    )
    from = clamp(after)
    to = clamp(addDays(from, length))
  }
  return { starts_on: from, ends_on: to }
}

/** A new editor row of `type`, placed in the term and pausing teaching as its kind usually does. */
export function newDraftPeriod(type, term, existing = []) {
  return {
    key: rowKey(),
    id: '',
    type,
    name_ar: '',
    name_en: '',
    ...suggestPeriod(type, term, existing),
    suspends_classes: PAUSES_BY_DEFAULT[type] ?? false,
  }
}

/**
 * The periods a new term of this kind is suggested: a midterm, the
 * practicals, the finals.
 */
export function suggestPeriods(term) {
  const rows = []
  for (const type of ['midterm', 'practical', 'final']) {
    rows.push(newDraftPeriod(type, term, rows))
  }
  return rows.filter((row) => row.starts_on && row.ends_on)
}

/**
 * What is wrong with each period, as i18n reasons keyed by row and field:
 * { 2: { ends_on: 'endBeforeStart' } }. Mirrors the server's checks.
 */
export function examPeriodProblems(rows, { start, end, classesStart }) {
  const problems = {}
  const put = (index, field, reason) => {
    problems[index] = { ...(problems[index] ?? {}), [field]: reason }
  }
  rows.forEach((row, index) => {
    if (!toDay(row.starts_on)) put(index, 'starts_on', 'dateRequired')
    if (!toDay(row.ends_on)) put(index, 'ends_on', 'dateRequired')
    for (const field of ['name_ar', 'name_en']) {
      if (String(row[field] ?? '').trim().length > MAX_PERIOD_NAME) put(index, field, 'nameLength')
    }
    if (problems[index]?.starts_on || problems[index]?.ends_on) return
    if (row.ends_on < row.starts_on) put(index, 'ends_on', 'endBeforeStart')
    else if (toDay(start) && row.starts_on < start) put(index, 'starts_on', 'examsOutside')
    else if (toDay(end) && row.ends_on > end) put(index, 'ends_on', 'examsOutside')
    else if (toDay(classesStart) && row.starts_on < classesStart) {
      put(index, 'starts_on', 'examsBeforeClasses')
    } else {
      const clash = rows
        .slice(0, index)
        .some(
          (other) =>
            other.type === row.type &&
            toDay(other.starts_on) &&
            toDay(other.ends_on) &&
            other.ends_on >= other.starts_on &&
            row.starts_on <= other.ends_on &&
            row.ends_on >= other.starts_on,
        )
      if (clash) put(index, 'starts_on', 'examsOverlap')
    }
  })
  return problems
}
