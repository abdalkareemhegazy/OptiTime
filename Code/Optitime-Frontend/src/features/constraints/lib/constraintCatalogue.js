/**
 * The rules the generator actually reads, in the order the page shows them.
 *
 * This mirrors ConstraintCatalogue on the server. The page used to offer five
 * hard rules, five room rules and two load ranges; the solver honoured ten hard
 * rules, ignored every room rule (the flags cannot name a room) and never read
 * a load range (it reads each instructor's own weekly limit instead). So the
 * page showed switches that did nothing and hid rules that did.
 */

/**
 * Hard rules: a placement that breaks one is not made at all.
 *
 * `limit` marks the two that say whether a number set above is a wall or only a
 * preference, so the page can show them beside that number.
 */
export const HARD_RULES = Object.freeze([
  { key: 'working_hours', group: 'time' },
  { key: 'no_instructor_overlap', group: 'people' },
  { key: 'no_section_overlap', group: 'people' },
  { key: 'instructor_availability', group: 'people' },
  { key: 'no_room_overlap', group: 'rooms' },
  { key: 'room_status_available', group: 'rooms' },
  { key: 'room_capacity', group: 'rooms' },
  { key: 'lab_for_lab', group: 'rooms' },
  { key: 'max_daily_lectures', group: 'limits', limit: 'max_daily_lectures' },
  { key: 'capacity_threshold', group: 'limits', limit: 'capacity_threshold' },
])

/** Soft rules: each one adds a penalty the solver tries to keep down. */
export const SOFT_RULES = Object.freeze([
  { key: 'instructor_preferences' },
  { key: 'student_gaps' },
  { key: 'avoid_back_to_back' },
  { key: 'morning_preference' },
  { key: 'spread_over_day' },
  { key: 'load_balance' },
  { key: 'department_proximity' },
  { key: 'max_daily_lectures' },
])

/** Older screens had their own spelling for two soft rules. */
const LEGACY_SOFT = Object.freeze({
  instructor_pref: 'instructor_preferences',
  student_gap: 'student_gaps',
})

export function canonicalSoftKey(key) {
  return LEGACY_SOFT[key] ?? key
}

export const DAY_VALUES = Object.freeze(['sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat'])

export const WEIGHT_MIN = 0
export const WEIGHT_MAX = 10
export const LIMITS = Object.freeze({
  gapMinutes: { min: 0, max: 120 },
  /** The times a lecture may start at; a lecture's own length is free. */
  stepMinutes: { values: [15, 30, 60] },
  maxDailyLectures: { min: 1, max: 12 },
  capacityThreshold: { min: 0, max: 100 },
  /** The lowest quality a version may be submitted with; empty for none (Phase 6, step 8). */
  qualityMinimum: { min: 0, max: 100 },
})

/**
 * The saved settings as the page works with them: every rule in the catalogue,
 * in catalogue order, whether or not the server had a row for it.
 */
export function decorateSettings(raw) {
  const hardByKey = new Map((raw?.hard_constraints ?? []).map((row) => [row.key, row]))
  const softByKey = new Map(
    (raw?.soft_constraints ?? []).map((row) => [canonicalSoftKey(row.key), row]),
  )

  return {
    day_start: String(raw?.day_start ?? '08:00').slice(0, 5),
    day_end: String(raw?.day_end ?? '16:00').slice(0, 5),
    step_minutes: Number(raw?.step_minutes) || 30,
    gap_minutes: Number(raw?.gap_minutes) || 0,
    max_daily_lectures: Number(raw?.max_daily_lectures) || 1,
    capacity_threshold: Number(raw?.capacity_threshold) || 0,
    // Empty for none set.
    quality_minimum: `${raw?.quality_minimum ?? ''}` === '' ? '' : Number(raw.quality_minimum),
    hard_constraints: HARD_RULES.map((rule) => {
      const row = hardByKey.get(rule.key)
      return {
        key: rule.key,
        // With no stored row the solver falls back to its own default: the
        // safety rules hold anyway, while the two limit rules are not walls
        // until somebody says so. The page has to read them the same way.
        enabled: row ? row.enabled !== false : !rule.limit,
        // A rule with no row is running on that default, not on a choice.
        stored: row ? row.stored !== false : false,
      }
    }),
    soft_constraints: SOFT_RULES.map((rule) => {
      const row = softByKey.get(rule.key)
      return {
        key: rule.key,
        enabled: Boolean(row?.enabled),
        weight: Number(row?.weight ?? 1),
        stored: row ? row.stored !== false : false,
      }
    }),
    study_days: DAY_VALUES.map((value) => {
      const row = (raw?.study_days ?? []).find((item) => item.value === value)
      return { value, enabled: Boolean(row?.enabled) }
    }),
    break_times: (raw?.break_times ?? []).map((row) => ({
      key: String(row.key),
      start: String(row.start ?? '').slice(0, 5),
      end: String(row.end ?? '').slice(0, 5),
      enabled: row.enabled !== false,
    })),
  }
}

/** The body the server expects; the dead room and load lists are not sent. */
export function toApiPayload(draft) {
  return {
    day_start: draft.day_start,
    day_end: draft.day_end,
    step_minutes: Number(draft.step_minutes),
    gap_minutes: Number(draft.gap_minutes),
    max_daily_lectures: Number(draft.max_daily_lectures),
    capacity_threshold: Number(draft.capacity_threshold),
    quality_minimum:
      draft.quality_minimum === '' || draft.quality_minimum === null
        ? null
        : Number(draft.quality_minimum),
    hard_constraints: draft.hard_constraints.map(({ key, enabled }) => ({ key, enabled })),
    soft_constraints: draft.soft_constraints.map(({ key, enabled, weight }) => ({
      key,
      enabled,
      weight: Number(weight),
    })),
    study_days: draft.study_days.map(({ value, enabled }) => ({ value, enabled })),
    break_times: draft.break_times.map(({ key, start, end, enabled }) => ({
      key,
      start,
      end,
      enabled,
    })),
  }
}

/** Rules whose state is the solver's default rather than a stored choice. */
export function rulesOnDefault(draft) {
  return [
    ...draft.hard_constraints.filter((rule) => !rule.stored).map((rule) => rule.key),
    ...draft.soft_constraints.filter((rule) => !rule.stored).map((rule) => rule.key),
  ]
}

export function countEnabled(rules) {
  return rules.filter((rule) => rule.enabled).length
}
