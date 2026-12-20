import { useSystemStatusStore } from '@/features/system/model/stores/systemStatus.store'
import { countKey } from '@/lib/countKey'

/**
 * The password rules the server enforces (`PasswordPolicy`), checked as the
 * person types so the list turns green before they submit. The history rule
 * (not one of the last five) can only be checked by the server.
 */
const SHORTEST = 8

/**
 * The shortest password the server accepts now: the administrator may raise
 * it on the settings screen (never below eight), and the public status says so.
 */
function passwordMinLength() {
  try {
    return Math.max(SHORTEST, useSystemStatusStore().passwordMinLength)
  } catch {
    return SHORTEST
  }
}

/** That length in words: «8 أحرف», «12 حرفاً». */
export function passwordLengthWords(t) {
  const count = passwordMinLength()
  return t(countKey('account.password.characters', count), { count })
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

/** What keeps a new password from being accepted, in words, or '' when it is fine. */
export function passwordProblem(t, value, current = '') {
  const checks = passwordChecks(value)
  if (!checks.length) {
    return t('account.password.errors.tooShort', { length: passwordLengthWords(t) })
  }
  if (!checks.letters) return t('account.password.errors.needsLetter')
  if (!checks.numbers) return t('account.password.errors.needsNumber')
  if (current && value === current) return t('account.password.errors.sameAsCurrent')
  return ''
}

/**
 * How hard it is to guess: 0 before anything is written, 1 while a rule is
 * still broken, then one more for length and one for a mix of signs, up to 4.
 */
export function passwordStrength(value) {
  const text = String(value ?? '')
  if (!text) return 0
  if (!passwordMeetsRules(text)) return 1
  const long = text.length >= passwordMinLength() + 4
  const mixed = /[^\p{L}\p{N}]/u.test(text) || (/\p{Ll}/u.test(text) && /\p{Lu}/u.test(text))
  return 2 + Number(long) + Number(mixed)
}
