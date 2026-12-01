import { z } from 'zod'

/** An e-mail, or a university / employee number (letters, digits, - _ .). */
const NUMBER_PATTERN = /^[A-Za-z0-9._-]{3,50}$/

export function createLoginSchema(t) {
  return z.object({
    identifier: z
      .string()
      .trim()
      .min(1, t('pages.login.errors.identifierRequired'))
      .refine(
        (value) =>
          value.includes('@')
            ? z.string().email().safeParse(value).success
            : NUMBER_PATTERN.test(value),
        t('pages.login.errors.identifierInvalid'),
      ),
    password: z.string().min(1, t('pages.login.errors.passwordRequired')),
  })
}

export function createTwoFactorSchema(t) {
  return z.object({
    code: z
      .string()
      .trim()
      .regex(/^\d{6}$/, t('pages.login.twoFactor.errors.codeFormat')),
  })
}

export function createRecoveryCodeSchema(t) {
  return z.object({
    code: z
      .string()
      .trim()
      .regex(/^[A-Za-z0-9]{5}-?[A-Za-z0-9]{5}$/, t('pages.login.twoFactor.errors.recoveryFormat')),
  })
}
