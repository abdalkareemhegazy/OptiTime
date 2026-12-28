/**
 * The teachers' availability for a term, as the overview reasons about it
 * (Phase 6, step 2): each teacher's line made ready to show, the filters and
 * the order, and the heat map's cells as shares of the teachers followed.
 */

import { localName } from '@/lib/names'
import { hoursOf } from '@/lib/clock'

export const KEY = 'pages.availabilityOverview'

export const STATUS_FILTERS = ['all', 'none', 'draft', 'submitted', 'short']

export const SORTS = ['status', 'name', 'open', 'reminded']

const STATUS_ORDER = { none: 0, draft: 1, submitted: 2 }

/** One teacher's line, with what the row and the filters read. */
export function decorate(row, locale) {
  const week = row.week ?? {}
  const load = row.load ?? {}
  const name = (locale === 'en' && row.name_en) || row.name || ''
  const openHours = hoursOf(week.open_minutes)
  const loadHours = Number(load.hours) || 0
  return {
    ...row,
    displayName: name,
    departmentName: row.department ? localName(row.department, locale) : '',
    openHours,
    weekHours: hoursOf(week.minutes),
    preferredHours: hoursOf(week.preferred_minutes),
    closedHours: hoursOf(week.closed_minutes),
    unexplainedHours: hoursOf(week.unexplained_minutes),
    loadHours,
    // How much of the open time the teaching would take, for the bar.
    loadShare: openHours > 0 ? Math.min(1, loadHours / openHours) : loadHours > 0 ? 1 : 0,
    flags: Array.isArray(row.flags) ? row.flags : [],
    reminders: row.reminders ?? { count: 0, last_at: null, last_automatic: false },
  }
}

const SORTERS = {
  status: (a, b) =>
    STATUS_ORDER[a.status] - STATUS_ORDER[b.status] ||
    b.flags.length - a.flags.length ||
    a.displayName.localeCompare(b.displayName),
  name: (a, b) => a.displayName.localeCompare(b.displayName),
  open: (a, b) => a.openHours - b.openHours || a.displayName.localeCompare(b.displayName),
  reminded: (a, b) =>
    (b.reminders.count || 0) - (a.reminders.count || 0) ||
    a.displayName.localeCompare(b.displayName),
}

export function filterRows(
  rows,
  { status = 'all', department = '', query = '', sort = 'status' } = {},
) {
  const needle = query.trim().toLowerCase()
  return rows
    .filter((row) => {
      if (status === 'short' && !row.flags.includes('short')) return false
      if (!['all', 'short'].includes(status) && row.status !== status) return false
      if (department && row.department?.id !== department) return false
      if (!needle) return true
      return [row.name, row.name_en, row.email, row.employee_number, row.departmentName].some(
        (value) =>
          String(value ?? '')
            .toLowerCase()
            .includes(needle),
      )
    })
    .sort(SORTERS[sort] ?? SORTERS.status)
}

/** The departments the lines come from, with how many teachers each. */
export function departmentsOf(rows) {
  const found = new Map()
  for (const row of rows) {
    if (!row.department?.id) continue
    const entry = found.get(row.department.id) ?? {
      id: row.department.id,
      name: row.departmentName,
      count: 0,
    }
    entry.count += 1
    found.set(row.department.id, entry)
  }
  return [...found.values()].sort((a, b) => a.name.localeCompare(b.name))
}

/**
 * The heat map: for each day and step, the share of the teachers followed
 * who are free then (not closed), and of those who prefer it.
 */
export function heatGrid(heat) {
  const teachers = Number(heat?.teachers) || 0
  const byKey = new Map()
  for (const cell of heat?.cells ?? []) {
    byKey.set(`${cell.day}|${cell.start}`, cell)
  }
  const rows = (heat?.slots ?? []).map((slot) => ({
    ...slot,
    cells: (heat?.days ?? []).map((day) => {
      const cell = byKey.get(`${day}|${slot.start}`) ?? { closed: 0, preferred: 0 }
      const free = Math.max(0, teachers - cell.closed)
      return {
        day,
        start: slot.start,
        end: slot.end,
        closed: cell.closed,
        preferred: cell.preferred,
        free,
        freeShare: teachers > 0 ? free / teachers : 1,
        preferredShare: teachers > 0 ? cell.preferred / teachers : 0,
      }
    }),
  }))
  const all = rows.flatMap((row) => row.cells)
  const scarcest = all.length
    ? all.reduce((low, cell) => (cell.freeShare < low.freeShare ? cell : low))
    : null
  return { days: heat?.days ?? [], rows, teachers, scarcest }
}

/** Why the server refused, as a key the page says in its own words. */
export function overviewErrorKey(error, fallback = 'load') {
  if (!error?.status) return `${KEY}.errors.network`
  const code = error.code || error.data?.code || ''
  if (error.status === 403)
    return `${KEY}.errors.${code === 'GEN_FORBIDDEN_SCOPE' ? 'outOfReach' : 'forbidden'}`
  if (error.status === 404) return `${KEY}.errors.missing`
  return `${KEY}.errors.${fallback}`
}
