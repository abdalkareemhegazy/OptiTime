/**
 * A faculty, department or office as its file edits it: what it starts as,
 * how its code is written and suggested, what is wrong with it, and what is
 * sent. The server checks all of it again.
 */
import {
  CODE_PATTERN as FACULTY_CODE,
  DEFAULT_FACULTY_COLOR,
  DEPARTMENT_CODE_PATTERN,
  MAX_GRADUATION_HOURS,
  MAX_STUDY_YEARS,
  codeFromName,
  departmentCodeFromName,
} from '@/features/organization/lib/orgStructure'
import {
  CODE_MAX as UNIT_CODE_MAX,
  CODE_PATTERN as UNIT_CODE,
  EMAIL_PATTERN,
  MAX_DEPTH,
  PHONE_PATTERN,
  depthOf,
  heightOf,
  suggestUnitCode,
} from '@/features/organization/lib/units'
import { codeText, text } from '@/lib/names'

export const FACULTY_CODE_MAX = 50
export const NAME_MAX = 150
/** A faculty that says nothing of itself studies for four years. */
const YEARS = 4

const named = (row) => ({
  code: row.code ?? '',
  name_ar: row.name_ar ?? '',
  name_en: row.name_en ?? '',
})

/** What each kind starts as: blank, or as it is saved. */
export const DRAFTS = {
  faculty: (row = {}) => ({
    ...named(row),
    color: row.color || DEFAULT_FACULTY_COLOR,
    building_id: row.building_id ?? '',
    studying_level: row.studying_level ?? YEARS,
    graduation_hours: row.graduation_hours ?? 0,
    is_active: row.is_active ?? true,
  }),
  department: (row = {}) => ({
    faculty_id: row.faculty_id ?? '',
    ...named(row),
    is_active: row.is_active ?? true,
  }),
  unit: (row = {}) => ({
    parent_id: row.parent_id ?? '',
    ...named(row),
    building_id: row.building_id ?? '',
    email: row.email ?? '',
    phone: row.phone ?? '',
    is_active: row.is_active ?? true,
  }),
}

/** A code as it is typed: a faculty's in small letters, a department's in a few capitals, an office's in capitals. */
const SHAPES = {
  faculty: (value) =>
    String(value ?? '')
      .toLowerCase()
      .replace(/[\s_]+/g, '_')
      .slice(0, FACULTY_CODE_MAX),
  department: (value) =>
    String(value ?? '')
      .toUpperCase()
      .replace(/[^A-Z]/g, '')
      .slice(0, 4),
  unit: (value) => codeText(value).slice(0, UNIT_CODE_MAX),
}
export const shapeCode = (kind, value) => SHAPES[kind](value)

/** The rows each kind's code must differ from. */
const SAME_KIND = {
  faculty: ({ faculties }) => faculties,
  department: ({ faculties }) => faculties.flatMap((faculty) => faculty.departments),
  unit: ({ units }) => units,
}

const taken = (kind, rows, code, ownId) =>
  SAME_KIND[kind](rows).some(
    (row) => row.id !== ownId && text(row.code).toLowerCase() === text(code).toLowerCase(),
  )

/** A code from the English name, numbered or tried another way while it is taken. */
export function suggestedCode(kind, name, rows, ownId) {
  if (kind === 'department') {
    return departmentCodeFromName(name, (code) => taken(kind, rows, code, ownId))
  }
  if (kind === 'unit') return suggestUnitCode(name, rows.units, ownId)
  const base = codeFromName(name)
  let code = base
  for (let n = 2; base && taken(kind, rows, code, ownId); n += 1) {
    code = `${base.slice(0, FACULTY_CODE_MAX - 4)}_${n}`
  }
  return code
}

const CODE_RULES = {
  faculty: (code) => code.length >= 2 && FACULTY_CODE.test(code),
  department: (code) => DEPARTMENT_CODE_PATTERN.test(code),
  unit: (code) => code.length >= 2 && UNIT_CODE.test(code),
}
const whole = (value, least, most) => Number.isInteger(value) && value >= least && value <= most

/** What each kind may have wrong beyond its names and code. */
const OWN = {
  faculty: (draft) => ({
    graduation_hours: !whole(draft.graduation_hours, 0, MAX_GRADUATION_HOURS) && [
      'hoursRange',
      { max: MAX_GRADUATION_HOURS },
    ],
    studying_level: !whole(draft.studying_level, 1, MAX_STUDY_YEARS) && [
      'yearsRange',
      { max: MAX_STUDY_YEARS },
    ],
  }),
  department: (draft) => ({ faculty_id: !draft.faculty_id && ['facultyRequired'] }),
  unit: (draft, rows, ownId) => {
    // The tree stays within its levels, with everything under this office.
    const height = ownId ? heightOf(rows.units, ownId) : 1
    const depth = (draft.parent_id ? depthOf(rows.units, draft.parent_id) : 0) + height
    return {
      parent_id: depth > MAX_DEPTH && ['tooDeep', { max: MAX_DEPTH }],
      email: text(draft.email) && !EMAIL_PATTERN.test(text(draft.email)) && ['emailFormat'],
      phone: text(draft.phone) && !PHONE_PATTERN.test(text(draft.phone)) && ['phoneFormat'],
    }
  },
}

/**
 * What is wrong with a draft, by field, as `[i18n key, values]`.
 *
 * @param {'faculty' | 'department' | 'unit'} kind
 * @param {{ faculties: any[], units: any[] }} rows
 */
export function problemsOf(kind, draft, rows, ownId) {
  const code = text(draft.code)
  const found = {
    name_ar: !text(draft.name_ar) && ['nameRequired'],
    name_en: !text(draft.name_en) && ['nameRequired'],
    code:
      (!code && ['codeRequired']) ||
      (!CODE_RULES[kind](code) && [`codeFormat.${kind}`, { max: UNIT_CODE_MAX }]) ||
      (taken(kind, rows, code, ownId) && ['codeTaken']),
    ...OWN[kind](draft, rows, ownId),
  }
  return Object.fromEntries(Object.entries(found).filter(([, wrong]) => wrong))
}

/** What is sent: names trimmed, a choice left empty sent as none. */
export function bodyOf(kind, draft) {
  const body = { ...draft, name_ar: text(draft.name_ar), name_en: text(draft.name_en) }
  for (const field of ['building_id', 'parent_id']) if (field in body) body[field] ||= null
  if (kind === 'unit') Object.assign(body, { email: text(draft.email), phone: text(draft.phone) })
  return body
}
