import { z } from 'zod'
import { passwordProblem } from '@/features/account/lib/passwordRules'

const KEY = 'pages.forgotPassword.errors'

export function createForgotPasswordEmailSchema(t) {
  return z.object({
    email: z
      .string()
      .trim()
      .min(1, t(`${KEY}.emailRequired`))
      .email(t(`${KEY}.emailInvalid`)),
  })
}

export function createForgotPasswordCodeSchema(t) {
  return z.object({
    code: z
      .string()
      .min(1, t(`${KEY}.codeRequired`))
      .length(6, t(`${KEY}.codeInvalid`)),
  })
}

export function createForgotPasswordResetSchema(t) {
  return z
    .object({ password: z.string(), confirmPassword: z.string() })
    .superRefine(({ password, confirmPassword }, context) => {
      const say = (path, message) =>
        message && context.addIssue({ code: 'custom', path: [path], message })

      say('password', password ? passwordProblem(t, password) : t(`${KEY}.passwordRequired`))
      if (!confirmPassword) say('confirmPassword', t(`${KEY}.confirmPasswordRequired`))
      else if (confirmPassword !== password) {
        say('confirmPassword', t('account.password.errors.mismatch'))
      }
    })
}
