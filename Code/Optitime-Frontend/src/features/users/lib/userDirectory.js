import { passwordMeetsRules } from '@/features/account/lib/passwordRules'
/**
 * The people directory: how an account row is built, named, grouped, searched
 * and ordered. One place so the list, the editor and the dialogs agree.
 *
 * Instructors and students keep their own pages, because their accounts carry
 * profile data this screen does not edit (specialization and teaching hours, or
 * university number and year level). They are still listed here — an
 * administrator needs to find and suspend any account — but their role is left
 * to those pages.
 */

import { roleIcon, roleName, safeColor } from '@/features/roles/lib/roleIdentity'

/** Roles whose accounts are created and re-assigned on their own pages. */
export const PROFILE_ROLES = Object.freeze(['instructor', 'student'])

export const EMAIL_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/
export const MIN_PASSWORD_LENGTH = 8
/** A sign-in number (university or employee): letters, digits, dot, dash, underscore. */
export const USERNAME_PATTERN = /^[A-Za-z0-9._-]{3,50}$/
export const PHONE_PATTERN = /^[0-9+\-\s()]{5,20}$/

/** The states an account can be in, in the order the editor offers them. */
export const ACCOUNT_STATUSES = Object.freeze([
  'active',
  'inactive',
  'suspended',
  'pending_activation',
  'locked',
])
/** Set by the server after too many wrong passwords, never by hand. */
export const AUTOMATIC_STATUSES = Object.freeze(['locked'])

function text(value) {
  return String(value ?? '').trim()
}

export function initialsOf(name) {
  const words = text(name).split(/\s+/).filter(Boolean)
  if (!words.length) return '?'
  const letters =
    words.length === 1 ? [...words[0]].slice(0, 2) : [[...words[0]][0], [...words[1]][0]]
  return letters.join('').toUpperCase()
}

/** One API row plus the structure lists, flattened into what the page needs. */
export function mapUser(apiUser, departmentIndex) {
  const departmentId = apiUser.department_id ?? ''
  const place = departmentIndex.get(departmentId) ?? null
  return {
    id: apiUser.id,
    name: apiUser.full_name ?? '',
    email: apiUser.email ?? '',
    avatar: apiUser.avatar_url ?? '',
    role: apiUser.role ?? null,
    roleId: apiUser.role_id ?? '',
    roleCode: apiUser.role?.code ?? '',
    departmentId,
    facultyId: place?.facultyId ?? '',
    isActive: apiUser.is_active !== false,
    status: apiUser.status ?? (apiUser.is_active === false ? 'inactive' : 'active'),
    isLocked: apiUser.is_locked === true,
    twoFactor: apiUser.two_factor_enabled === true,
    mustChangePassword: apiUser.must_change_password === true,
    lockedUntil: apiUser.locked_until ?? null,
    failedAttempts: Number(apiUser.failed_login_attempts) || 0,
    passwordUpdatedAt: apiUser.password_updated_at ?? null,
    isAdministrator: (apiUser.role_assignments ?? []).some(
      (assignment) => assignment.role?.code === 'admin' && assignment.scope_type === 'global',
    ),
    nameEn: apiUser.name_en ?? '',
    phone: apiUser.phone ?? '',
    username: apiUser.username ?? '',
    userType: apiUser.user_type ?? 'staff',
    // Every role the account holds, the primary one included.
    assignments: Array.isArray(apiUser.role_assignments) ? apiUser.role_assignments : [],
    // The account the installation was set up with: it cannot be deleted,
    // switched off, or moved to another role.
    isProtected: apiUser.is_protected === true,
    lastLoginAt: apiUser.last_login_at ?? null,
    createdAt: apiUser.created_at ?? null,
    teaching: Number(apiUser.section_assignments_count) || 0,
  }
}

/** Department id → its own and its faculty's names, for the row and the editor. */
export function buildDepartmentIndex(faculties, locale) {
  const index = new Map()
  for (const faculty of faculties || []) {
    const facultyName = pickName(faculty, locale)
    for (const department of faculty.departments || []) {
      index.set(department.id, {
        facultyId: faculty.id,
        facultyName,
        departmentName: pickName(department, locale),
        color: safeColor(faculty.color),
      })
    }
  }
  return index
}

function pickName(entity, locale) {
  const own = text(locale === 'ar' ? entity?.name_ar : entity?.name_en)
  return own || text(locale === 'ar' ? entity?.name_en : entity?.name_ar) || text(entity?.code)
}

/** Everything a row, the editor header and the dialogs display. */
export function decorateUser(user, { locale, t, te, currentUserId, departmentIndex }) {
  const place = departmentIndex.get(user.departmentId) ?? null
  const role = user.role
  return {
    id: user.id,
    user,
    name: user.name,
    email: user.email,
    avatar: user.avatar,
    initials: initialsOf(user.name),
    roleCode: user.roleCode,
    roleName: role ? roleName(role, { t, te, locale }) : t('pages.usersManagement.row.noRole'),
    roleColor: safeColor(role?.sidebar_color),
    roleIcon: roleIcon(user.roleCode) || 'bi bi-person-badge',
    roleActive: role ? role.is_active !== false : true,
    facultyName: place?.facultyName ?? '',
    departmentName: place?.departmentName ?? '',
    isActive: user.isActive,
    status: user.status,
    isLocked: user.isLocked,
    twoFactor: user.twoFactor,
    mustChangePassword: user.mustChangePassword,
    // Roles held beside the primary one (a head of department who also teaches).
    extraRoles: user.assignments
      .filter((assignment) => assignment.role_id !== user.roleId)
      .map((assignment) => (assignment.role ? roleName(assignment.role, { t, te, locale }) : ''))
      .filter(Boolean),
    isProtected: user.isProtected === true,
    isSelf: user.id === currentUserId,
    // A profile account is edited here, but its role belongs to its own page.
    hasProfile: PROFILE_ROLES.includes(user.roleCode),
    teaching: user.teaching,
    lastLoginAt: user.lastLoginAt,
  }
}

const SORTERS = {
  name: (a, b) => a.name.localeCompare(b.name),
  role: (a, b) => a.roleName.localeCompare(b.roleName) || a.name.localeCompare(b.name),
  lastLogin: (a, b) => time(b.lastLoginAt) - time(a.lastLoginAt) || a.name.localeCompare(b.name),
  newest: (a, b) => time(b.user.createdAt) - time(a.user.createdAt),
}

function time(value) {
  return value ? new Date(value).getTime() || 0 : 0
}

/**
 * @param {Array} views  decorated rows
 * @param {{query?: string, scope?: string, status?: string, role?: string, sort?: string}} options
 *   scope: all | staff | instructor | student
 *   status: all | active | inactive | locked | suspended | never
 */
export function filterUsers(
  views,
  { query = '', scope = 'staff', status = 'all', role = '', sort = 'name' } = {},
) {
  const needle = query.trim().toLowerCase()
  const result = views.filter((view) => {
    if (scope === 'staff' && view.hasProfile) return false
    if ((scope === 'instructor' || scope === 'student') && view.roleCode !== scope) return false
    if (status === 'active' && view.status !== 'active') return false
    if (status === 'inactive' && view.isActive) return false
    if (status === 'locked' && !(view.isLocked || view.status === 'locked')) return false
    if (status === 'suspended' && view.status !== 'suspended') return false
    if (status === 'never' && view.lastLoginAt) return false
    if (role && view.roleCode !== role) return false
    if (!needle) return true
    return [
      view.name,
      view.user.nameEn,
      view.email,
      view.user.username,
      view.user.phone,
      view.roleName,
      view.facultyName,
      view.departmentName,
    ].some((value) =>
      String(value || '')
        .toLowerCase()
        .includes(needle),
    )
  })
  return result.sort(SORTERS[sort] || SORTERS.name)
}

export function directoryTotals(views) {
  return views.reduce(
    (totals, view) => ({
      all: totals.all + 1,
      staff: totals.staff + (view.hasProfile ? 0 : 1),
      instructors: totals.instructors + (view.roleCode === 'instructor' ? 1 : 0),
      students: totals.students + (view.roleCode === 'student' ? 1 : 0),
      active: totals.active + (view.isActive ? 1 : 0),
      inactive: totals.inactive + (view.isActive ? 0 : 1),
      never: totals.never + (view.lastLoginAt ? 0 : 1),
      locked: totals.locked + (view.isLocked || view.status === 'locked' ? 1 : 0),
      suspended: totals.suspended + (view.status === 'suspended' ? 1 : 0),
      twoFactor: totals.twoFactor + (view.twoFactor ? 1 : 0),
    }),
    {
      all: 0,
      staff: 0,
      instructors: 0,
      students: 0,
      active: 0,
      inactive: 0,
      never: 0,
      locked: 0,
      suspended: 0,
      twoFactor: 0,
    },
  )
}

/** "Never", "just now", "3 days ago" — in the reading language, Latin digits. */
export function lastSeenLabel(value, { locale, t, now = Date.now() }) {
  if (!value) return t('pages.usersManagement.row.never')
  const at = new Date(value).getTime()
  if (!at) return t('pages.usersManagement.row.never')

  const seconds = Math.round((at - now) / 1000)
  const steps = [
    [60, 'second', 1],
    [3600, 'minute', 60],
    [86400, 'hour', 3600],
    [2592000, 'day', 86400],
    [31536000, 'month', 2592000],
    [Infinity, 'year', 31536000],
  ]
  const magnitude = Math.abs(seconds)
  if (magnitude < 45) return t('pages.usersManagement.row.justNow')
  const [, unit, divisor] = steps.find(([limit]) => magnitude < limit)
  try {
    const formatter = new Intl.RelativeTimeFormat(locale === 'ar' ? 'ar-EG-u-nu-latn' : 'en-GB', {
      numeric: 'auto',
    })
    return formatter.format(Math.round(seconds / divisor), unit)
  } catch {
    return new Date(at).toISOString().slice(0, 10)
  }
}

/** The server's rule: the minimum length (a setting), a letter and a digit. */
export function passwordAcceptable(value) {
  return passwordMeetsRules(value)
}

const PASSWORD_ALPHABET = {
  lower: 'abcdefghijkmnopqrstuvwxyz',
  upper: 'ABCDEFGHJKLMNPQRSTUVWXYZ',
  digit: '23456789',
  symbol: '!@#$%^&*-_=+?',
}

/**
 * A password an administrator can hand over: random, and guaranteed to satisfy
 * every rule the strength meter checks. Letters that look alike are left out.
 */
export function generatePassword(length = 16) {
  const all = Object.values(PASSWORD_ALPHABET).join('')
  const pick = (alphabet) => alphabet[randomInt(alphabet.length)]
  const characters = Object.values(PASSWORD_ALPHABET).map(pick)
  while (characters.length < length) characters.push(pick(all))

  // Shuffle so the guaranteed characters are not always in front.
  for (let i = characters.length - 1; i > 0; i -= 1) {
    const j = randomInt(i + 1)
    ;[characters[i], characters[j]] = [characters[j], characters[i]]
  }
  return characters.join('')
}

function randomInt(bound) {
  const crypto = typeof globalThis !== 'undefined' ? globalThis.crypto : null
  if (crypto?.getRandomValues) {
    const limit = Math.floor(0xffffffff / bound) * bound
    const buffer = new Uint32Array(1)
    let value = limit
    while (value >= limit) {
      crypto.getRandomValues(buffer)
      value = buffer[0]
    }
    return value % bound
  }
  return Math.floor(Math.random() * bound)
}
