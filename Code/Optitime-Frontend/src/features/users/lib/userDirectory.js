/**
 * The people directory: how an account row is built and named, in one place so
 * the list, the editor and the dialogs agree. (The server finds, narrows,
 * orders and counts them.)
 *
 * Instructors and students keep their own pages, because their accounts carry
 * profile data this screen does not edit (specialization and teaching hours, or
 * university number and year level). They are still listed here — an
 * administrator needs to find and suspend any account — but their role is left
 * to those pages.
 */

import { roleIcon, roleName, safeColor } from '@/features/roles/lib/roleIdentity'
import { relativeFormat } from '@/lib/formats'
import { initialsOf, localName } from '@/lib/names'

/** Roles whose accounts are created and re-assigned on their own pages. */
export const PROFILE_ROLES = Object.freeze(['instructor', 'student'])

export const EMAIL_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/

/** A sign-in number (university or employee): letters, digits, dot, dash, underscore. */
export const USERNAME_PATTERN = /^[A-Za-z0-9._-]{3,50}$/
export const PHONE_PATTERN = /^[0-9+\-\s()]{5,20}$/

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
    // The administrative office a staff account works in (Phase 3, step 4).
    unitId: apiUser.administrative_unit_id ?? '',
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
    // What a staff account signs in with besides the e-mail.
    employeeNumber: apiUser.employee_number ?? '',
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
    const facultyName = localName(faculty, locale)
    for (const department of faculty.departments || []) {
      index.set(department.id, {
        facultyId: faculty.id,
        facultyName,
        departmentName: localName(department, locale),
        color: safeColor(faculty.color),
      })
    }
  }
  return index
}

/** Everything a row, the editor header and the dialogs display. */
export function decorateUser(user, { locale, t, te, currentUserId, departmentIndex, unitIndex }) {
  const place = departmentIndex.get(user.departmentId) ?? null
  const unit = unitIndex?.get(user.unitId) ?? null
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
    unitCode: unit?.code ?? '',
    unitName: unit ? localName(unit, locale) : '',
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
    const formatter = relativeFormat(locale, {
      numeric: 'auto',
    })
    return formatter.format(Math.round(seconds / divisor), unit)
  } catch {
    return new Date(at).toISOString().slice(0, 10)
  }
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
