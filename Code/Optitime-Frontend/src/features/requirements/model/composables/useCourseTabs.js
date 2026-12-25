import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRequirementWords } from '@/features/requirements/model/composables/useRequirementWords'

const KEY = 'pages.requirements.course'
const COURSES = 'pages.coursesManagement'

/**
 * A course beside the map or over the list: what is said of it at once, and
 * its tabs. It opens on the side that has something; another course opened
 * from there keeps the tab that was open, unless it has nothing under it.
 *
 * @param {() => any} course
 * @param {{ path?: boolean }} [options] whether its path is a tab, where there is no map
 */
export function useCourseTabs(course, { path = false } = {}) {
  const { t } = useI18n()
  const { counted, kind, stageOf } = useRequirementWords()

  const tabs = computed(() => {
    const one = course()
    if (!one) return []
    return [
      { key: 'path', count: path ? one.before.size + one.after.size + 1 : 0 },
      { key: 'before', count: [...one.needs, ...one.withs].flat().length },
      { key: 'after', count: one.opens.length },
      { key: 'equals', count: one.equals.length },
    ]
      .filter(({ key, count }) => ['before', 'after'].includes(key) || count)
      .map((tab) => ({ ...tab, label: t(`${KEY}.tabs.${tab.key}`) }))
  })

  const tab = ref('')
  watch(
    tabs,
    (now) => {
      const has = now.filter(({ count }) => count).map(({ key }) => key)
      if (!has.includes(tab.value)) tab.value = has[0] ?? now[0]?.key ?? ''
    },
    { immediate: true },
  )

  const chips = computed(() => {
    const one = course()
    if (!one) return []
    return [
      stageOf(one.stage),
      kind === 'year' && one.semester && t(`${KEY}.semester`, { n: one.semester }),
      one.group?.name,
      one.hours !== null && counted(`${COURSES}.card.credits`, one.hours, { zero: true }),
      t(`${COURSES}.categories.${one.category}`),
      one.other && one.department,
      one.archived && t(`${KEY}.archived`),
    ].filter(Boolean)
  })

  return { tab, tabs, chips }
}
