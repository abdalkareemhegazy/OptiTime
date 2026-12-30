/**
 * The hard rules a run may let bend (Phase 6, step 7), and which of them
 * would place what a week could not: read from why each lecture was left
 * out, and from what the week asks for that it does not have.
 *
 * A teacher, a room or a section in two places at once never bends, so no
 * reason about those suggests anything.
 */

/** Every rule a run may let bend, in the order they are offered. */
export const RELAXABLE_RULES = [
  'instructor_availability',
  'room_capacity',
  'lab_for_lab',
  'max_daily_lectures',
  'capacity_threshold',
  'room_turnaround',
]

export const RULE_ICONS = {
  instructor_availability: 'bi bi-calendar2-x',
  room_capacity: 'bi bi-people',
  lab_for_lab: 'bi bi-pc-display',
  max_daily_lectures: 'bi bi-calendar2-day',
  capacity_threshold: 'bi bi-speedometer2',
  room_turnaround: 'bi bi-arrow-repeat',
}

/**
 * The rule that would let a lecture left out be placed, for one reason it
 * was left out; null when no rule that may bend stands in its way.
 *
 * @param {string} reason
 * @param {{ requires_lab?: boolean }} [lecture]
 */
function ruleForReason(reason, lecture = {}) {
  switch (reason) {
    case 'teacher_closed':
      return 'instructor_availability'
    case 'no_lab':
      return 'lab_for_lab'
    case 'no_room_size':
      return 'room_capacity'
    case 'daily_limit':
      return 'max_daily_lectures'
    // Every suitable room taken: a lab lecture could use a classroom, a big
    // section a room a little short of seats.
    case 'rooms_busy':
      return lecture.requires_lab ? 'lab_for_lab' : 'room_capacity'
    default:
      return null
  }
}

/**
 * The rule an issue of the pre-run check points to, if one may bend.
 *
 * @param {{ code?: string, lab?: boolean }} issue
 */
function ruleForIssue(issue) {
  switch (issue?.code) {
    case 'teacher_time':
      return 'instructor_availability'
    case 'rooms_short':
      return issue.lab ? 'lab_for_lab' : 'room_capacity'
    default:
      return null
  }
}

/**
 * The rules worth letting bend for some lectures left out and some issues,
 * the one that would place the most first, among those that are walls now.
 *
 * @param {Array<{ reasons?: string[], requires_lab?: boolean }>} lectures
 * @param {Array<{ code?: string, lab?: boolean }>} issues
 * @param {string[]|null} walls the rules that may bend in the run's settings; null when not known
 * @returns {Array<{ rule: string, count: number }>}
 */
export function suggestedRules(lectures = [], issues = [], walls = null) {
  const counts = new Map()
  const add = (rule, by = 1) => {
    if (!rule || (Array.isArray(walls) && !walls.includes(rule))) return
    counts.set(rule, (counts.get(rule) ?? 0) + by)
  }
  for (const lecture of Array.isArray(lectures) ? lectures : []) {
    const rules = new Set(
      (lecture.reasons ?? []).map((reason) => ruleForReason(reason, lecture)).filter(Boolean),
    )
    for (const rule of rules) add(rule)
  }
  for (const issue of Array.isArray(issues) ? issues : []) add(ruleForIssue(issue), 0)
  return [...counts.entries()]
    .map(([rule, count]) => ({ rule, count }))
    .sort(
      (a, b) =>
        b.count - a.count || RELAXABLE_RULES.indexOf(a.rule) - RELAXABLE_RULES.indexOf(b.rule),
    )
}
