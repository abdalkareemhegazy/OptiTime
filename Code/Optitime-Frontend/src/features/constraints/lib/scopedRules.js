/**
 * The rules that belong to one thing, as the screen works with them.
 *
 * The server owns the list — which rules exist, and what each may be attached
 * to — and sends it with the rules themselves. This holds only what the screen
 * needs on top of that: what an empty rule starts as, whether one is finished
 * enough to save, and which fields to draw for it.
 */

export const SCOPES = ['global', 'faculty', 'department', 'instructor', 'room', 'course']

/** The icon each kind of thing is shown with, matching the rest of the app. */
export const SCOPE_ICONS = {
  global: 'bi bi-globe2',
  faculty: 'bi bi-bank',
  department: 'bi bi-diagram-3',
  instructor: 'bi bi-person-video3',
  room: 'bi bi-door-open',
  course: 'bi bi-journal-bookmark',
}

export const RULE_ICONS = {
  max_daily_hours: 'bi bi-hourglass-split',
  max_consecutive_hours: 'bi bi-arrow-bar-right',
  max_weekly_days: 'bi bi-calendar-week',
  no_classes_window: 'bi bi-slash-circle',
  preferred_days: 'bi bi-hand-thumbs-up',
}

export const WEEK_DAYS = [
  'sunday',
  'monday',
  'tuesday',
  'wednesday',
  'thursday',
  'friday',
  'saturday',
]

/** What a rule of this kind starts as when it is added. */
export function blankValue(ruleKey) {
  switch (ruleKey) {
    case 'max_daily_hours':
      return { hours: 4 }
    case 'max_consecutive_hours':
      return { hours: 3 }
    case 'max_weekly_days':
      return { days_count: 3 }
    case 'no_classes_window':
      return { day: '', start: '12:00', end: '13:00' }
    case 'preferred_days':
      return { days: [] }
    default:
      return {}
  }
}

/** A fresh rule, ready to be filled in. */
export function blankRule(ruleKey = 'max_daily_hours') {
  return {
    // Rows added here have no id until the server gives them one.
    id: null,
    key: `new-${Math.random().toString(36).slice(2, 9)}`,
    scope_type: 'global',
    scope_id: null,
    scope_name: '',
    orphaned: false,
    rule_key: ruleKey,
    value: blankValue(ruleKey),
    is_hard: true,
    weight: 1,
    is_active: true,
  }
}

/**
 * What is wrong with a rule, as a message key, or '' when it is ready.
 *
 * The same checks the server makes, so a save is never sent only to come back
 * refused.
 */
export function ruleIssue(rule, catalogue) {
  const known = catalogue?.[rule?.rule_key]
  if (!known) return 'unknownRule'
  if (!known.scopes.includes(rule.scope_type)) return 'wrongScope'
  if (rule.scope_type !== 'global' && !rule.scope_id) return 'noThing'

  const value = rule.value ?? {}
  switch (rule.rule_key) {
    case 'max_daily_hours':
    case 'max_consecutive_hours': {
      const hours = Number(value.hours)
      return hours > 0 && hours <= 24 ? '' : 'hoursRange'
    }
    case 'max_weekly_days': {
      const days = Number(value.days_count)
      return days >= 1 && days <= 7 ? '' : 'daysCountRange'
    }
    case 'no_classes_window': {
      const from = toMinutes(value.start)
      const to = toMinutes(value.end)
      if (!Number.isFinite(from) || !Number.isFinite(to)) return 'windowInvalid'
      return to > from ? '' : 'windowBackwards'
    }
    case 'preferred_days':
      return Array.isArray(value.days) && value.days.length ? '' : 'noDays'
    default:
      return 'unknownRule'
  }
}

function toMinutes(time) {
  const match = /^(\d{1,2}):(\d{2})$/.exec(`${time ?? ''}`.trim())
  return match ? Number(match[1]) * 60 + Number(match[2]) : NaN
}

/** The rule as the server wants it. */
export function toPayload(rule) {
  return {
    id: rule.id ?? null,
    scope_type: rule.scope_type,
    scope_id: rule.scope_type === 'global' ? null : (rule.scope_id ?? null),
    rule_key: rule.rule_key,
    value: rule.value ?? {},
    is_hard: Boolean(rule.is_hard),
    weight: Math.max(1, Math.min(10, Number(rule.weight) || 1)),
    is_active: rule.is_active !== false,
  }
}

/** A rule as it came from the server, with the key the list draws it by. */
export function fromServer(row, index) {
  return {
    ...row,
    key: `${row.id ?? `row-${index}`}`,
    value: row.value && typeof row.value === 'object' ? { ...row.value } : {},
  }
}
