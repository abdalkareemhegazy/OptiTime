/**
 * A term's timetable versions as the screens read them (Phase 6, step 5):
 * their names, scopes and statuses, the checklist in words, the lectures a
 * comment is pinned to, and why the server refused.
 */

import { dayName } from '@/features/coordinator-schedule/lib/scheduleBoard'
import i18n from '@/i18n'
import { apiErrorCode, describeApiError } from '@/lib/apiErrors'
import { countKey } from '@/lib/countKey'
import { shortDateTime } from '@/lib/formats'
import { localName } from '@/lib/names'

export const KEY = 'pages.timetableVersions'

export const STATUS_ICONS = {
  draft: 'bi bi-pencil-square',
  submitted: 'bi bi-send',
  returned: 'bi bi-arrow-return-left',
  approved: 'bi bi-patch-check',
  published: 'bi bi-broadcast',
  archived: 'bi bi-archive',
}

export const SOURCE_ICONS = {
  generated: 'bi bi-cpu',
  manual: 'bi bi-hand-index',
  cloned: 'bi bi-files',
}

const CHECK_ICONS = {
  lectures: 'bi bi-calendar3',
  hard_rules: 'bi bi-shield-exclamation',
  complete: 'bi bi-collection',
  in_scope: 'bi bi-diagram-3',
  other_versions: 'bi bi-intersect',
  loads: 'bi bi-speedometer2',
  seating: 'bi bi-people',
  comments: 'bi bi-chat-left-text',
  quality: 'bi bi-stars',
}

export const HISTORY_ICONS = {
  created: 'bi bi-plus-circle',
  cloned: 'bi bi-files',
  submitted: 'bi bi-send',
  withdrawn: 'bi bi-arrow-counterclockwise',
  returned: 'bi bi-arrow-return-left',
  approved: 'bi bi-patch-check',
  published: 'bi bi-broadcast',
  archived: 'bi bi-archive',
}

/** The comparison's counts, in the order they are read. */
export const SUMMARY_KEYS = ['unchanged', 'changed', 'added', 'removed']
// What moved: the time, the weeks it is held in (Phase 6, step 6), the room, the teacher.
export const CHANGE_FIELDS = ['time', 'weeks', 'room', 'teacher']

/** The longest a comment, a note or a name may be (the server's own limits). */
export const LIMITS = { comment: 2000, note: 2000, name: 150 }

/** The breakdown keys the board already has words for. */
const REASONS = 'pages.coordinatorWeeklySchedule.publishDialog.problems.reasons'

const t = (key, params) => i18n.global.t(key, params)
const te = (key) => i18n.global.te(key)

/** «النسخة 3», or the name given to it. */
export function versionLabel(version) {
  if (!version) return ''
  const name = String(version.name ?? '').trim()
  return name || t(`${KEY}.versionNo`, { n: version.version_no ?? 0 })
}

/**
 * The version as a sentence names it: «النسخة 3», or «النسخة «المقترح أ»»
 * when it has a name, so the verbs around it always agree with «النسخة».
 */
export function versionTitle(version) {
  if (!version) return ''
  const name = String(version.name ?? '').trim()
  return name
    ? t(`${KEY}.versionNamed`, { name })
    : t(`${KEY}.versionNo`, { n: version.version_no ?? 0 })
}

/** The whole institution, or the faculty it is for. */
export function scopeLabel(version, locale) {
  return version?.faculty ? localName(version.faculty, locale) : t(`${KEY}.wholeInstitution`)
}

/** One of a breakdown's reasons in words, with its count. */
function reasonText(key, count) {
  const own = `${KEY}.check.reasons.${key}`
  if (te(own)) return t(own, { count })
  const board = `${REASONS}.${key}`
  return te(board) ? t(board, { count }) : t(`${REASONS}.other`, { count })
}

/**
 * A checklist item as the screen shows it: its title, what it found, and
 * the reasons behind a count.
 */
export function describeItem(item) {
  const key = String(item?.key ?? '')
  const count = Number(item?.count) || 0
  const breakdown = Object.entries(item?.breakdown ?? {}).filter(([, n]) => Number(n) > 0)
  const base = `${KEY}.check.items.${key}`
  const blocking = item?.blocking !== false
  return {
    key,
    ok: Boolean(item?.ok),
    blocking,
    icon: CHECK_ICONS[key] || 'bi bi-check2-square',
    title: te(`${base}.title`) ? t(`${base}.title`) : key,
    result:
      key === 'quality'
        ? t(`${base}.${!item?.ok ? 'below' : blocking ? 'above' : 'info'}`)
        : item?.ok
          ? t(countKey(`${base}.ok`, count), { count })
          : t(countKey(`${base}.bad`, count), { count }),
    reasons: breakdown.map(([reason, n]) => reasonText(reason, Number(n))),
    details: Array.isArray(item?.details) ? item.details : [],
    // The quality item (Phase 6, step 8): out of 100, and the minimum when one is set.
    score: numberOrNull(item?.score),
    minimum: numberOrNull(item?.minimum),
    softConflicts: Number(item?.soft_conflicts) || 0,
  }
}

function numberOrNull(value) {
  return value === null || value === undefined || value === '' ? null : Number(value)
}

/** A lecture, short: «CS101 · 1 · الأحد 08:00–10:00». */
export function lectureLabel(lecture, locale) {
  if (!lecture) return ''
  const parts = [lecture.course_code, lecture.section_name || lecture.section_number]
    .map((part) => String(part ?? '').trim())
    .filter(Boolean)
  const day = lecture.day ? dayName(lecture.day, locale, 'long') : ''
  const time = lecture.start && lecture.end ? timeRange(lecture.start, lecture.end) : ''
  return [...parts, [day, time].filter(Boolean).join(' ')].filter(Boolean).join(' · ')
}

const LRI = String.fromCharCode(0x2066) // LEFT-TO-RIGHT ISOLATE
const PDI = String.fromCharCode(0x2069) // POP DIRECTIONAL ISOLATE

/**
 * «08:00–10:00», kept in that order inside Arabic text: left alone, the
 * bidirectional algorithm reads the dash as part of the Arabic and shows
 * «10:00–08:00».
 */
export function timeRange(start, end) {
  return `${LRI}${start}–${end}${PDI}`
}

/** A refusal: the page's own words for the workflow, the server's code otherwise. */
export function actionError(error, fallback) {
  const code = apiErrorCode(error)
  const own = `${KEY}.errors.${fallback}`
  if (!code && error?.status && te(own)) return t(own)
  return describeApiError(error, { fallbackKey: own })
}

/** The checklist a refused submission, approval or publication came back with, if any. */
export function refusedChecklist(error) {
  const checklist = error?.data?.details?.checklist
  return checklist && Array.isArray(checklist.items) ? checklist : null
}

/** What a publication refused for seating problems names, in words. */
export function seatingProblems(error) {
  const problems = error?.data?.details?.problems
  if (!problems || typeof problems !== 'object') return []
  return Object.entries(problems)
    .filter(([, n]) => Number(n) > 0)
    .map(([key, n]) => reasonText(key, Number(n)))
}

/** Why the page could not load, in its own words. */
export function loadErrorKey(error) {
  if (!error?.status) return `${KEY}.errors.network`
  if (error.status === 403) return `${KEY}.errors.forbidden`
  if (error.status === 404) return `${KEY}.errors.missing`
  return `${KEY}.errors.load`
}

/**
 * Who did what to a version, and when, in the order it happened: the rows a
 * version's panel lists. Only what happened is listed.
 */
export function versionPeople(version, locale) {
  if (!version) return []
  const rows = [
    ['created', version.created_by, version.created_at],
    ['submitted', version.submitted_by, version.submitted_at],
    [
      version.status === 'returned' ? 'returned' : 'reviewed',
      version.reviewed_by,
      version.reviewed_at,
    ],
    ['approved', version.approved_by, version.approved_at],
    ['published', version.published_by, version.published_at],
    ['archived', null, version.archived_at],
  ]
  return rows
    .filter(([key, , at]) => at && !(key === 'reviewed' && version.approved_at === at))
    .sort((a, b) => new Date(a[2]).getTime() - new Date(b[2]).getTime())
    .map(([key, person, at]) => ({
      key,
      name: localName(person, locale),
      at: shortDateTime(at, locale),
    }))
}
