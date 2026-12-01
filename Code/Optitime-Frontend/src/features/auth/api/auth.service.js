import { apiJson } from '@/api/client'
import { getStoredToken } from '@/lib/authSession'
import { sleep } from '@/utils/sleep'

export const DEMO_CREDENTIALS = Object.freeze({
  email: 'demo@optitime.com',
  password: 'password123',
})

const DEMO_USERS = Object.freeze({
  admin: {
    id: 'demo-admin',
    name: 'Demo Admin',
    email: DEMO_CREDENTIALS.email,
    role: {
      key: 'admin',
      name: 'System admin',
      color: '#e63946',
    },
    permissions: [
      'dashboard.view',
      'roles.create',
      'roles.update',
      'roles.delete',
      'roles.view',
      'faculties.create',
      'faculties.update',
      'faculties.delete',
      'faculties.view',
      'users.create',
      'users.update',
      'users.delete',
      'users.view',
      'specializations.create',
      'specializations.update',
      'specializations.delete',
      'specializations.view',
      'semesters.create',
      'semesters.update',
      'semesters.delete',
      'semesters.view',
      'schedule_settings.view',
      'audit_logs.view',
      'profile.view',
      'profile.update',
      'notifications.view',
      'notifications.update',
    ],
  },
  coordinator: {
    id: 'demo-coordinator',
    name: 'Demo Coordinator',
    email: DEMO_CREDENTIALS.email,
    role: {
      key: 'coordinator',
      name: 'Resource coordinator',
      color: '#4361ee',
    },
    permissions: [
      'dashboard.view',
      'notifications.view',
      'notifications.update',
      'profile.view',
      'profile.update',
      'schedules.view',
      'schedules.update',
      'schedules.create',
      'schedules.delete',
      'schedules.publish',
      'schedule.generate',
      'lecture_requests.view',
      'lecture_requests.update',
      'resources.view',
      'resources.create',
      'resources.update',
      'resources.delete',
      'coordinator_rooms.view',
      'coordinator_rooms.create',
      'coordinator_rooms.update',
      'coordinator_rooms.delete',
      'coordinator_courses.view',
      'coordinator_courses.create',
      'coordinator_courses.update',
      'coordinator_courses.delete',
      'courses.view',
      'courses.create',
      'courses.update',
      'courses.delete',
    ],
  },
  instructor: {
    id: 'demo-instructor',
    name: 'Demo Instructor',
    email: DEMO_CREDENTIALS.email,
    instructor: {
      id: 'demo-instructor-profile',
      user_id: 'demo-instructor',
      min_work_hours_per_week: 10,
      max_work_hours_per_week: 40,
    },
    role: {
      key: 'instructor',
      name: 'Instructor',
      color: '#2dc653',
    },
    permissions: [
      'dashboard.view',
      'notifications.view',
      'notifications.update',
      'profile.view',
      'profile.update',
      'instructor_availability.view',
      'instructor_availability.create',
      'instructor_availability.update',
      'instructor_availability.delete',
      'instructor.schedule.view',
      'instructor.schedule.export',
      'instructor.requests.view',
      'instructor.requests.create',
      'instructor.requests.update',
      'instructor.requests.delete',
    ],
  },
  student: {
    id: 'student-demo',
    name: 'Demo Student',
    email: DEMO_CREDENTIALS.email,
    role: {
      key: 'student',
      name: 'Student',
      color: '#f8961e',
    },
    permissions: [
      'dashboard.view',
      'notifications.view',
      'notifications.update',
      'profile.view',
      'profile.update',
      'student.schedule.view',
      'student.schedule.export',
      'student.grades.view',
      'student.grades.export',
    ],
  },
  executive: {
    id: 'demo-management',
    name: 'Demo Management',
    email: DEMO_CREDENTIALS.email,
    role: {
      key: 'executive',
      name: 'Management',
      color: '#0f766e',
    },
    permissions: [
      'dashboard.view',
      'courses.view',
      'semesters.view',
      'notifications.view',
      'notifications.update',
      'profile.view',
      'profile.update',
      'reports.classroom_occupancy',
      'reports.study_hours',
      'reports.lab_utilization',
      'reports.peak_periods',
      'reports.resource_utilization',
      'reports.compliance',
    ],
  },
  exam_officer: {
    id: 'demo-exams',
    name: 'Demo Exams',
    email: DEMO_CREDENTIALS.email,
    role: {
      key: 'exam_officer',
      name: 'Exams office',
      color: '#dc2626',
    },
    permissions: [
      'dashboard.view',
      'notifications.view',
      'notifications.update',
      'profile.view',
      'profile.update',
      'exam_sessions.view',
      'exam_sessions.update',
      'exam_grades.view',
      'exam_grades.update',
      'exam_grades.export',
    ],
  },
})

function isAuthDemoEnabled() {
  return import.meta.env.VITE_AUTH_DEMO === 'true'
}

function getDelay() {
  const envValue = Number(import.meta.env.VITE_AUTH_DELAY_MS)
  return Number.isFinite(envValue) && envValue >= 0 ? envValue : 1000
}

function createAuthError(code, message) {
  return { code, message }
}

const forgotPasswordOtpStore = new Map()

function normalizeEmail(email) {
  return String(email ?? '')
    .trim()
    .toLowerCase()
}

function getOrCreateForgotPasswordEntry(email) {
  const normalizedEmail = normalizeEmail(email)
  const existing = forgotPasswordOtpStore.get(normalizedEmail)
  if (existing) return existing

  const created = {
    code: '123456',
  }
  forgotPasswordOtpStore.set(normalizedEmail, created)
  return created
}

function mapApiInstructorToApp(apiInstructor) {
  if (!apiInstructor || typeof apiInstructor !== 'object') return null
  const id = apiInstructor.id
  const userId = apiInstructor.user_id
  if (!id || !userId) return null
  return {
    id: String(id),
    user_id: String(userId),
    min_work_hours_per_week: Number(apiInstructor.min_work_hours_per_week),
    max_work_hours_per_week: Number(apiInstructor.max_work_hours_per_week),
  }
}

function normalizeCodes(list) {
  if (!Array.isArray(list)) return []
  return [
    ...new Set(
      list
        .map((p) => (typeof p === 'string' ? p : p && typeof p === 'object' ? p.code : ''))
        .filter((code) => typeof code === 'string' && code)
        .map((code) => code.replace(/\s+/g, '')),
    ),
  ]
}

/**
 * Map a Laravel user row (`/user`, `/profile`) to the shape used by the auth store.
 * Session answers (`/auth/me`, sign-in) go through `mapSessionToAppUser`.
 */
export function mapApiUserToAppUser(apiUser) {
  if (!apiUser || typeof apiUser !== 'object') return null

  const rawRole = apiUser.role
  // A deactivated role grants nothing; the backend refuses its permissions too.
  const permissionCodes =
    rawRole?.is_active !== false ? normalizeCodes(rawRole?.permissions ?? []) : []

  const role =
    rawRole && typeof rawRole === 'object'
      ? {
          key: rawRole.code ?? rawRole.key ?? 'unknown',
          name: rawRole.name_en ?? rawRole.name ?? rawRole.code ?? 'Unknown',
          nameAr: rawRole.name_ar ?? '',
          nameEn: rawRole.name_en ?? '',
          color: rawRole.sidebar_color ?? rawRole.color ?? '#334155',
        }
      : {
          key: 'unknown',
          name: 'Unknown',
          color: '#334155',
        }

  const instructor = mapApiInstructorToApp(apiUser.instructor)

  return {
    id: apiUser.id,
    name: apiUser.full_name ?? apiUser.name ?? '',
    name_en: apiUser.name_en ?? '',
    email: apiUser.email,
    phone: apiUser.phone ?? '',
    username: apiUser.username ?? '',
    avatar_url: apiUser.avatar_url ?? '',
    created_at: apiUser.created_at ?? null,
    role,
    permissions: permissionCodes,
    ...(instructor ? { instructor } : {}),
  }
}

function mapRoleAssignment(raw) {
  return {
    assignmentId: raw.assignment_id ?? null,
    roleId: raw.role_id ?? null,
    key: raw.key ?? 'unknown',
    nameAr: raw.name_ar ?? '',
    nameEn: raw.name_en ?? '',
    color: raw.color ?? '#334155',
    scopeLevel: raw.scope_level ?? 'global',
    scopeType: raw.scope_type ?? 'global',
    scopeId: raw.scope_id ?? null,
    scopeCode: raw.scope_code ?? '',
    scopeNameAr: raw.scope_name_ar ?? '',
    scopeNameEn: raw.scope_name_en ?? '',
    startsAt: raw.starts_at ?? null,
    endsAt: raw.ends_at ?? null,
    isPrimary: Boolean(raw.is_primary),
    permissions: normalizeCodes(raw.permissions),
  }
}

/**
 * Map a session answer (`/auth/me`, sign-in, impersonation) to the app user:
 * the account, every role it holds with its reach and permissions, the union
 * of permissions, the security state the router reacts to, and who is really
 * at the keys when an administrator is signed in as somebody else.
 */
export function mapSessionToAppUser(payload) {
  if (!payload?.user || typeof payload.user !== 'object') return null

  const base = mapApiUserToAppUser(payload.user)
  const roles = Array.isArray(payload.roles) ? payload.roles.map(mapRoleAssignment) : []
  const allPermissions = normalizeCodes(payload.permissions ?? base.permissions)
  const security = payload.security ?? {}
  const api = payload.user

  return {
    ...base,
    user_type: api.user_type ?? 'staff',
    status: api.status ?? 'active',
    locale: api.locale ?? null,
    theme: api.theme ?? 'system',
    department_id: api.department_id ?? null,
    is_protected: Boolean(api.is_protected),
    last_login_at: api.last_login_at ?? null,
    password_updated_at: api.password_updated_at ?? null,
    student: api.student ?? null,
    roles,
    permissions: allPermissions,
    allPermissions,
    security: {
      mustChangePassword: Boolean(security.must_change_password),
      twoFactorEnabled: Boolean(security.two_factor_enabled),
      twoFactorRequired: Boolean(security.two_factor_required),
      twoFactorSetupRequired: Boolean(security.two_factor_setup_required),
    },
    impersonator: payload.impersonator
      ? {
          id: payload.impersonator.id,
          name: payload.impersonator.full_name ?? '',
          name_en: payload.impersonator.name_en ?? '',
          email: payload.impersonator.email ?? '',
        }
      : null,
  }
}

function mapAuthPayload(data) {
  const token = data?.token
  const user = mapSessionToAppUser(data)
  if (!token || !user) {
    throw createAuthError('INVALID_CREDENTIALS', 'Invalid response')
  }
  return { token, user }
}

export const authService = {
  isDemoMode: () => isAuthDemoEnabled(),

  /**
   * Signs in with an e-mail, a university number or an employee number.
   * Resolves to `{ status: 'signed_in', token, user }` or, when the account
   * uses two-factor sign-in, `{ status: 'two_factor', challengeToken, expiresIn }`.
   */
  async login(credentials) {
    const identifier = String(credentials.identifier ?? credentials.email ?? '').trim()

    if (isAuthDemoEnabled()) {
      await sleep(getDelay())
      const email = normalizeEmail(identifier)
      const password = credentials.password
      if (email === DEMO_CREDENTIALS.email && password === DEMO_CREDENTIALS.password) {
        return {
          status: 'signed_in',
          token: 'demo-token',
          user: { ...DEMO_USERS.admin, name: 'Demo User' },
        }
      }
      throw createAuthError('INVALID_CREDENTIALS', 'Invalid credentials')
    }

    const { data } = await apiJson('/auth/login', {
      method: 'POST',
      skipAuthRedirect: true,
      json: { identifier, password: credentials.password },
    })

    if (data?.requires_2fa) {
      return {
        status: 'two_factor',
        challengeToken: data.challenge_token,
        expiresIn: Number(data.expires_in) || 300,
      }
    }
    return { status: 'signed_in', ...mapAuthPayload(data) }
  },

  /** The second step of a two-factor sign-in. */
  async verifyTwoFactor({ challengeToken, code, recoveryCode }) {
    const { data } = await apiJson('/auth/2fa/challenge', {
      method: 'POST',
      skipAuthRedirect: true,
      json: {
        challenge_token: challengeToken,
        ...(recoveryCode ? { recovery_code: recoveryCode } : { code }),
      },
    })
    return mapAuthPayload(data)
  },

  async loginAsDemoRole(role) {
    if (!isAuthDemoEnabled()) {
      throw createAuthError('DEMO_DISABLED', 'Demo login is disabled')
    }

    await sleep(450)
    const user = DEMO_USERS[role]
    if (!user) {
      throw createAuthError('INVALID_ROLE', 'Invalid credentials')
    }
    return { status: 'signed_in', token: `demo-token-${role}`, user: { ...user } }
  },

  async logout() {
    if (isAuthDemoEnabled()) {
      return
    }

    const token = getStoredToken()
    if (!token || token.startsWith('demo-token')) {
      return
    }

    try {
      await apiJson('/auth/logout', { method: 'POST', skipAuthRedirect: true })
    } catch {
      // still clear session locally
    }
  },

  /** Ends every session of this account, or every other one. */
  async logoutAll({ keepCurrent = false } = {}) {
    const { data } = await apiJson('/auth/logout-all', {
      method: 'POST',
      json: { keep_current: Boolean(keepCurrent) },
    })
    return Number(data?.ended) || 0
  },

  async fetchCurrentUser() {
    if (isAuthDemoEnabled()) {
      const token = getStoredToken()
      if (!token?.startsWith('demo-token')) return null
      const role = token === 'demo-token' ? 'admin' : token.replace('demo-token-', '')
      const user = DEMO_USERS[role] ?? DEMO_USERS.admin
      return { ...user }
    }

    const { data } = await apiJson('/auth/me', { skipAuthRedirect: true })
    return mapSessionToAppUser(data)
  },

  /** Changes the password; also the way out of a forced change. */
  async changePassword({ currentPassword, password }) {
    const { data } = await apiJson('/auth/change-password', {
      method: 'POST',
      json: {
        current_password: currentPassword,
        password,
        password_confirmation: password,
      },
    })
    return mapSessionToAppUser(data)
  },

  async listSessions() {
    const { data } = await apiJson('/auth/sessions', { skipLoading: true })
    return Array.isArray(data) ? data : []
  },

  async endSession(id) {
    await apiJson(`/auth/sessions/${encodeURIComponent(id)}`, { method: 'DELETE' })
  },

  async twoFactorStatus() {
    const { data } = await apiJson('/auth/2fa', { skipLoading: true })
    return {
      enabled: Boolean(data?.enabled),
      required: Boolean(data?.required),
      confirmedAt: data?.confirmed_at ?? null,
      recoveryCodesLeft: Number(data?.recovery_codes_left) || 0,
    }
  },

  async startTwoFactorSetup() {
    const { data } = await apiJson('/auth/2fa/setup', { method: 'POST' })
    return {
      secret: data?.secret ?? '',
      otpauthUri: data?.otpauth_uri ?? '',
      expiresIn: Number(data?.expires_in) || 900,
    }
  },

  async confirmTwoFactor(code) {
    const { data } = await apiJson('/auth/2fa/confirm', {
      method: 'POST',
      json: { code: String(code ?? '').trim() },
    })
    return {
      recoveryCodes: Array.isArray(data?.recovery_codes) ? data.recovery_codes : [],
      user: mapSessionToAppUser(data?.session),
    }
  },

  async disableTwoFactor() {
    const { data } = await apiJson('/auth/2fa', { method: 'DELETE' })
    return mapSessionToAppUser(data)
  },

  async regenerateRecoveryCodes() {
    const { data } = await apiJson('/auth/2fa/recovery-codes', { method: 'POST' })
    return Array.isArray(data?.recovery_codes) ? data.recovery_codes : []
  },

  /** Confirms who you are for a few minutes before a sensitive action. */
  async stepUp({ code, recoveryCode, password }) {
    const { data } = await apiJson('/auth/step-up', {
      method: 'POST',
      skipStepUp: true,
      json: {
        ...(code ? { code: String(code).trim() } : {}),
        ...(recoveryCode ? { recovery_code: String(recoveryCode).trim() } : {}),
        ...(password ? { password } : {}),
      },
    })
    return Boolean(data?.stepped_up)
  },

  async startImpersonation(userId) {
    const { data } = await apiJson(`/auth/impersonate/${encodeURIComponent(userId)}`, {
      method: 'POST',
    })
    return mapAuthPayload(data)
  },

  /** Resolves to the administrator's own session, or null when it could not be restored. */
  async stopImpersonation() {
    const { data } = await apiJson('/auth/impersonate/stop', { method: 'POST' })
    return data?.token ? mapAuthPayload(data) : null
  },

  async savePreferences(preferences) {
    const { data } = await apiJson('/me/preferences', {
      method: 'PUT',
      skipLoading: true,
      json: preferences,
    })
    return data
  },

  async requestPasswordReset(email) {
    if (isAuthDemoEnabled()) {
      await sleep(getDelay())
      getOrCreateForgotPasswordEntry(email)
      return { delivered: true }
    }

    const { data } = await apiJson('/auth/forgot-password/request-otp', {
      method: 'POST',
      skipAuthRedirect: true,
      json: {
        email: String(email ?? '').trim(),
      },
    })

    return { delivered: true, data }
  },

  async resetPassword({ email, otp, password }) {
    if (isAuthDemoEnabled()) {
      await sleep(getDelay())

      const normalizedEmail = normalizeEmail(email)
      const entry = forgotPasswordOtpStore.get(normalizedEmail)
      const normalizedCode = String(otp ?? '').trim()

      if (!entry || normalizedCode !== entry.code) {
        throw createAuthError('RESET_NOT_ALLOWED', 'Reset password request is invalid')
      }

      if (typeof password !== 'string' || password.length < 8) {
        throw createAuthError('WEAK_PASSWORD', 'Password is too weak')
      }

      forgotPasswordOtpStore.delete(normalizedEmail)
      return { success: true }
    }

    const { data } = await apiJson('/auth/forgot-password/reset', {
      method: 'POST',
      skipAuthRedirect: true,
      json: {
        email: String(email ?? '').trim(),
        otp: String(otp ?? '').trim(),
        password,
        password_confirmation: password,
      },
    })

    return { success: true, data }
  },
}
