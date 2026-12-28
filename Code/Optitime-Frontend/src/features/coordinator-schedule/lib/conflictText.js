/**
 * The words for a conflict, for a way to mend it and for the quality's rules
 * (Phase 6, step 8), the same on the board and on the versions page. The
 * server says what a conflict is about by ids and numbers; each page knows
 * the names behind the ids, and passes them in a small reader (`names`).
 */

import { dayName, durationLabel } from '@/features/coordinator-schedule/lib/scheduleBoard'
import { numberFormat } from '@/lib/formats'
import { toTime } from '@/lib/clock'

const KEY = 'pages.timetableStudio'

/** The types in the order they are listed: hard first, the ones most often met first. */
export const CONFLICT_ORDER = [
  'room_double_booked',
  'instructor_double_booked',
  'section_double_booked',
  'instructor_unavailable',
  'room_taken_elsewhere',
  'room_capacity_exceeded',
  'room_too_full',
  'room_type_mismatch',
  'room_out_of_service',
  'outside_hours',
  'turnaround_too_short',
  'daily_hours_exceeded',
  'instructor_overload',
  'missing_room',
  'rule_breached',
  'preference_violated',
  'cohort_clash',
  'gap_too_long',
  'consecutive_hours_exceeded',
  'rule_wish_broken',
]

export const CONFLICT_ICONS = {
  room_double_booked: 'bi bi-door-open',
  instructor_double_booked: 'bi bi-person-video3',
  section_double_booked: 'bi bi-people',
  instructor_unavailable: 'bi bi-calendar-x',
  room_taken_elsewhere: 'bi bi-building',
  room_capacity_exceeded: 'bi bi-person-arms-up',
  room_too_full: 'bi bi-speedometer2',
  room_type_mismatch: 'bi bi-pc-display',
  room_out_of_service: 'bi bi-cone-striped',
  outside_hours: 'bi bi-clock-history',
  turnaround_too_short: 'bi bi-hourglass-split',
  daily_hours_exceeded: 'bi bi-calendar-day',
  instructor_overload: 'bi bi-briefcase',
  missing_room: 'bi bi-question-octagon',
  rule_breached: 'bi bi-journal-x',
  preference_violated: 'bi bi-heart',
  cohort_clash: 'bi bi-diagram-2',
  gap_too_long: 'bi bi-hourglass',
  consecutive_hours_exceeded: 'bi bi-collection',
  rule_wish_broken: 'bi bi-journal-check',
}

export const SUGGESTION_ICONS = {
  room: 'bi bi-door-open',
  move: 'bi bi-arrows-move',
  swap: 'bi bi-arrow-left-right',
}

const LRI = String.fromCharCode(0x2066)
const PDI = String.fromCharCode(0x2069)

/** «08:00–10:00», kept in that order inside Arabic text. */
function timeRange(start, end) {
  return start && end ? `${LRI}${start}–${end}${PDI}` : start ? `${LRI}${start}${PDI}` : ''
}

/** «+1.4», «−0.6»: a change in the score, signed. */
function signed(value, locale) {
  const number = Number(value) || 0
  const text = numberFormat(locale, { maximumFractionDigits: 1 }).format(Math.abs(number))
  return `${number > 0 ? '+' : number < 0 ? '−' : '±'}${text}`
}

/**
 * What the sentence about a conflict says.
 *
 * @param {object} conflict { type, details, lectures: ids }
 * @param {object} names
 * @param {(key: string, params?: object) => string} names.t
 * @param {string} names.locale
 * @param {(id: string) => string} names.lecture  a lecture's short name (its course and section)
 * @param {(id: string) => string} names.room
 * @param {(id: string) => string} names.teacher
 * @param {(key: string) => string} names.rule  a scoped rule's name
 */
export function conflictSentence(conflict, names) {
  const { t, locale } = names
  const details = conflict?.details ?? {}
  const lectures = (conflict?.lectures ?? []).map((item) => `${item?.id ?? item}`)
  const [first = '', second = ''] = lectures.map((id) => names.lecture(id))
  const params = {
    first,
    second,
    course: first,
    room: details.room_id ? names.room(`${details.room_id}`) : '',
    teacher: details.teacher_id ? names.teacher(`${details.teacher_id}`) : '',
    day: details.day ? dayName(details.day, locale) : '',
    time: timeRange(details.start, details.end),
    enrollment: details.enrollment ?? '',
    capacity: details.capacity ?? '',
    threshold: percent(details.threshold, locale),
    percent:
      details.capacity > 0
        ? percent(details.enrollment / details.capacity, locale)
        : percent(0, locale),
    count: details.count ?? lectures.length,
    limit: details.limit ?? '',
    load: durationLabel(details.minutes ?? 0, t),
    cap: durationLabel(details.limit_minutes ?? 0, t),
    gap: durationLabel(details.gap ?? 0, t),
    needed: durationLabel(details.needed ?? 0, t),
    got: durationLabel(Math.max(0, details.got ?? 0), t),
    rule: details.rule ? names.rule(`${details.rule}`) : '',
  }
  const type = conflict?.type ?? ''
  const variant =
    type === 'preference_violated' && details.reason === 'closed' ? 'preference_closed' : type
  return t(`${KEY}.conflicts.sentences.${variant}`, params)
}

function percent(share, locale) {
  const value = Number(share) || 0
  return numberFormat(locale, { style: 'percent', maximumFractionDigits: 0 }).format(value)
}

/**
 * What a way to mend a conflict says: a title, where each lecture goes, and
 * what it does.
 *
 * @param {object} suggestion { kind, moves: [{ lecture, day, start, end, room_id, from }], mends, soft_added, quality_delta }
 * @param {object} names as for `conflictSentence`, with `capacity(roomId)` too
 * @returns {{ title: string, detail: string, effects: Array<{ key: string, text: string, tone: string }> }}
 */
export function suggestionText(suggestion, names) {
  const { t, locale } = names
  const [move, other] = suggestion?.moves ?? []
  const where = (step) => `${dayName(step.day, locale)} ${timeRange(step.start, step.end)}`
  let title = ''
  let detail = ''
  if (suggestion?.kind === 'room' && move) {
    title = t(`${KEY}.conflicts.fixes.room`, { room: names.room(move.room_id) })
    const seats = names.capacity?.(move.room_id)
    detail = seats ? t(`${KEY}.conflicts.fixes.seats`, { count: seats }) : ''
  } else if (suggestion?.kind === 'swap' && move && other) {
    title = t(`${KEY}.conflicts.fixes.swap`, {
      course: names.lecture(move.lecture),
      other: names.lecture(other.lecture),
    })
    detail = t(`${KEY}.conflicts.fixes.swapDetail`, {
      course: names.lecture(move.lecture),
      where: where(move),
      other: names.lecture(other.lecture),
      otherWhere: where(other),
    })
  } else if (move) {
    title = t(`${KEY}.conflicts.fixes.move`, {
      course: names.lecture(move.lecture),
      where: where(move),
    })
    detail =
      move.room_id !== move.from?.room_id
        ? t(`${KEY}.conflicts.fixes.inRoom`, { room: names.room(move.room_id) })
        : t(`${KEY}.conflicts.fixes.sameRoom`)
  }

  const effects = []
  const mends = Number(suggestion?.mends) || 0
  effects.push({
    key: 'mends',
    tone: 'good',
    text:
      mends > 1
        ? t(`${KEY}.conflicts.fixes.mendsMore`, { count: mends })
        : t(`${KEY}.conflicts.fixes.mends`),
  })
  if (suggestion?.quality_delta !== null && suggestion?.quality_delta !== undefined) {
    const delta = Number(suggestion.quality_delta)
    effects.push({
      key: 'quality',
      tone: delta > 0 ? 'good' : delta < 0 ? 'warning' : 'neutral',
      text: t(`${KEY}.conflicts.fixes.quality`, { delta: signed(delta, locale) }),
    })
  }
  if (Number(suggestion?.soft_added) > 0) {
    effects.push({
      key: 'soft',
      tone: 'warning',
      text: t(`${KEY}.conflicts.fixes.softAdded`, { count: suggestion.soft_added }),
    })
  }
  return { title, detail, effects }
}

/**
 * The figures behind one rule's score, in a line.
 *
 * @param {object} rule { key, figures, units, enabled, counts }
 * @param {object} names as for `conflictSentence`
 */
export function ruleFigures(rule, names) {
  const { t, locale } = names
  const f = rule?.figures ?? {}
  const number = (value, digits = 1) =>
    numberFormat(locale, { maximumFractionDigits: digits }).format(Number(value) || 0)
  switch (rule?.key) {
    case 'instructor_preferences':
      return t(`${KEY}.quality.figures.instructor_preferences`, {
        outside: number(f.outside, 0),
        closed: number(f.closed, 0),
        afternoon: number(f.afternoon, 0),
      })
    case 'student_gaps':
      return t(`${KEY}.quality.figures.student_gaps`, {
        clashes: number(f.clashes, 0),
        long: number(f.long, 0),
        average: durationLabel(f.average_gap ?? 0, t),
      })
    case 'load_balance':
      return t(`${KEY}.quality.figures.load_balance`, {
        mean: number(f.mean),
        spread: number(f.spread),
      })
    case 'avoid_back_to_back':
      return t(`${KEY}.quality.figures.avoid_back_to_back`, {
        touching: number(f.touching, 0),
        runs: number(f.runs, 0),
      })
    case 'morning_preference':
      return t(`${KEY}.quality.figures.morning_preference`, {
        share: percent(rule.units ? f.before_noon / rule.units : 0, locale),
        start: `${LRI}${toTime(f.average_start)}${PDI}`,
      })
    case 'spread_over_day':
      return f.busiest
        ? t(`${KEY}.quality.figures.spread_over_day`, {
            day: dayName(f.busiest.day, locale),
            start: `${LRI}${toTime(f.busiest.start)}${PDI}`,
            count: number(f.busiest.count, 0),
            average: number(f.average),
          })
        : ''
    case 'department_proximity':
      return t(`${KEY}.quality.figures.department_proximity`, { tight: number(f.tight, 0) })
    case 'max_daily_lectures':
      return t(`${KEY}.quality.figures.max_daily_lectures`, {
        over: number(f.over, 0),
        limit: number(f.limit, 0),
      })
    default:
      return ''
  }
}

/** A score's word: how a reader should take it. */
export function qualityTone(score) {
  if (score === null || score === undefined) return 'neutral'
  if (score >= 85) return 'good'
  if (score >= 65) return 'warning'
  return 'critical'
}
