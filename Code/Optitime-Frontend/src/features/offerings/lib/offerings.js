/**
 * A term's offerings as the page reasons about them (Phase 6, step 3): each
 * offering made ready to show, the filters and the order, what the estimate
 * would do to each course, and why the server refused.
 */

import { compareCodes } from '@/lib/formats'
import { apiErrorCode, describeApiError } from '@/lib/apiErrors'
import { localName } from '@/lib/names'

export const KEY = 'pages.offerings'

export const STATUS_FILTERS = ['all', 'draft', 'confirmed', 'cancelled', 'attention']

export const SORTS = ['code', 'students', 'sections', 'status']

export const STATUS_ICONS = {
  draft: 'bi bi-pencil-square',
  confirmed: 'bi bi-patch-check-fill',
  cancelled: 'bi bi-slash-circle',
}

/** Where an offering's figures come from. */
export const SOURCE_ICONS = {
  plan: 'bi bi-journals',
  catalogue: 'bi bi-book',
  repeaters: 'bi bi-arrow-repeat',
  manual: 'bi bi-hand-index-thumb',
  none: 'bi bi-dash-circle',
}

/** The source worth a chip: an estimate that found nobody says so through its flag instead. */
export function shownSource(row) {
  return row.estimate && row.source && row.source !== 'none' ? row.source : ''
}

export const FLAG_ICONS = {
  not_estimated: 'bi bi-question-circle',
  gap: 'bi bi-exclamation-triangle',
  no_students: 'bi bi-person-dash',
  adjusted: 'bi bi-sliders',
  catalogue: 'bi bi-book',
  repeaters: 'bi bi-arrow-repeat',
}

/** What is worth a look before the figures are confirmed. */
const ATTENTION = ['not_estimated', 'gap', 'no_students']

/** What applying the estimate would do to a course, in the order the preview lists them. */
export const ACTIONS = ['add', 'update', 'keep', 'same', 'cancelled']

export const ACTION_ICONS = {
  add: 'bi bi-plus-circle',
  update: 'bi bi-arrow-repeat',
  keep: 'bi bi-lock',
  same: 'bi bi-check2',
  cancelled: 'bi bi-slash-circle',
}

/** The estimate writes these; the others are only shown. */
export const WRITES = ['add', 'update']

/** The bounds the server holds the figures to. */
export const LIMITS = { students: 10000, sections: 99, notes: 1000, capacity: 1000 }

const STATUS_ORDER = { draft: 0, confirmed: 1, cancelled: 2 }

const int = (value) => Math.max(0, Math.trunc(Number(value) || 0))

/** One offering, with what the row, the filters and the panel read. */
export function decorate(row, locale) {
  const course = row.course ?? {}
  const estimate = row.estimate && typeof row.estimate === 'object' ? row.estimate : null
  const planned = { theory: int(row.planned?.theory), lab: int(row.planned?.lab) }
  const existing = { theory: int(row.existing?.theory), lab: int(row.existing?.lab) }
  const flags = Array.isArray(row.flags) ? row.flags : []
  return {
    ...row,
    code: String(course.code ?? ''),
    courseName: localName(course, locale),
    departmentName: course.department ? localName(course.department, locale) : '',
    estimate,
    flags,
    planned,
    existing,
    missing: {
      theory: Math.max(0, planned.theory - existing.theory),
      lab: Math.max(0, planned.lab - existing.lab),
    },
    sections: planned.theory + planned.lab,
    expected: int(row.expected_students),
    planStudents: int(estimate?.plan_students),
    returning: int(estimate?.repeaters_expected),
    attention: row.status !== 'cancelled' && flags.some((flag) => ATTENTION.includes(flag)),
  }
}

const byCode = (a, b) => compareCodes(a.code, b.code)

const SORTERS = {
  code: byCode,
  students: (a, b) => b.expected - a.expected || byCode(a, b),
  sections: (a, b) => b.sections - a.sections || byCode(a, b),
  status: (a, b) =>
    STATUS_ORDER[a.status] - STATUS_ORDER[b.status] ||
    Number(b.attention) - Number(a.attention) ||
    byCode(a, b),
}

export function filterRows(
  rows,
  { status = 'all', department = '', query = '', sort = 'code' } = {},
) {
  const needle = query.trim().toLowerCase()
  return rows
    .filter((row) => {
      if (status === 'attention' && !row.attention) return false
      if (!['all', 'attention'].includes(status) && row.status !== status) return false
      if (department && row.course?.department?.id !== department) return false
      if (!needle) return true
      return [row.code, row.course?.name_ar, row.course?.name_en, row.departmentName].some(
        (value) =>
          String(value ?? '')
            .toLowerCase()
            .includes(needle),
      )
    })
    .sort(SORTERS[sort] ?? SORTERS.code)
}

/** How many offerings each filter chip holds. */
export function countsByFilter(rows) {
  const live = rows.filter((row) => row.status !== 'cancelled')
  return {
    all: rows.length,
    draft: rows.filter((row) => row.status === 'draft').length,
    confirmed: rows.filter((row) => row.status === 'confirmed').length,
    cancelled: rows.length - live.length,
    attention: live.filter((row) => row.attention).length,
  }
}

/** The departments the offerings come from, with how many each. */
export function departmentsOf(rows) {
  const found = new Map()
  for (const row of rows) {
    const department = row.course?.department
    if (!department?.id) continue
    const entry = found.get(department.id) ?? {
      id: department.id,
      name: row.departmentName,
      count: 0,
    }
    entry.count += 1
    found.set(department.id, entry)
  }
  return [...found.values()].sort((a, b) => a.name.localeCompare(b.name))
}

/** The estimate's proposals, grouped by what applying would do. */
export function groupProposals(proposals) {
  return ACTIONS.map((action) => ({
    action,
    items: proposals.filter((item) => item.action === action),
  })).filter((group) => group.items.length)
}

/** A figure changed by the estimate: what it is now, and what it would become. */
export function changes(proposal) {
  const now = proposal.current
  const next = proposal.estimate ?? {}
  const pairs = [
    ['students', now?.expected, next.expected],
    ['theory', now?.theory, next.theory],
    ['lab', now?.lab, next.lab],
  ]
  return pairs
    .filter(([, before, after]) => now === null || now === undefined || before !== after)
    .map(([key, before, after]) => ({ key, before: now ? int(before) : null, after: int(after) }))
}

/** Why the page could not load or do something, as a key it says in its own words. */
export function loadErrorKey(error) {
  if (!error?.status) return `${KEY}.errors.network`
  if (error.status === 403) {
    return `${KEY}.errors.${apiErrorCode(error) === 'GEN_FORBIDDEN_SCOPE' ? 'outOfReach' : 'forbidden'}`
  }
  if (error.status === 404) return `${KEY}.errors.missing`
  return `${KEY}.errors.load`
}

/** An action refused: the server's code in the interface's words, else the page's own. */
export function actionError(error, fallback) {
  return describeApiError(error, { fallbackKey: `${KEY}.errors.${fallback}` })
}
