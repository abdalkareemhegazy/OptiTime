import { useSystemStatusStore } from '@/features/system/model/stores/systemStatus.store'

/**
 * The password rules the server enforces (`PasswordPolicy`), checked as the
 * person types so the list turns green before they submit. The history rule
 * (not one of the last five) can only be checked by the server.
 */
export const PASSWORD_MIN_LENGTH = 8

/**
 * The shortest password the server accepts now: the administrator may raise
 * it on the settings screen (never below eight), and the public status says so.
 */
export function passwordMinLength() {
  try {
    return Math.max(PASSWORD_MIN_LENGTH, useSystemStatusStore().passwordMinLength)
  } catch {
    return PASSWORD_MIN_LENGTH
  }
}

export function passwordChecks(value) {
  const text = String(value ?? '')
  return {
    length: text.length >= passwordMinLength(),
    letters: /\p{L}/u.test(text),
    numbers: /\p{N}/u.test(text),
  }
}

export function passwordMeetsRules(value) {
  return Object.values(passwordChecks(value)).every(Boolean)
}

/**
 * The first rule a password breaks, as an i18n key, or '' when it is fine.
 *
 * @param {string} value
 * @param {{ current?: string, confirmation?: string }} context
 */
export function passwordProblem(value, { current, confirmation } = {}) {
  const checks = passwordChecks(value)
  if (!checks.length) return 'account.password.errors.tooShort'
  if (!checks.letters) return 'account.password.errors.needsLetter'
  if (!checks.numbers) return 'account.password.errors.needsNumber'
  if (current && value === current) return 'account.password.errors.sameAsCurrent'
  if (confirmation !== undefined && confirmation !== value)
    return 'account.password.errors.mismatch'
  return ''
}
