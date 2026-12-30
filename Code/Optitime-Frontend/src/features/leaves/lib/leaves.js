import { countKey } from '@/lib/countKey'
import { toYmd } from '@/lib/clock'
import { sayDate } from '@/lib/formats'

export const KEY = 'pages.leaves'

/** The kinds of leave, in the order the form offers them. */
export const TYPES = ['annual', 'sick', 'official', 'conference', 'personal', 'other']

export const TYPE_ICONS = {
  annual: 'bi bi-sun',
  sick: 'bi bi-bandaid',
  official: 'bi bi-briefcase',
  conference: 'bi bi-mic',
  personal: 'bi bi-house-heart',
  other: 'bi bi-three-dots',
}

export const STATUS_ICONS = {
  pending_manager: 'bi bi-hourglass-split',
  approved: 'bi bi-check2-circle',
  rejected: 'bi bi-x-circle',
  cancelled: 'bi bi-arrow-counterclockwise',
}

/** Where a substitution stands, as the lectures of a leave show it. */
export const COVER_ICONS = {
  needed: 'bi bi-person-exclamation',
  proposed: 'bi bi-person-plus',
  confirmed: 'bi bi-person-check-fill',
}

/** Today, as the server writes dates. */
export function today() {
  return toYmd()
}

/** A leave's dates: one date, or the first and the last. */
export function rangeText(leave, locale) {
  if (!leave?.starts_on) return ''
  const from = sayDate(leave.starts_on, locale, { weekday: false })
  if (!leave.ends_on || leave.ends_on === leave.starts_on) return from
  return `${from} – ${sayDate(leave.ends_on, locale, { weekday: false })}`
}

/** "3 days", as Arabic counts them. */
export function daysText(days, t) {
  const count = Number(days) || 0
  return t(countKey(`${KEY}.days`, count, { hundred: true }), { count })
}

/** "4 lectures", as Arabic counts them; none said as such. */
export function lecturesText(count, t) {
  const n = Number(count) || 0
  return t(countKey(`${KEY}.lectures`, n, { zero: true }), { count: n })
}

/** Whether a leave can still be withdrawn: it stands and has not ended. */
export function canWithdraw(leave) {
  return ['pending_manager', 'approved'].includes(leave?.status) && `${leave.ends_on}` >= today()
}

/** Whether a leave is behind us, or decided against. */
export function isPast(leave) {
  return !['pending_manager', 'approved'].includes(leave?.status) || `${leave.ends_on}` < today()
}
