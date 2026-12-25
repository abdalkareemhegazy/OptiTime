/**
 * A grade's components while they are edited, as a whole: the rows the editor
 * holds, what is wrong with them the way the server says it, and what is sent.
 */

import {
  MAX_COMPONENTS,
  MAX_MARK,
  normalizeComponent,
  numberOf,
  weightsTotal,
} from '@/features/exams/lib/assessmentComponents'

let seq = 0
const nextKey = () => `c${Date.now().toString(36)}${(seq += 1)}`

/**
 * One row of the editor. `linked` keeps "entered out of" equal to the weight
 * until someone sets it on its own, since that is what most parts are.
 */
export function toEditorRow(component) {
  const c = normalizeComponent(component)
  return {
    ...c,
    key: c.id || nextKey(),
    id: c.id || null,
    linked: c.max_mark === c.weight,
  }
}

export function newEditorRow(weight = 10) {
  return toEditorRow({ type: 'other', weight, max_mark: weight })
}

/** A ready set's rows. A row of the same name keeps its id, and the marks under it. */
export function rowsOfSet(items, current = []) {
  const byName = new Map(
    current.filter((row) => row.id).map((row) => [`${row.name_ar}`.trim(), row]),
  )
  return items.map((item) => {
    const same = byName.get(item.name_ar)
    const row = toEditorRow({ ...item, id: null })
    return same
      ? { ...row, key: same.key, id: same.id, marks: same.marks, highest: same.highest }
      : row
  })
}

/**
 * What is wrong with a set, the way the server would say it: `items` for the
 * set as a whole, `items.<i>.<field>` for a row.
 */
export function problemsOf(rows) {
  const found = {}
  const put = (key, reason) => {
    if (!found[key]) found[key] = reason
  }
  if (!rows.length) put('items', 'too_few')
  if (rows.length > MAX_COMPONENTS) put('items', 'too_many')

  const seen = { name_ar: new Set(), name_en: new Set() }
  rows.forEach((row, index) => {
    for (const field of ['name_ar', 'name_en']) {
      const name = `${row[field] ?? ''}`.trim().toLowerCase()
      if (!name) put(`items.${index}.${field}`, 'required')
      else if (seen[field].has(name)) put(`items.${index}.${field}`, 'duplicate')
      seen[field].add(name)
    }

    const weight = numberOf(row.weight)
    if (weight === null || weight <= 0 || weight > 100) put(`items.${index}.weight`, 'weight')
    const max = numberOf(row.max_mark)
    if (max === null || max <= 0 || max > MAX_MARK) put(`items.${index}.max_mark`, 'max_mark')
    else if (row.highest !== null && row.highest > max + 0.0001) {
      put(`items.${index}.max_mark`, 'below_marks')
    }
  })

  if (rows.filter((row) => row.is_final_exam).length > 1) put('items', 'final_twice')
  if (rows.length && Math.abs(weightsTotal(rows) - 100) > 0.005) put('items', 'weights_total')
  return found
}

export function toPayload(rows) {
  return rows.map((row) => ({
    id: row.id || null,
    name_ar: `${row.name_ar ?? ''}`.trim(),
    name_en: `${row.name_en ?? ''}`.trim(),
    type: row.type,
    weight: numberOf(row.weight),
    max_mark: numberOf(row.max_mark),
    is_final_exam: Boolean(row.is_final_exam),
  }))
}

/** Whether two sets divide a grade the same way, whoever they belong to. */
export function sameParts(one, other) {
  const said = (rows) => JSON.stringify(toPayload(rows).map((row) => ({ ...row, id: null })))
  return said(one) === said(other)
}

/** The server's reasons, keyed as `problemsOf` keys them. */
export function serverProblems(error) {
  const found = {}
  for (const [field, messages] of Object.entries(error?.data?.errors ?? {})) {
    found[field] = String([].concat(messages)[0] ?? '')
  }
  return found
}

const KEY = 'pages.examsSessionGrades.components'
const REASONS = new Set([
  'required',
  'duplicate',
  'too_long',
  'type',
  'weight',
  'max_mark',
  'below_marks',
  'unknown',
  'too_few',
  'too_many',
  'final_twice',
  'weights_total',
])

/** The i18n key a reason is said with. */
export function reasonKey(reason) {
  return `${KEY}.reasons.${REASONS.has(reason) ? reason : 'invalid'}`
}

/** What the server refuses a save with, and the word each is said with. */
const REFUSALS = {
  EXM_SUBJECT_CLOSED: 'closed',
  EXM_COMPONENTS_HAVE_MARKS: 'haveMarks',
  EXM_SETS_FULL: 'setsFull',
  GEN_WINDOW_CLOSED: 'windowClosed',
}
const BY_STATUS = { 403: 'forbidden', 404: 'missing', 422: 'checkFields' }

/** Why a save was refused, as a key. */
export function componentsErrorKey(error) {
  const why = error?.status
    ? (REFUSALS[error.data?.code] ?? BY_STATUS[error.status] ?? 'save')
    : 'network'
  return `${KEY}.errors.${why}`
}
