import i18n from '@/i18n'

/**
 * Maps account API failures to i18n keys. The refusal codes the server sends
 * (`USR_LAST_ADMIN`, …) are matched to this screen's own wording first; any
 * other code falls back to the shared `apiErrors` catalogue, and validation
 * fields to their own messages.
 */

const BASE = 'pages.usersManagement.errors'

const REFUSALS = {
  USR_PROTECTED_ACCOUNT: 'protectedAccount',
  USR_SELF_TARGET: 'selfTarget',
  USR_LAST_ADMIN: 'lastAdmin',
  USR_HAS_DEPENDENTS: 'stillTeaching',
  // Older answers, from screens that still send the lower-case codes.
  protected_account: 'protectedAccount',
  self_target: 'selfTarget',
  last_admin: 'lastAdmin',
  has_dependents: 'stillTeaching',
}

const FIELD_KEYS = {
  email: 'emailTaken',
  password: 'passwordWeak',
  role_id: 'roleInvalid',
  department_id: 'departmentInvalid',
  full_name: 'nameInvalid',
  username: 'usernameTaken',
  // Its shape is checked before sending, so a refusal means somebody signs in with it.
  employee_number: 'employeeNumberTaken',
  phone: 'phoneInvalid',
}

export function userErrorKey(error, fallback = 'save') {
  // A fetch that never reached the server has no status.
  if (!error?.status) return `${BASE}.network`
  const code = error.data?.code ?? ''
  const refusal = REFUSALS[code]
  if (refusal) return `${BASE}.${refusal}`

  const fields = error.status === 422 ? error.data?.errors || {} : {}
  for (const [field, key] of Object.entries(FIELD_KEYS)) {
    if (Array.isArray(fields[field])) {
      if (field === 'email' && !/taken|مستخدمة/i.test(String(fields.email[0])))
        return `${BASE}.emailInvalid`
      if (field === 'username' && !/taken|مستخدمة/i.test(String(fields.username[0])))
        return `${BASE}.usernameInvalid`
      return `${BASE}.${key}`
    }
  }
  if (Object.keys(fields).some((field) => field.startsWith('assignments'))) {
    return `${BASE}.assignmentsInvalid`
  }

  if (code && code !== 'GEN_VALIDATION_FAILED' && i18n.global.te(`apiErrors.${code}`)) {
    return `apiErrors.${code}`
  }
  if (error.status === 403) return `${BASE}.forbidden`
  if (error.status === 404) return `${BASE}.missing`

  return `${BASE}.${fallback}`
}

/** What a refused delete says the account still carries. */
export function teachingLoadFrom(error) {
  const code = error?.data?.code
  if (code !== 'USR_HAS_DEPENDENTS' && code !== 'has_dependents') return null
  const counts = error.data.details ?? error.data
  return {
    sections: Number(counts.sections_count) || 0,
    sessions: Number(counts.sessions_count) || 0,
  }
}
