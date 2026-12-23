/**
 * The academic structure: faculties, the departments inside them, and how much
 * each one holds. One place decides how they are coded, coloured and counted,
 * so the structure's page and every page that reads it agree.
 */

import { text } from '@/lib/names'

export const DEFAULT_FACULTY_COLOR = '#5a43f0'

/** Mid-tone colours: white text stays readable on each. */
export const ORG_PALETTE = [
  '#5a43f0',
  '#7c3aed',
  '#c026d3',
  '#db2777',
  '#e11d48',
  '#ea580c',
  '#d97706',
  '#65a30d',
  '#059669',
  '#0d9488',
  '#0891b2',
  '#2563eb',
  '#475569',
]

/** A faculty's code: lowercase letter first, then letters, digits, dashes or underscores. */
export const CODE_PATTERN = /^[a-z][a-z0-9_-]*$/

/**
 * A department's code: two to four capital letters (SE, ACC). It goes into
 * the university numbers of the department's students.
 */
export const DEPARTMENT_CODE_PATTERN = /^[A-Z]{2,4}$/

const FILLER_WORDS = new Set(['AND', 'OF', 'THE', 'FOR', 'IN', 'ON'])

/**
 * A department code from the English name, as the server makes them:
 * the initials of its words (Software Engineering → SE), or the start of its
 * one word (Accounting → ACC), with further tries when those are taken.
 */
export function departmentCodeFromName(name, isTaken = () => false) {
  const words = text(name)
    .toUpperCase()
    .split(/[^A-Z]+/)
    .filter((word) => word && !FILLER_WORDS.has(word))
  if (!words.length) return ''
  const [first, second] = words
  const candidates = []
  if (words.length > 1)
    candidates.push(
      words
        .map((word) => word[0])
        .join('')
        .slice(0, 4),
    )
  candidates.push(first.slice(0, 3), first.slice(0, 4))
  if (second) candidates.push(first.slice(0, 2) + second[0], first.slice(0, 3) + second[0])
  candidates.push(first.slice(0, 2))
  return (
    candidates.find((code) => DEPARTMENT_CODE_PATTERN.test(code) && !isTaken(code)) ??
    candidates.find((code) => DEPARTMENT_CODE_PATTERN.test(code)) ??
    ''
  )
}

export const MAX_GRADUATION_HOURS = 400
export const MAX_STUDY_YEARS = 10

const HEX = /^#[0-9a-f]{6}$/i

export function safeColor(value) {
  return HEX.test(String(value || '')) ? value : DEFAULT_FACULTY_COLOR
}

/** A code suggested from the English name: "Applied Sciences" → "applied_sciences". */
export function codeFromName(name) {
  let code = text(name)
    .toLowerCase()
    .normalize('NFKD')
    .replace(/[^a-z0-9]+/g, '_')
    .replace(/^_+|_+$/g, '')
  if (code && !/^[a-z]/.test(code)) code = `x_${code}`
  return code.slice(0, 50)
}

function count(value) {
  return Number.isFinite(Number(value)) ? Number(value) : 0
}

/**
 * Nests the two API lists into faculties with their departments, and adds the
 * totals each one shows.
 *
 * @param {Array} faculties  rows from /admin/faculties
 * @param {Array} departments  rows from /admin/departments
 */
export function buildStructure(faculties, departments) {
  const byFaculty = new Map(
    (faculties || []).map((faculty) => [
      faculty.id,
      {
        ...faculty,
        color: safeColor(faculty.color),
        graduation_hours: count(faculty.graduation_hours),
        studying_level: count(faculty.studying_level),
        is_active: faculty.is_active !== false,
        courses_count: count(faculty.courses_count),
        members_count: count(faculty.members_count),
        departments: [],
      },
    ]),
  )

  // A department whose faculty is missing would otherwise vanish from the page.
  const orphans = []
  for (const department of departments || []) {
    const row = {
      ...department,
      is_active: department.is_active !== false,
      courses_count: count(department.courses_count),
      members_count: count(department.members_count),
    }
    const faculty = byFaculty.get(department.faculty_id)
    if (faculty) faculty.departments.push(row)
    else orphans.push(row)
  }

  const byCode = (a, b) => String(a.code || '').localeCompare(String(b.code || ''))
  const list = [...byFaculty.values()]
  for (const faculty of list) {
    faculty.departments.sort(byCode)
    faculty.departments_count = faculty.departments.length
    faculty.active_departments_count = faculty.departments.filter((item) => item.is_active).length
  }

  return { faculties: list.sort(byCode), orphans }
}

/** Faculty and department codes are unique across the whole institution. */
export function codeTaken(structure, kind, code, ownId) {
  const wanted = text(code).toLowerCase()
  if (!wanted) return false
  const rows = kind === 'faculty' ? structure : structure.flatMap((faculty) => faculty.departments)
  return rows.some((row) => String(row.code).toLowerCase() === wanted && row.id !== ownId)
}
