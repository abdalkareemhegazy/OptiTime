/**
 * A faculty, department or administrative unit as the structure page reads
 * it: who leads it, what it holds, and whether an open one lacks a leader who
 * holds the post.
 */
import { addDays, toYmd } from '@/lib/clock'
import { folded, localName, text } from '@/lib/names'

export const STATES = ['ready', 'lacking', 'closed']

/** The colour each state is said in. */
export const STATE_LOOKS = { ready: 'is-success', lacking: 'is-danger', closed: 'is-plain' }

/** What an open one may lack, in the order it is put right. */
export const LACKS = ['lapsed', 'vacant', 'underClosed', 'endingSoon']

/** An acting term ending within so many days is said before it ends. */
export const SOON_DAYS = 30

/** What each kind is drawn with. */
export const KIND_ICONS = {
  faculty: 'bi bi-bank',
  department: 'bi bi-diagram-2',
  unit: 'bi bi-building',
}

/** Where each kind's leader is in its row. */
export const POSTS = { faculty: 'dean', department: 'head', unit: 'manager' }

/**
 * Who leads it, as the page says it: acting until a date, or named but no
 * longer holding the post (a lapsed acting term, an account that cannot sign
 * in), which is said rather than hidden.
 */
export function leaderOf(person, locale, today = toYmd()) {
  if (!person?.id) return null
  const own = text(locale === 'ar' ? person.name : person.name_en)
  const endsAt = person.ends_at ? toYmd(new Date(person.ends_at)) : ''
  return {
    id: person.id,
    name: own || text(person.name) || text(person.name_en) || text(person.email),
    email: text(person.email),
    endsAt,
    acting: Boolean(endsAt),
    lapsed: person.in_force === false,
    soon: Boolean(endsAt) && person.in_force !== false && endsAt <= addDays(today, SOON_DAYS),
    outside: person.in_unit === false,
  }
}

/**
 * @param {any} row a faculty, department or unit of `GET /organization/register`
 * @param {'faculty' | 'department' | 'unit'} kind
 * @param {{ locale: string, today: string, above?: any, aboveClosed?: boolean, depth?: number, tint?: string }} where
 *   `above` is the faculty or unit it is under, `aboveClosed` whether anything above it is closed
 */
export function viewOf(
  row,
  kind,
  { locale, today, above = null, aboveClosed = false, depth = 0, tint = '' },
) {
  const name = localName(row, locale)
  const altName = localName(row, locale === 'ar' ? 'en' : 'ar')
  const leader = leaderOf(row[POSTS[kind]], locale, today)
  const isOpen = Boolean(row.is_active)
  const lacks = isOpen
    ? [
        leader?.lapsed && 'lapsed',
        !leader && 'vacant',
        aboveClosed && 'underClosed',
        leader?.soon && 'endingSoon',
      ].filter(Boolean)
    : []
  return {
    id: row.id,
    kind,
    row,
    side: kind === 'unit' ? 'units' : 'academic',
    code: row.code,
    name,
    altName: altName === name ? '' : altName,
    words: folded([row.code, row.name_ar, row.name_en, leader?.name, leader?.email].join(' ')),
    above,
    aboveName: above ? localName(above, locale) : '',
    depth,
    tint: tint || row.color || '',
    leader,
    counts: row.counts ?? {},
    isOpen,
    lacks,
    state: !isOpen ? 'closed' : lacks.length ? 'lacking' : 'ready',
  }
}

/**
 * Every faculty followed by its departments, and every unit followed by the
 * ones under it, each knowing what it is under and its branch.
 */
export function viewsOf({ faculties, units }, locale, today = toYmd()) {
  const academic = faculties.flatMap((faculty) => {
    const tint = faculty.color || ''
    const lead = { ...viewOf(faculty, 'faculty', { locale, today, tint }), branch: faculty.id }
    return [
      lead,
      ...faculty.departments.map((department) => ({
        ...viewOf(department, 'department', {
          locale,
          today,
          above: faculty,
          aboveClosed: !faculty.is_active,
          depth: 1,
          tint,
        }),
        branch: faculty.id,
      })),
    ]
  })

  const under = new Map()
  for (const unit of units) under.set(unit.parent_id, [...(under.get(unit.parent_id) ?? []), unit])
  const byId = new Map(units.map((unit) => [unit.id, unit]))
  const offices = []
  const walk = (unit, depth, branch, closedAbove) => {
    const above = byId.get(unit.parent_id) ?? null
    offices.push({
      ...viewOf(unit, 'unit', { locale, today, above, aboveClosed: closedAbove, depth }),
      branch,
    })
    for (const child of under.get(unit.id) ?? []) {
      walk(child, depth + 1, branch, closedAbove || !unit.is_active)
    }
  }
  // A unit whose parent is not there any more stands at the top, so it is not lost.
  units.filter((unit) => !byId.has(unit.parent_id)).forEach((root) => walk(root, 0, root.id, false))
  return [...academic, ...offices]
}
