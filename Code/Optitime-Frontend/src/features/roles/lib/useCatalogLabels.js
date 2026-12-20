import { useI18n } from 'vue-i18n'
import { i18nKey } from '@/features/roles/lib/permissionCatalog'

const KEY = 'pages.rolesManagement'

/** "exam_sessions" → "Exam sessions", for codes that have no translation yet. */
function humanize(value) {
  const words = String(value).replace(/[._]+/g, ' ').trim()
  return words ? words[0].toUpperCase() + words.slice(1) : ''
}

/** Localized names for the permission catalog, never showing a raw i18n path. */
export function useCatalogLabels() {
  const { t, te } = useI18n()

  const lookup = (key, fallback) => (te(key) ? t(key) : fallback)

  return {
    domainName: (key) => lookup(`${KEY}.domains.${key}.name`, humanize(key)),
    domainHint: (key) => lookup(`${KEY}.domains.${key}.hint`, ''),
    resourceName: (resource) =>
      lookup(`${KEY}.resources.${resource.i18n}.name`, humanize(resource.key)),
    resourceHint: (resource) => lookup(`${KEY}.resources.${resource.i18n}.hint`, ''),
    /** A thing's own word for the verb where it has one (a teacher's «manage» is their teaching profile), else the common one. */
    actionName: (action, resource) =>
      lookup(
        `${KEY}.resources.${resource?.i18n}.verbs.${i18nKey(action)}`,
        lookup(`${KEY}.verbs.${i18nKey(action)}`, humanize(action)),
      ),
  }
}
