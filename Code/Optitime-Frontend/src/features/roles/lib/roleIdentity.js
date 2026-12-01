/**
 * How a role is named, coloured and ordered on screen.
 *
 * The original seeder stored each system role's code as its Arabic name
 * ("admin") and gave every role the same colour. Those placeholders are
 * detected here and replaced with the localized system names, so the page reads
 * correctly even before the data is cleaned up.
 */

/**
 * The sixteen system roles of the v2 plan, in order of reach: the whole
 * institution first, then a faculty, a department, and finally the roles that
 * act only on their holder's own records.
 */
export const SYSTEM_ORDER = [
  'admin',
  'executive',
  'academics_officer',
  'exam_officer',
  'admission_officer',
  'finance_officer',
  'hr_officer',
  'librarian',
  'dean',
  'coordinator',
  'department_head',
  'advisor',
  'instructor',
  'employee',
  'student',
  'applicant',
]

const ROLE_ICONS = {
  admin: 'bi bi-shield-lock-fill',
  executive: 'bi bi-graph-up-arrow',
  academics_officer: 'bi bi-journal-bookmark-fill',
  exam_officer: 'bi bi-journal-check',
  admission_officer: 'bi bi-person-plus-fill',
  finance_officer: 'bi bi-cash-coin',
  hr_officer: 'bi bi-people-fill',
  librarian: 'bi bi-book-half',
  dean: 'bi bi-bank2',
  coordinator: 'bi bi-diagram-3-fill',
  department_head: 'bi bi-diagram-2-fill',
  advisor: 'bi bi-compass-fill',
  instructor: 'bi bi-person-video3',
  employee: 'bi bi-briefcase-fill',
  student: 'bi bi-mortarboard-fill',
  applicant: 'bi bi-envelope-paper-fill',
}

/** Mid-tone colours: white text stays readable on each (they tint avatars too). */
export const ROLE_PALETTE = [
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

export const DEFAULT_ROLE_COLOR = '#6d5efc'

/** Lowercase letter first, then lowercase letters, digits or underscores. */
export const CODE_PATTERN = /^[a-z][a-z0-9_]*$/

const HEX = /^#[0-9a-f]{6}$/i

export function safeColor(value) {
  return HEX.test(String(value || '')) ? value : DEFAULT_ROLE_COLOR
}

function text(value) {
  return String(value ?? '').trim()
}

function isPlaceholder(value, code) {
  const name = text(value).toLowerCase()
  return !name || name === String(code || '').toLowerCase()
}

/** The role's name in the interface language. */
export function roleName(role, { t, te, locale }) {
  const own = locale === 'ar' ? role.name_ar : role.name_en
  if (!isPlaceholder(own, role.code)) return text(own)
  if (te(`roles.${role.code}`)) return t(`roles.${role.code}`)
  const other = locale === 'ar' ? role.name_en : role.name_ar
  return isPlaceholder(other, role.code) ? role.code : text(other)
}

/** The other language's name, when it adds something. */
export function roleAltName(role, i18n) {
  const alt = text(i18n.locale === 'ar' ? role.name_en : role.name_ar)
  if (isPlaceholder(alt, role.code)) return ''
  return alt === roleName(role, i18n) ? '' : alt
}

/** The role's description, or a built-in summary for system roles. */
export function roleBlurb(role, { t, te }) {
  const description = text(role.description)
  if (description) return description
  const key = `pages.rolesManagement.systemBlurbs.${role.code}`
  return te(key) ? t(key) : ''
}

export function roleIcon(code) {
  return ROLE_ICONS[code] || ''
}

export function roleInitials(name) {
  const words = text(name).split(/\s+/).filter(Boolean)
  if (!words.length) return '?'
  const letters =
    words.length === 1 ? [...words[0]].slice(0, 2) : [[...words[0]][0], [...words[1]][0]]
  return letters.join('').toUpperCase()
}

export function sortRoles(roles) {
  const rank = (role) => {
    const at = SYSTEM_ORDER.indexOf(role.code)
    return at < 0 ? SYSTEM_ORDER.length : at
  }
  return [...roles].sort(
    (a, b) =>
      rank(a) - rank(b) ||
      text(a.created_at).localeCompare(text(b.created_at)) ||
      a.code.localeCompare(b.code),
  )
}

/** A code suggested from the English name: "Lab supervisor" → "lab_supervisor". */
export function codeFromName(name) {
  let code = text(name)
    .toLowerCase()
    .normalize('NFKD')
    .replace(/[^a-z0-9]+/g, '_')
    .replace(/^_+|_+$/g, '')
  if (code && !/^[a-z]/.test(code)) code = `role_${code}`
  return code.slice(0, 50)
}
