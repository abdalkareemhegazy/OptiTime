/**
 * What the settings add up to: the shape of the teaching week, and whether the
 * week can hold the teaching that has been planned into it.
 *
 * The constraints page used to show the numbers as bare fields, so nothing said
 * that a lunch break costs the week five teaching hours, or that the week
 * offers 245 teaching hours while the offered courses need 460.
 *
 * Everything here counts time, not places. A lecture is as long as its course
 * needs it to be, so "how many lectures fit in a day" has no answer any more —
 * what a day holds is hours.
 */

import { LIMITS } from '@/features/constraints/lib/constraintCatalogue'

export function toMinutes(value) {
  const match = /^(\d{1,2}):(\d{2})$/.exec(String(value ?? '').trim())
  if (!match) return NaN
  const hours = Number(match[1])
  const minutes = Number(match[2])
  if (hours > 23 || minutes > 59) return NaN
  return hours * 60 + minutes
}

export function toTime(minutes) {
  const safe = Math.max(0, Math.round(minutes))
  return `${String(Math.floor(safe / 60)).padStart(2, '0')}:${String(safe % 60).padStart(2, '0')}`
}

function overlaps(startA, endA, startB, endB) {
  return startA < endB && endA > startB
}

/**
 * The times of one day a lecture may start at, and which of them a break closes.
 *
 * The day is no longer cut into lectures of one fixed length. It is cut into
 * steps — every `step_minutes` — and a lecture starts on one of them and runs
 * for its own length, so a two-hour lecture at 08:00 is followed by a
 * three-hour one at 10:00 with nothing wasted in between.
 */
export function buildDaySlots({ dayStart, dayEnd, stepMinutes, breaks = [] }) {
  const from = toMinutes(dayStart)
  const to = toMinutes(dayEnd)
  const step = Number(stepMinutes)
  if (!Number.isFinite(from) || !Number.isFinite(to) || !(step > 0) || to - from < step) return []

  const closed = closedTimes(breaks)

  const slots = []
  for (let start = from; start + step <= to; start += step) {
    const end = start + step
    slots.push({
      start: toTime(start),
      end: toTime(end),
      blocked: closed.some(([breakStart, breakEnd]) => overlaps(start, end, breakStart, breakEnd)),
      startMinutes: start,
      endMinutes: end,
      onTheHour: start % 60 === 0,
    })
  }
  return slots
}

/** The breaks that are switched on, as stretches of minutes. */
function closedTimes(breaks) {
  return (breaks ?? [])
    .filter((item) => item?.enabled)
    .map((item) => [toMinutes(item.start), toMinutes(item.end)])
    .filter(([start, end]) => Number.isFinite(start) && Number.isFinite(end) && end > start)
}

/** The stretches of a day nothing closes: from the first hour to the last, minus breaks. */
export function openStretches({ dayStart, dayEnd, breaks = [] }) {
  const from = toMinutes(dayStart)
  const to = toMinutes(dayEnd)
  if (!Number.isFinite(from) || !Number.isFinite(to) || to <= from) return []

  const closed = closedTimes(breaks)
    .filter(([start, end]) => end > from && start < to)
    .sort((a, b) => a[0] - b[0])

  const open = []
  let cursor = from
  for (const [start, end] of closed) {
    if (start > cursor) open.push([cursor, Math.min(start, to)])
    cursor = Math.max(cursor, end)
  }
  if (cursor < to) open.push([cursor, to])

  return open.filter(([start, end]) => end > start)
}

/** Minutes as hours, to one place: 450 reads as 7.5, not 7.5000000001. */
function asHours(minutes) {
  return Math.round((minutes / 60) * 10) / 10
}

/**
 * The week those settings make, once the study days are taken into account.
 *
 * What a day offers is teaching hours — the window less whatever the breaks
 * close. It used to be a count of lectures, worked out by dividing the day by
 * one standard length; there is no standard length now, and a day of four
 * three-hour lectures is the same day as one of twelve single hours.
 */
export function weekShape(draft) {
  const slots = buildDaySlots({
    dayStart: draft.day_start,
    dayEnd: draft.day_end,
    stepMinutes: draft.step_minutes,
    breaks: draft.break_times,
  })
  const days = draft.study_days.filter((day) => day.enabled)

  const stretches = openStretches({
    dayStart: draft.day_start,
    dayEnd: draft.day_end,
    breaks: draft.break_times,
  })
  const openMinutesPerDay = stretches.reduce((sum, [start, end]) => sum + (end - start), 0)
  const teachingMinutes = openMinutesPerDay * days.length

  // The longest single lecture this day could ever hold: anything longer has
  // to be split before it can be placed at all.
  const longestLectureMinutes = stretches.reduce(
    (best, [start, end]) => Math.max(best, end - start),
    0,
  )

  return {
    slots,
    stretches,
    days: days.map((day) => day.value),
    dayCount: days.length,
    /** Times of day a lecture may start at, and how many a break closes. */
    startsPerDay: slots.length,
    blockedStarts: slots.filter((item) => item.blocked).length,
    openMinutesPerDay,
    teachingMinutes,
    teachingHoursPerDay: asHours(openMinutesPerDay),
    teachingHoursPerWeek: asHours(teachingMinutes),
    longestLectureMinutes,
    /** Lectures one instructor may hold in a week, whatever their lengths. */
    lecturesPerInstructorPerWeek: Math.max(0, Number(draft.max_daily_lectures) || 0) * days.length,
  }
}

/**
 * Whether the week can hold what has been planned into it.
 *
 * hours  — the teaching hours every room in service offers over the week
 * needed — the teaching hours the offered courses add up to
 *
 * Both sides are hours. Comparing lectures to lectures was the old mistake:
 * a three-hour course counted as one lecture against a slot that held one.
 */
export function weekCapacity(shape, { rooms = 0, neededHours = 0 } = {}) {
  const hours = asHours(shape.teachingMinutes * Math.max(0, rooms))
  return {
    hours,
    needed: neededHours,
    rooms,
    // Below one there is not enough room in the week, whatever the solver does.
    ratio: hours > 0 ? neededHours / hours : 0,
    short: neededHours > hours,
  }
}

/**
 * Everything wrong with the draft, keyed by field, mirroring the server so a
 * save is never sent only to come back refused.
 */
export function settingsIssues(draft) {
  const issues = {}
  const from = toMinutes(draft.day_start)
  const to = toMinutes(draft.day_end)
  const step = Number(draft.step_minutes)

  if (!Number.isFinite(from)) issues.day_start = 'dayStartInvalid'
  if (!Number.isFinite(to)) issues.day_end = 'dayEndInvalid'
  if (Number.isFinite(from) && Number.isFinite(to)) {
    if (to <= from) issues.day_end = 'dayEndBeforeStart'
    // A day with no room for a single start time holds nothing at all.
    else if (Number.isFinite(step) && to - from < step) issues.day_end = 'dayTooShort'
  }

  if (!LIMITS.stepMinutes.values.includes(Number(draft.step_minutes))) {
    issues.step_minutes = 'stepRange'
  }
  const gap = Number(draft.gap_minutes)
  if (!(gap >= LIMITS.gapMinutes.min && gap <= LIMITS.gapMinutes.max))
    issues.gap_minutes = 'gapRange'
  const daily = Number(draft.max_daily_lectures)
  if (!(daily >= LIMITS.maxDailyLectures.min && daily <= LIMITS.maxDailyLectures.max)) {
    issues.max_daily_lectures = 'dailyRange'
  }
  const capacity = Number(draft.capacity_threshold)
  if (!(capacity >= LIMITS.capacityThreshold.min && capacity <= LIMITS.capacityThreshold.max)) {
    issues.capacity_threshold = 'capacityRange'
  }

  if (!draft.study_days.some((day) => day.enabled)) issues.study_days = 'noStudyDay'

  const breaks = breakIssues(draft)
  if (Object.keys(breaks).length) issues.break_times = 'breakProblem'

  return { ...issues, breaks }
}

/** Per-break problems, keyed by the break's key. */
export function breakIssues(draft) {
  const found = {}
  const dayFrom = toMinutes(draft.day_start)
  const dayTo = toMinutes(draft.day_end)
  const placed = []

  for (const item of draft.break_times) {
    const start = toMinutes(item.start)
    const end = toMinutes(item.end)
    if (!Number.isFinite(start) || !Number.isFinite(end) || end <= start) {
      found[item.key] = 'backwards'
      continue
    }
    if (!item.enabled) continue
    if (Number.isFinite(dayFrom) && Number.isFinite(dayTo) && (start < dayFrom || end > dayTo)) {
      found[item.key] = 'outsideDay'
      continue
    }
    const clash = placed.find(([otherStart, otherEnd]) =>
      overlaps(start, end, otherStart, otherEnd),
    )
    if (clash) {
      found[item.key] = 'overlap'
      continue
    }
    placed.push([start, end])
  }

  return found
}

/** A key for a break the user adds, unique within the draft. */
export function nextBreakKey(draft) {
  const taken = new Set(draft.break_times.map((item) => item.key))
  for (let index = 1; index < 100; index += 1) {
    const key = `break_${index}`
    if (!taken.has(key)) return key
  }
  return `break_${Date.now()}`
}
