/**
 * Registration turns: a term's registration window divided into groups, each
 * with the moment it may begin. A student belongs to the first group, in
 * order, whose conditions they all meet — expected to graduate, in one of
 * these years, with at least so many hours — and a student who fits none
 * registers with the last group. The server counts the students; this file
 * shapes the groups and checks them the way the server will.
 */

import { fromLocalInput, toLocalInput } from '@/lib/clock'
import { countKey } from '@/lib/countKey'
import { factLine, listFormat } from '@/lib/formats'

export const MAX_GROUPS = 20
export const MAX_GROUP_NAME = 100
const MAX_LEVEL = 12
/** A term's load: a student this close to the end is expected to graduate. */
export const DEFAULT_REMAINING_HOURS = 18

/** The gaps a generated list can leave between turns, in hours. */
export const STEP_HOURS = [2, 4, 6, 12, 24, 48]

const ORDINALS_AR = [
  'الأولى',
  'الثانية',
  'الثالثة',
  'الرابعة',
  'الخامسة',
  'السادسة',
  'السابعة',
  'الثامنة',
  'التاسعة',
  'العاشرة',
  'الحادية عشرة',
  'الثانية عشرة',
]
const ORDINALS_EN = [
  'First',
  'Second',
  'Third',
  'Fourth',
  'Fifth',
  'Sixth',
  'Seventh',
  'Eighth',
  'Ninth',
  'Tenth',
  'Eleventh',
  'Twelfth',
]

let serial = 0
function rowKey() {
  serial += 1
  return `pg-${Date.now().toString(36)}-${serial}`
}

function asCount(value) {
  return Number(value) || 0
}

/** The conditions as the screen edits them. */
function toCriteria(raw) {
  const criteria = raw && typeof raw === 'object' ? raw : {}
  const levels = Array.isArray(criteria.levels)
    ? [...new Set(criteria.levels.map(Number).filter((n) => Number.isInteger(n) && n > 0))].sort(
        (a, b) => a - b,
      )
    : []
  return {
    expected_graduation: criteria.expected_graduation === true,
    max_remaining_hours:
      criteria.max_remaining_hours == null
        ? DEFAULT_REMAINING_HOURS
        : Number(criteria.max_remaining_hours),
    levels,
    min_completed_hours:
      criteria.min_completed_hours == null || criteria.min_completed_hours === ''
        ? ''
        : String(criteria.min_completed_hours),
  }
}

/** The whole answer: the groups with their counts, and what the screen builds with. */
export function mapPriorityPayload(data) {
  return {
    semester: data?.semester ?? null,
    windows: (Array.isArray(data?.windows) ? data.windows : []).map((row) => ({
      id: row?.id ?? '',
      starts_at: row?.starts_at ?? '',
      ends_at: row?.ends_at ?? '',
      state: row?.state ?? 'upcoming',
    })),
    groups: (Array.isArray(data?.groups) ? data.groups : []).map((row) => ({
      key: row?.id || rowKey(),
      id: row?.id ?? '',
      name_ar: row?.name_ar ?? '',
      name_en: row?.name_en ?? '',
      criteria: toCriteria(row?.criteria),
      opens: toLocalInput(row?.opens_at),
      students_count: asCount(row?.students_count),
    })),
    eligible: asCount(data?.eligible_count),
    unmatched: asCount(data?.unmatched_count),
    graduating: asCount(data?.graduating_count),
    levels: (Array.isArray(data?.levels) ? data.levels : []).map((row) => ({
      level: asCount(row?.level),
      count: asCount(row?.count),
    })),
    maxLevel: asCount(data?.max_level),
    defaultRemainingHours: asCount(data?.default_remaining_hours) || DEFAULT_REMAINING_HOURS,
  }
}

/** One group as the API takes it: only the conditions that say something. */
export function groupPayload(group, { forPreview = false, fallbackOpens = '' } = {}) {
  const criteria = {}
  if (group.criteria.expected_graduation) {
    criteria.expected_graduation = true
    criteria.max_remaining_hours = Number(group.criteria.max_remaining_hours) || 0
  }
  if (group.criteria.levels.length) criteria.levels = [...group.criteria.levels]
  const minHours = String(group.criteria.min_completed_hours ?? '').trim()
  if (minHours !== '' && Number(minHours) > 0) criteria.min_completed_hours = Number(minHours)

  // A preview only counts, so blanks the save would refuse are filled in.
  const name = (value) => String(value ?? '').trim() || (forPreview ? '—' : '')
  return {
    ...(group.id ? { id: group.id } : {}),
    name_ar: name(group.name_ar),
    name_en: name(group.name_en),
    criteria,
    opens_at: fromLocalInput(group.opens) || (forPreview ? fallbackOpens : ''),
  }
}

export function emptyGroup(opens = '') {
  return {
    key: rowKey(),
    id: '',
    name_ar: '',
    name_en: '',
    criteria: toCriteria({}),
    opens,
    students_count: 0,
  }
}

/** "YYYY-MM-DDTHH:MM" moved on by so many hours, in the reader's own time. */
export function shiftLocal(value, hours) {
  const iso = fromLocalInput(value)
  if (!iso) return ''
  return toLocalInput(new Date(new Date(iso).getTime() + hours * 3600000).toISOString())
}

/**
 * Turns by year: the students expected to graduate first, then each year from
 * the highest down, `stepHours` apart from `start`, and everyone left last
 * when asked.
 */
export function buildByYears({
  maxLevel,
  start,
  stepHours,
  graduatesFirst = true,
  remainingHours = DEFAULT_REMAINING_HOURS,
  everyoneElse = false,
}) {
  const groups = []
  let opens = start
  const push = (nameAr, nameEn, criteria) => {
    groups.push({ ...emptyGroup(opens), name_ar: nameAr, name_en: nameEn, criteria })
    opens = shiftLocal(opens, stepHours)
  }
  if (graduatesFirst) {
    push('المتوقع تخرجهم', 'Expected graduates', {
      ...toCriteria({}),
      expected_graduation: true,
      max_remaining_hours: remainingHours,
    })
  }
  for (let level = Math.min(MAX_LEVEL, Math.max(1, maxLevel)); level >= 1; level -= 1) {
    push(
      `طلبة السنة ${ORDINALS_AR[level - 1]}`,
      `${ORDINALS_EN[level - 1]}-year students`,
      toCriteria({ levels: [level] }),
    )
  }
  if (everyoneElse) push('بقية الطلبة', 'Everyone else', toCriteria({}))
  return groups.slice(0, MAX_GROUPS)
}

/**
 * What is wrong with each group, as i18n reasons keyed by row and field, the
 * way the server will say it: names, a moment inside one of the windows, and
 * none before the group ahead of it.
 */
export function groupProblems(groups, windows) {
  const problems = {}
  const put = (index, field, reason) => {
    problems[index] = { ...(problems[index] ?? {}), [field]: reason }
  }
  let previous = ''
  groups.forEach((group, index) => {
    for (const field of ['name_ar', 'name_en']) {
      const name = String(group[field] ?? '').trim()
      if (!name) put(index, field, 'nameRequired')
      else if (name.length > MAX_GROUP_NAME) put(index, field, 'nameLength')
    }
    const hours = String(group.criteria.min_completed_hours ?? '').trim()
    if (hours !== '' && (!/^\d+$/.test(hours) || Number(hours) > 400)) {
      put(index, 'min_completed_hours', 'hoursInvalid')
    }
    const left = Number(group.criteria.max_remaining_hours)
    if (group.criteria.expected_graduation && (!Number.isInteger(left) || left < 0 || left > 60)) {
      put(index, 'max_remaining_hours', 'remainingInvalid')
    }

    const at = fromLocalInput(group.opens)
    if (!at) {
      put(index, 'opens', 'opensRequired')
      return
    }
    const moment = new Date(at)
    const inside = windows.some(
      (row) => row.starts_at && new Date(row.starts_at) <= moment && moment < new Date(row.ends_at),
    )
    if (!inside) put(index, 'opens', 'outsideWindow')
    else if (previous && new Date(at) < new Date(previous)) put(index, 'opens', 'beforePrevious')
    previous = at
  })
  return problems
}

/** A group's conditions in a few words each, for its summary line. */
export function describeCriteria(criteria, t, base, locale = 'ar') {
  const parts = []
  if (criteria.expected_graduation) {
    const left = Number(criteria.max_remaining_hours) || 0
    parts.push(t(countKey(`${base}.criteria.graduatingShort`, left), { count: left }))
  }
  if (criteria.levels.length === 1) {
    parts.push(t(`${base}.criteria.year`, { level: criteria.levels[0] }))
  } else if (criteria.levels.length) {
    const levels = listFormat(locale).format(criteria.levels.map(String))
    parts.push(t(`${base}.criteria.levelsShort`, { levels }))
  }
  const done = Number(String(criteria.min_completed_hours ?? '').trim()) || 0
  if (done > 0) parts.push(t(countKey(`${base}.criteria.hoursShort`, done), { count: done }))
  return parts.length ? factLine(parts) : t(`${base}.criteria.everyone`)
}
