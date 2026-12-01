/**
 * Maps role API failures to i18n keys. The backend answers in English only,
 * so its text is never shown as-is; the refusal codes it sends for the rules
 * of this screen are matched instead.
 */

const BASE = 'pages.rolesManagement.errors'

const REFUSALS = {
  ROL_IN_USE: 'inUse',
  ROL_SYSTEM: 'system',
  ROL_CODE_LOCKED: 'codeLocked',
  ROL_SCOPE_LOCKED: 'scopeLocked',
  ROL_LOCKOUT: 'lockout',
  role_in_use: 'inUse',
  role_system: 'system',
  role_code_locked: 'codeLocked',
  role_lockout: 'lockout',
}

export function roleErrorKey(error, fallback = 'save') {
  // A fetch that never reached the server has no status.
  if (!error?.status) return `${BASE}.network`
  const refusal = REFUSALS[error.data?.code]
  if (refusal) return `${BASE}.${refusal}`
  if (error.status === 403) return `${BASE}.forbidden`
  const codeErrors = error.data?.errors?.code
  if (error.status === 422 && Array.isArray(codeErrors)) {
    return /taken/i.test(String(codeErrors[0])) ? `${BASE}.codeTaken` : `${BASE}.codeFormat`
  }
  return `${BASE}.${fallback}`
}
