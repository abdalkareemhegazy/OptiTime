import i18n from '@/i18n'

/**
 * How a role, and the reach of one assignment of it, read on screen.
 *
 * System roles have translations under `roles.<key>`; a role an administrator
 * created has only the two names it was given, so the one for the interface
 * language is used.
 */
function locale() {
  const value = i18n.global.locale
  return (typeof value === 'string' ? value : value?.value) === 'en' ? 'en' : 'ar'
}

export function roleName(role) {
  if (!role) return ''
  const { t, te } = i18n.global
  const key = role.key ?? role.code
  if (key && te(`roles.${key}`)) return t(`roles.${key}`)
  const ar = role.nameAr ?? role.name_ar
  const en = role.nameEn ?? role.name_en
  return (locale() === 'ar' ? ar || en : en || ar) || key || ''
}

/**
 * @param {{ scopeType?: string, scope_type?: string, scopeNameAr?: string, scopeNameEn?: string, scope?: object, scopeLevel?: string }} assignment
 */
export function scopeLabel(assignment) {
  if (!assignment) return ''
  const { t } = i18n.global
  const type = assignment.scopeType ?? assignment.scope_type ?? 'global'
  const level = assignment.scopeLevel ?? assignment.role?.scope_level

  if (type === 'global') {
    return level === 'self'
      ? t('account.roleSwitcher.scope.self')
      : t('account.roleSwitcher.scope.global')
  }

  const ar = assignment.scopeNameAr ?? assignment.scope?.name_ar ?? ''
  const en = assignment.scopeNameEn ?? assignment.scope?.name_en ?? ''
  const name =
    (locale() === 'ar' ? ar || en : en || ar) ||
    assignment.scopeCode ||
    assignment.scope?.code ||
    ''
  return t(`account.roleSwitcher.scope.${type === 'department' ? 'department' : 'faculty'}`, {
    name,
  })
}

export function formatDay(value) {
  if (!value) return ''
  const date = new Date(value)
  if (Number.isNaN(date.getTime())) return ''
  return new Intl.DateTimeFormat(locale() === 'ar' ? 'ar-EG-u-nu-latn' : 'en-GB', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
  }).format(date)
}
