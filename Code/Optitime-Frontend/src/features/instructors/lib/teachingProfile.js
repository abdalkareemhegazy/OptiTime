/**
 * The teaching profile (Phase 6, step 1) as the screens reason about it: a
 * draft of what whoever keeps it may change, checked before it is sent; the
 * courses a teacher can teach as a list edited in place; office hours,
 * checked for order and overlap; and the API's refusals matched back to the
 * fields and rows they are about. The backend answers in English only, so its
 * text is never shown: codes and fields are translated instead.
 */

import { degreeRow, highestOf } from '@/features/instructors/lib/teacherDegrees'
import { text } from '@/lib/names'

export const KEY = 'pages.teachingProfile'

/** Nobody teaches more than this in a week: the server's limit. */
const MAX_WEEKLY_HOURS = 60

/**
 * How an instructor's booked hours sit against the hours they accept.
 *
 * over    — already past the maximum: the generator cannot place them
 * tight   — at or near the maximum, with little room for another section
 * ok      — inside the range they agreed to
 * under   — below the minimum they expect to teach
 * free    — holding nothing yet
 */
function loadStateOf({ plannedHours, minHours, maxHours, plannedSections }) {
  if (maxHours > 0 && plannedHours > maxHours) return 'over'
  if (!plannedSections) return 'free'
  if (maxHours > 0 && plannedHours >= maxHours * 0.9) return 'tight'
  if (minHours > 0 && plannedHours < minHours) return 'under'
  return 'ok'
}

/** How much a teacher would like a course: 1 rather not … 5 first choice. */
export const PREFERENCE_LEVELS = [1, 2, 3, 4, 5]
export const PREFERENCE_DEFAULT = 3

export const COMPONENTS = ['theory', 'lab']
export const SLOT_MODES = ['in_person', 'online']

export const LIMITS = {
  specialization: 200,
  officeLocation: 150,
  note: 120,
  officeSlots: 12,
}

const TIME = /^([01]\d|2[0-3]):[0-5]\d$/

/* ---- Office hours ------------------------------------------------------------------ */

let slotSeed = 0

/** A slot as the editors hold it: keyed, so a row keeps its focus while others move. */
function slotFrom(slot = {}) {
  slotSeed += 1
  return {
    key: `slot-${slotSeed}`,
    day: text(slot.day) || 'sun',
    start: text(slot.start).slice(0, 5) || '10:00',
    end: text(slot.end).slice(0, 5) || '11:00',
    mode: slot.mode === 'online' ? 'online' : 'in_person',
    note: text(slot.note),
  }
}

/** The next slot: the same hours as the last, on the next day that has none yet. */
export function nextSlot(slots, days) {
  const last = slots[slots.length - 1]
  if (!last) return slotFrom({ day: days.includes('sun') ? 'sun' : days[0] })
  const taken = new Set(slots.map((slot) => slot.day))
  const from = Math.max(0, days.indexOf(last.day))
  const day =
    [...days.slice(from + 1), ...days.slice(0, from + 1)].find((item) => !taken.has(item)) ??
    last.day
  return slotFrom({ day, start: last.start, end: last.end, mode: last.mode })
}

function slotsPayload(slots) {
  return slots.map(({ day, start, end, mode, note }) => ({
    day,
    start,
    end,
    mode,
    note: text(note) || null,
  }))
}

/**
 * What is wrong with each slot, by its place in the list: a time that is not
 * one, an end at or before the start, or two on one day that overlap.
 *
 * @returns {Record<number, { start?: string, end?: string, note?: string }>}
 */
function slotProblems(slots) {
  const problems = {}
  const byDay = {}
  slots.forEach((slot, index) => {
    if (!TIME.test(slot.start)) {
      problems[index] = { start: 'time' }
      return
    }
    if (!TIME.test(slot.end)) {
      problems[index] = { end: 'time' }
      return
    }
    if (slot.end <= slot.start) {
      problems[index] = { end: 'beforeStart' }
      return
    }
    if ((byDay[slot.day] ?? []).some(([start, end]) => slot.start < end && start < slot.end)) {
      problems[index] = { start: 'overlaps' }
    }
    ;(byDay[slot.day] ??= []).push([slot.start, slot.end])
    if (!problems[index] && text(slot.note).length > LIMITS.note) {
      problems[index] = { note: 'tooLong' }
    }
  })
  return problems
}

/** Minutes a week the slots add up to, for the summary under the list. */
export function slotMinutes(slots) {
  const minutes = (time) => {
    const [h, m] = String(time).split(':').map(Number)
    return h * 60 + m
  }
  return slots.reduce((total, slot) => {
    if (!TIME.test(slot.start) || !TIME.test(slot.end)) return total
    return total + Math.max(0, minutes(slot.end) - minutes(slot.start))
  }, 0)
}

/* ---- The profile ----------------------------------------------------------------------- */

/** What whoever keeps the profile may change, as the form holds it. */
export function profileDraft(profile = {}) {
  return {
    academic_rank: profile.academic_rank ?? '',
    highest_degree: profile.highest_degree ?? '',
    degrees: (profile.degrees ?? []).map(degreeRow),
    specialization_id: profile.specialization?.id ?? '',
    specialization_ar: profile.specialization_ar ?? '',
    specialization_en: profile.specialization_en ?? '',
    is_part_time: Boolean(profile.is_part_time),
    can_proctor: profile.can_proctor !== false,
    min_hours: Number(profile.min_hours) || 0,
    max_hours: Number(profile.max_hours) || 0,
    office_location: profile.office_location ?? '',
    office_hours: (profile.office_hours ?? []).map(slotFrom),
  }
}

export function profilePayload(draft) {
  return {
    academic_rank: draft.academic_rank || null,
    // Listed, the highest of their degrees is their highest degree; the degrees go on their own.
    highest_degree: highestOf(draft.degrees) || draft.highest_degree || null,
    // Left empty, the account keeps the specialization it has.
    specialization_id: draft.specialization_id || null,
    specialization_ar: text(draft.specialization_ar) || null,
    specialization_en: text(draft.specialization_en) || null,
    is_part_time: Boolean(draft.is_part_time),
    can_proctor: Boolean(draft.can_proctor),
    min_hours: Number(draft.min_hours),
    max_hours: Number(draft.max_hours),
    ...officePayload(draft),
  }
}

/** The part a teacher keeps for themselves. */
export function officePayload(draft) {
  return {
    office_location: text(draft.office_location) || null,
    office_hours: slotsPayload(draft.office_hours),
  }
}

/** The office part as text, to tell whether anything changed; slot keys say nothing about what is saved. */
export function officeSnapshot(draft) {
  return JSON.stringify(officePayload(draft))
}

/**
 * What stops the profile being saved, by field, as keys under errors.*.
 * `office_hours` holds the slots' own problems by their place.
 */
export function profileProblems(draft, { office = true, hours = true } = {}) {
  const found = {}
  if (hours) {
    const min = Number(draft.min_hours)
    const max = Number(draft.max_hours)
    if (!Number.isInteger(min) || min < 0 || min > MAX_WEEKLY_HOURS) found.min_hours = 'hoursRange'
    if (!Number.isInteger(max) || max < 1 || max > MAX_WEEKLY_HOURS) found.max_hours = 'hoursRange'
    else if (Number.isInteger(min) && min > max) found.max_hours = 'hoursOrder'
    for (const field of ['specialization_ar', 'specialization_en']) {
      if (text(draft[field]).length > LIMITS.specialization) found[field] = 'tooLong'
    }
  }
  if (office) {
    if (text(draft.office_location).length > LIMITS.officeLocation) {
      found.office_location = 'tooLong'
    }
    const slots = slotProblems(draft.office_hours)
    if (Object.keys(slots).length) found.office_hours = slots
    if (draft.office_hours.length > LIMITS.officeSlots) found.office_slots = 'tooMany'
  }
  return found
}

/** The rank's usual weekly hours, from the options. */
export function rankHours(options, rank) {
  const found = (options?.ranks ?? []).find((item) => item.key === rank)
  return found ? { min: Number(found.min_hours), max: Number(found.max_hours) } : null
}

/* ---- The courses they can teach ------------------------------------------------------- */

/** A listed course as the editors hold it. */
export function courseRows(profile = {}) {
  return (profile.qualified_courses ?? [])
    .filter((row) => row.course?.id)
    .map((row) => ({
      courseId: row.course.id,
      course: row.course,
      components: COMPONENTS.filter((part) => (row.components ?? []).includes(part)),
      preference: Number(row.preference) || PREFERENCE_DEFAULT,
      source: row.source ?? 'set',
      setBy: row.set_by ?? null,
      updatedAt: row.updated_at ?? null,
      teaching: row.teaching ?? null,
      isNew: false,
      // Marked to be taken off on saving, and shown until then with a way back.
      removed: false,
    }))
}

/**
 * The parts a newly listed course starts with: every part it has, except that
 * a teaching assistant starts on its lab. One tap changes either.
 */
export function startingParts(course, rank) {
  if (!course?.has_lab) return ['theory']
  return rank === 'teaching_assistant' ? ['lab'] : ['theory', 'lab']
}

export function newCourseRow(course, components) {
  return {
    courseId: course.id,
    course,
    components: COMPONENTS.filter((part) => components.includes(part)),
    preference: PREFERENCE_DEFAULT,
    source: 'set',
    setBy: null,
    updatedAt: null,
    teaching: null,
    isNew: true,
    removed: false,
  }
}

/** What is kept: rows marked to be taken off are left out. */
export function coursesPayload(rows) {
  return rows
    .filter((row) => !row.removed)
    .map((row) => ({ course_id: row.courseId, components: [...row.components] }))
}

export function coursesSnapshot(rows) {
  return JSON.stringify(
    rows
      .filter((row) => !row.removed)
      .map((row) => `${row.courseId}:${[...row.components].sort().join('+')}`)
      .sort((a, b) => a.localeCompare(b)),
  )
}

/** Rows that cannot be saved as they are, by course id. */
export function courseProblems(rows) {
  const found = {}
  for (const row of rows) {
    if (row.removed) continue
    if (!row.components.length) found[row.courseId] = 'noParts'
    else if (row.components.includes('lab') && !row.course?.has_lab) found[row.courseId] = 'noLab'
  }
  return found
}

export function preferencesPayload(rows) {
  return rows.map((row) => ({ course_id: row.courseId, preference: row.preference }))
}

export function preferencesSnapshot(rows) {
  return JSON.stringify(
    rows.map((row) => `${row.courseId}:${row.preference}`).sort((a, b) => a.localeCompare(b)),
  )
}

/* ---- The week they carry ---------------------------------------------------------------- */

/** The load, shaped for the load bar, against the limits being edited. */
export function loadView(profile = {}, { minHours, maxHours } = {}) {
  const load = profile.load ?? {}
  const plannedHours = Number(load.hours) || 0
  const plannedSections = Number(load.planned_sections) || 0
  const min = Number.isInteger(Number(minHours)) ? Number(minHours) : Number(profile.min_hours) || 0
  const max = Number.isInteger(Number(maxHours)) ? Number(maxHours) : Number(profile.max_hours) || 0
  return {
    plannedHours,
    plannedSections,
    sections: Number(load.sections) || 0,
    minHours: min,
    maxHours: max,
    ratio: max > 0 ? Math.min(1, plannedHours / max) : 0,
    overBy: max > 0 ? Math.max(0, plannedHours - max) : 0,
    state: loadStateOf({ plannedHours, minHours: min, maxHours: max, plannedSections }),
  }
}

/* ---- Refusals ------------------------------------------------------------------------------ */

/** A refusal as one message key. */
export function profileErrorKey(error, fallback = 'save') {
  // A request that never reached the server has no status.
  if (!error?.status) return `${KEY}.errors.network`
  const code = error.code || error.data?.code || ''
  if (error.status === 403) {
    return `${KEY}.errors.${code === 'GEN_FORBIDDEN_SCOPE' ? 'outOfReach' : 'forbidden'}`
  }
  if (error.status === 404) return `${KEY}.errors.missing`
  if (error.status === 422) return `${KEY}.errors.invalid`
  return `${KEY}.errors.${fallback}`
}

/**
 * The fields a 422 refused, matched back to where they are on screen: the
 * hours, a slot by its place, a course or a preference by its place in what
 * was sent.
 */
export function serverProblems(error, sent = {}) {
  const fields = error?.status === 422 ? (error.data?.errors ?? {}) : {}
  const found = { fields: {}, slots: {}, courses: {} }
  for (const [field, codes] of Object.entries(fields)) {
    const code = Array.isArray(codes) ? String(codes[0] ?? '') : ''
    let match = /^office_hours\.(\d+)\.(start|end|day|note|mode)$/.exec(field)
    if (match) {
      const reason = { overlaps: 'overlaps', before_start: 'beforeStart' }[code] ?? 'time'
      found.slots[match[1]] = { [match[2] === 'end' ? 'end' : 'start']: reason }
      continue
    }
    match = /^(courses|preferences)\.(\d+)\./.exec(field)
    if (match) {
      const courseId = sent[match[1]]?.[Number(match[2])]?.course_id
      const reason = { no_lab: 'noLab', not_qualified: 'notQualified' }[code] ?? 'missing'
      if (courseId) found.courses[courseId] = reason
      continue
    }
    if (/^degrees\.\d+\.\w+$/.test(field)) {
      found.fields[field] = code === 'before_lower' ? 'beforeLower' : 'invalid'
      continue
    }
    if (field === 'min_hours' || field === 'max_hours') {
      found.fields[field] = code === 'below_min' ? 'hoursOrder' : 'hoursRange'
      continue
    }
    found.fields[field] = 'invalid'
  }
  return found
}
