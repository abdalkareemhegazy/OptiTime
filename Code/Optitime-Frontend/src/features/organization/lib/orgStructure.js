/**
 * The academic structure: faculties, the departments inside them, and how much
 * each one holds. One place decides how they are named, coloured, counted,
 * searched and ordered, so the cards, the tree and the editor always agree.
 */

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

/** Lowercase letter first, then letters, digits, dashes or underscores. */
export const CODE_PATTERN = /^[a-z][a-z0-9_-]*$/

export const MAX_GRADUATION_HOURS = 400
export const MAX_STUDY_YEARS = 10

const HEX = /^#[0-9a-f]{6}$/i

export function safeColor(value) {
  return HEX.test(String(value || '')) ? value : DEFAULT_FACULTY_COLOR
}

function text(value) {
  return String(value ?? '').trim()
}

/** The name in the reading language, falling back to the other one. */
export function entityName(entity, locale) {
  const own = text(locale === 'ar' ? entity?.name_ar : entity?.name_en)
  const other = text(locale === 'ar' ? entity?.name_en : entity?.name_ar)
  return own || other || text(entity?.code)
}

/** The other language's name, when it says something different. */
export function entityAltName(entity, locale) {
  const alt = text(locale === 'ar' ? entity?.name_en : entity?.name_ar)
  return alt && alt !== entityName(entity, locale) ? alt : ''
}

export function initialsOf(name) {
  const words = text(name).split(/\s+/).filter(Boolean)
  if (!words.length) return '?'
  const letters =
    words.length === 1 ? [...words[0]].slice(0, 2) : [[...words[0]][0], [...words[1]][0]]
  return letters.join('').toUpperCase()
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
 * totals each card and node shows.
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

export function structureTotals(faculties) {
  return faculties.reduce(
    (totals, faculty) => ({
      faculties: totals.faculties + 1,
      activeFaculties: totals.activeFaculties + (faculty.is_active ? 1 : 0),
      departments: totals.departments + faculty.departments.length,
      activeDepartments:
        totals.activeDepartments + faculty.departments.filter((item) => item.is_active).length,
      courses: totals.courses + faculty.courses_count,
      members: totals.members + faculty.members_count,
    }),
    {
      faculties: 0,
      activeFaculties: 0,
      departments: 0,
      activeDepartments: 0,
      courses: 0,
      members: 0,
    },
  )
}

function matches(entity, query, locale) {
  if (!query) return true
  return [entityName(entity, locale), entityAltName(entity, locale), entity.code].some((value) =>
    String(value || '')
      .toLowerCase()
      .includes(query),
  )
}

const SORTERS = {
  code: (a, b) => String(a.code || '').localeCompare(String(b.code || '')),
  departments: (a, b) => b.departments.length - a.departments.length,
  courses: (a, b) => b.courses_count - a.courses_count,
  members: (a, b) => b.members_count - a.members_count,
}

/**
 * Search and filter the whole structure at once: a faculty stays when it
 * matches (with all its departments) or when one of its departments does (with
 * only those). `status` keeps all, only active, or only switched-off rows.
 */
export function filterStructure(
  faculties,
  { query = '', status = 'all', sort = 'code', locale = 'ar' } = {},
) {
  const needle = query.trim().toLowerCase()
  const keepStatus = (entity) =>
    status === 'all' || (status === 'active') === Boolean(entity.is_active)

  const result = []
  for (const faculty of faculties) {
    const facultyMatches = matches(faculty, needle, locale)
    const departments = faculty.departments
      .filter((department) => keepStatus(department))
      .filter((department) => facultyMatches || matches(department, needle, locale))

    const keep = needle
      ? facultyMatches || departments.length > 0
      : status === 'all' || keepStatus(faculty) || departments.length > 0
    if (!keep) continue
    if (status !== 'all' && !keepStatus(faculty) && departments.length === 0) continue

    result.push({
      ...faculty,
      departments,
      hiddenDepartments: faculty.departments.length - departments.length,
    })
  }

  return result.sort(SORTERS[sort] || SORTERS.code)
}

/** Faculty and department codes are unique across the whole institution. */
export function codeTaken(structure, kind, code, ownId) {
  const wanted = text(code).toLowerCase()
  if (!wanted) return false
  const rows = kind === 'faculty' ? structure : structure.flatMap((faculty) => faculty.departments)
  return rows.some((row) => String(row.code).toLowerCase() === wanted && row.id !== ownId)
}

/** What the cards, the tree and the dialogs display for one department. */
export function decorateDepartment(department, locale, color = DEFAULT_FACULTY_COLOR) {
  const name = entityName(department, locale)
  return {
    id: department.id,
    kind: 'department',
    entity: department,
    name,
    altName: entityAltName(department, locale),
    initials: initialsOf(name),
    icon: department.icon_url || '',
    code: department.code,
    // A department is shown in the colour of the faculty it sits in.
    color,
    isActive: department.is_active,
    courses: department.courses_count,
    members: department.members_count,
  }
}

/** The same for a faculty, with its departments decorated too. */
export function decorateFaculty(faculty, locale) {
  const name = entityName(faculty, locale)
  return {
    id: faculty.id,
    kind: 'faculty',
    entity: faculty,
    name,
    altName: entityAltName(faculty, locale),
    initials: initialsOf(name),
    icon: faculty.icon_url || '',
    code: faculty.code,
    color: safeColor(faculty.color),
    isActive: faculty.is_active,
    courses: faculty.courses_count,
    members: faculty.members_count,
    years: faculty.studying_level,
    graduationHours: faculty.graduation_hours,
    hiddenDepartments: faculty.hiddenDepartments || 0,
    departments: faculty.departments.map((department) =>
      decorateDepartment(department, locale, safeColor(faculty.color)),
    ),
    activeDepartments: faculty.departments.filter((department) => department.is_active).length,
  }
}
