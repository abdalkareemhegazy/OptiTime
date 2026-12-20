import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { forgetAll } from '@/api/fresh'
import { authService } from '@/features/auth/api/auth.service'
import { ACTIVE_ROLE_STORAGE_KEY } from '@/constants/storageKeys'
import { loadAuthSession, saveAuthSession } from '@/lib/authSession'

function normalizePermissions(permissions) {
  if (!Array.isArray(permissions)) return []
  return [
    ...new Set(
      permissions
        .filter((permission) => typeof permission === 'string')
        .map((permission) => permission.replace(/\s+/g, '')),
    ),
  ]
}

function normalizeUser(userData) {
  if (!userData || typeof userData !== 'object') return null

  const rawRole = userData.role
  const role =
    rawRole && typeof rawRole === 'object'
      ? {
          key: rawRole.key ?? rawRole.code ?? 'unknown',
          name: rawRole.name ?? rawRole.name_en ?? rawRole.key ?? 'Unknown',
          nameAr: rawRole.nameAr ?? rawRole.name_ar ?? '',
          nameEn: rawRole.nameEn ?? rawRole.name_en ?? '',
          color: rawRole.color ?? rawRole.sidebar_color ?? '#334155',
        }
      : {
          key: typeof rawRole === 'string' ? rawRole : 'unknown',
          name: typeof rawRole === 'string' ? rawRole : 'Unknown',
          color: '#334155',
        }

  const permissions = normalizePermissions(userData.permissions)
  const roles = Array.isArray(userData.roles) ? userData.roles : []

  return {
    ...userData,
    role,
    roles,
    permissions,
    allPermissions: normalizePermissions(userData.allPermissions ?? permissions),
    security: {
      mustChangePassword: false,
      twoFactorEnabled: false,
      twoFactorRequired: false,
      twoFactorSetupRequired: false,
      ...(userData.security ?? {}),
    },
    impersonator: userData.impersonator ?? null,
  }
}

function readActiveRole(userId) {
  if (!userId || typeof window === 'undefined') return null
  try {
    return window.localStorage.getItem(`${ACTIVE_ROLE_STORAGE_KEY}.${userId}`)
  } catch {
    return null
  }
}

function writeActiveRole(userId, key) {
  if (!userId || typeof window === 'undefined') return
  try {
    if (key) window.localStorage.setItem(`${ACTIVE_ROLE_STORAGE_KEY}.${userId}`, key)
    else window.localStorage.removeItem(`${ACTIVE_ROLE_STORAGE_KEY}.${userId}`)
  } catch {
    // ignore storage errors
  }
}

export const useAuthStore = defineStore('auth', () => {
  const user = ref(normalizeUser(loadAuthSession().user))
  const activeRoleKey = ref(readActiveRole(user.value?.id))

  const isAuthenticated = computed(() => Boolean(user.value))

  /** Every role the account holds right now, the one it opens in first. */
  const roles = computed(() => user.value?.roles ?? [])

  /**
   * The role the interface is acting as. An account with several roles (an
   * instructor who also heads a department) sees one role's screens at a
   * time and switches between them; the server still accepts any of them.
   */
  const activeRole = computed(() => {
    const list = roles.value
    if (!list.length) return null
    return (
      list.find((r) => r.key === activeRoleKey.value) ?? list.find((r) => r.isPrimary) ?? list[0]
    )
  })

  const role = computed(() => {
    const active = activeRole.value
    if (!active) return user.value?.role ?? null
    return {
      key: active.key,
      name: active.nameEn || active.key,
      nameAr: active.nameAr,
      nameEn: active.nameEn,
      color: active.color,
    }
  })
  const roleKey = computed(() => role.value?.key ?? null)
  const roleColor = computed(() => role.value?.color ?? '#334155')

  /** What the interface offers: the active role's permissions. */
  const permissions = computed(() => {
    const active = activeRole.value
    if (active && roles.value.length > 1) return active.permissions
    return user.value?.permissions ?? []
  })
  /** Everything the account may do across all its roles. */
  const allPermissions = computed(() => user.value?.allPermissions ?? permissions.value)

  const security = computed(
    () =>
      user.value?.security ?? {
        mustChangePassword: false,
        twoFactorEnabled: false,
        twoFactorRequired: false,
        twoFactorSetupRequired: false,
      },
  )
  const mustChangePassword = computed(() => Boolean(security.value.mustChangePassword))
  const twoFactorSetupRequired = computed(() => Boolean(security.value.twoFactorSetupRequired))
  const impersonator = computed(() => user.value?.impersonator ?? null)
  const isImpersonating = computed(() => Boolean(impersonator.value))

  const passwordRecovery = ref({
    email: '',
    code: '',
    codeSentAt: 0,
  })

  function setUser(userData) {
    if (!userData) {
      user.value = null
      saveAuthSession(null, null)
      forgetAll()
      return
    }

    const normalizedUser = normalizeUser(userData)
    user.value = normalizedUser
    const { token } = loadAuthSession()
    saveAuthSession(token, normalizedUser)
  }

  /** Profile fields only: a profile answer never carries roles or permissions. */
  const PROFILE_FIELDS = ['name', 'name_en', 'email', 'phone', 'avatar_url', 'locale', 'theme']

  function patchCurrentUser(partial) {
    if (!user.value || !partial || typeof partial !== 'object') return
    const profile = {}
    for (const field of PROFILE_FIELDS) {
      if (field in partial) profile[field] = partial[field]
    }
    setUser({ ...user.value, ...profile })
  }

  function hasPermission(permission) {
    if (!permission) return true
    return permissions.value.includes(permission)
  }

  function hasAnyPermission(permissionList) {
    if (!Array.isArray(permissionList) || permissionList.length === 0) return true
    return permissionList.some((permission) => hasPermission(permission))
  }

  /**
   * Whether the role the interface is acting as holds a permission over the
   * whole institution, not over one faculty or department. A dean may look at
   * timetables, but only a global viewer is offered the coordinator's board.
   */
  function holdsEverywhere(permission) {
    const list = roles.value
    if (!list.length) return hasPermission(permission)
    const acting = list.length > 1 && activeRole.value ? [activeRole.value] : list
    return acting.some(
      (assignment) =>
        (assignment.scopeType ?? assignment.scope_type ?? 'global') === 'global' &&
        (assignment.permissions ?? []).includes(permission),
    )
  }

  /**
   * Whether the account may do something, optionally somewhere: `scope` is
   * `{ facultyId, departmentId }`. Reach follows the role assignments.
   */
  function can(permission, scope = null) {
    if (!allPermissions.value.includes(permission)) return false
    if (!scope) return true
    return roles.value.some((assignment) => {
      if (!assignment.permissions.includes(permission)) return false
      if (assignment.scopeType === 'global') return true
      if (assignment.scopeType === 'faculty') return assignment.scopeId === scope.facultyId
      if (assignment.scopeType === 'department') {
        return assignment.scopeId === scope.departmentId
      }
      return false
    })
  }

  function switchRole(key) {
    if (!roles.value.some((r) => r.key === key)) return false
    activeRoleKey.value = key
    writeActiveRole(user.value?.id, key)
    return true
  }

  function applyAuthenticatedUser(token, userData) {
    const normalizedUser = normalizeUser(userData)
    user.value = normalizedUser
    activeRoleKey.value = readActiveRole(normalizedUser?.id)
    saveAuthSession(token, normalizedUser)
    return normalizedUser
  }

  /**
   * First step of signing in. Resolves to `{ status: 'signed_in' }` or
   * `{ status: 'two_factor', challengeToken, expiresIn }`.
   */
  async function login(credentials) {
    forgetAll()
    const result = await authService.login(credentials)
    if (result.status === 'two_factor') return result
    applyAuthenticatedUser(result.token, result.user)
    return { status: 'signed_in' }
  }

  async function verifyTwoFactor(payload) {
    const { token, user: signedIn } = await authService.verifyTwoFactor(payload)
    applyAuthenticatedUser(token, signedIn)
    return { status: 'signed_in' }
  }

  /** Reloads who is signed in from `/auth/me` (after a reload, or a change). */
  async function restoreSession() {
    const { token, user: stored } = loadAuthSession()
    if (!token || !stored) return

    try {
      const fresh = await authService.fetchCurrentUser()
      if (fresh) {
        const normalizedUser = normalizeUser(fresh)
        user.value = normalizedUser
        saveAuthSession(token, normalizedUser)
      }
    } catch (error) {
      // A network failure keeps the stored session; a refusal ends it.
      if (error?.status) {
        user.value = null
        saveAuthSession(null, null)
      }
    }
  }

  /** Applies a fresh session answer (after a password change, 2FA, …). */
  function applySession(sessionUser) {
    if (!sessionUser) return
    setUser(sessionUser)
  }

  async function changePassword(payload) {
    const updated = await authService.changePassword(payload)
    applySession(updated)
    return updated
  }

  async function startImpersonation(userId) {
    const { token, user: target } = await authService.startImpersonation(userId)
    forgetAll()
    applyAuthenticatedUser(token, target)
    return target
  }

  async function stopImpersonation() {
    const restored = await authService.stopImpersonation()
    forgetAll()
    if (!restored) {
      user.value = null
      saveAuthSession(null, null)
      return null
    }
    applyAuthenticatedUser(restored.token, restored.user)
    return restored.user
  }

  function clearPasswordRecovery() {
    passwordRecovery.value = {
      email: '',
      code: '',
      codeSentAt: 0,
    }
  }

  async function requestPasswordReset(email) {
    const normalizedEmail = String(email ?? '')
      .trim()
      .toLowerCase()

    await authService.requestPasswordReset(normalizedEmail)
    passwordRecovery.value = {
      email: normalizedEmail,
      code: '',
      codeSentAt: Date.now(),
    }
    return true
  }

  async function resendPasswordResetCode() {
    const email = passwordRecovery.value.email
    if (!email) {
      throw { code: 'MISSING_EMAIL' }
    }
    await authService.requestPasswordReset(email)
    passwordRecovery.value = {
      ...passwordRecovery.value,
      code: '',
      codeSentAt: Date.now(),
    }
    return true
  }

  function savePasswordResetCode(code) {
    const email = passwordRecovery.value.email
    if (!email) {
      throw { code: 'MISSING_EMAIL' }
    }
    passwordRecovery.value = {
      ...passwordRecovery.value,
      code: String(code ?? '').trim(),
    }
    return true
  }

  async function resetPassword({ code, password }) {
    const email = passwordRecovery.value.email
    const normalizedCode = String(code ?? passwordRecovery.value.code ?? '').trim()
    if (!email || !normalizedCode) {
      throw { code: 'RESET_NOT_ALLOWED' }
    }

    passwordRecovery.value = {
      ...passwordRecovery.value,
      code: normalizedCode,
    }

    await authService.resetPassword({ email, otp: normalizedCode, password })
    clearPasswordRecovery()
    return true
  }

  /** Forgets the session locally without asking the server (it already ended). */
  function dropSession() {
    user.value = null
    saveAuthSession(null, null)
    forgetAll()
  }

  async function logout() {
    await authService.logout()
    dropSession()
  }

  return {
    user,
    isAuthenticated,
    roles,
    activeRole,
    role,
    roleKey,
    roleColor,
    permissions,
    allPermissions,
    security,
    mustChangePassword,
    twoFactorSetupRequired,
    impersonator,
    isImpersonating,
    setUser,
    patchCurrentUser,
    hasPermission,
    hasAnyPermission,
    holdsEverywhere,
    can,
    switchRole,
    login,
    verifyTwoFactor,
    restoreSession,
    applySession,
    changePassword,
    startImpersonation,
    stopImpersonation,
    passwordRecovery,
    clearPasswordRecovery,
    requestPasswordReset,
    resendPasswordResetCode,
    savePasswordResetCode,
    resetPassword,
    dropSession,
    logout,
  }
})
