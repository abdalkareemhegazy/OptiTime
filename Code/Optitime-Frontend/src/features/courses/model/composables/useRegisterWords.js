import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { SORTS } from '@/features/courses/lib/courseRegister'
import { useRegister } from '@/features/courses/model/composables/useCourseRegister'
import { useCounted } from '@/lib/useCounted'

const PAGE = 'pages.coursesManagement'
const REGISTER = `${PAGE}.register`

/** What each order is called in the bar. */
const ORDERS = {
  code: 'sortCode',
  name: 'sortName',
  credits: 'sortCredits',
  sections: 'sortSections',
}

/**
 * What the register says of a course and of what it is asked, in words: the
 * week it is taught, its year, its credit hours; the orders, the filters and
 * the narrowings as its bar shows them.
 *
 * @param {ReturnType<typeof useRegister>} [register] for the page that made it
 */
export function useRegisterWords(register = useRegister()) {
  const { t } = useI18n()
  const counted = useCounted()
  const { shown, asking, facets, colleges, departmentIndex } = register

  const sorts = computed(() =>
    SORTS.map((value) => ({ value, label: t(`${REGISTER}.bar.${ORDERS[value]}`) })),
  )

  /** The hours a section is taught a week: "3 نظري + 2 عملي". */
  const week = (view) =>
    view.teaching
      .map((part) => t(`${REGISTER}.week.${part.type}`, { count: part.hours }))
      .join(t(`${REGISTER}.week.join`))

  const year = (view) =>
    view.level === null
      ? t(`${REGISTER}.facets.noYear`)
      : t(`${REGISTER}.facets.year`, { year: view.level })

  const credits = (view) => counted(`${PAGE}.card.credits`, view.creditHours, { zero: true })

  /** A choice under the filter button. */
  function choice(facet, value) {
    if (facet === 'level') {
      return value === 'none'
        ? t(`${REGISTER}.facets.noYear`)
        : t(`${REGISTER}.facets.year`, { year: value })
    }
    if (facet === 'category') return t(`${PAGE}.categories.${value}`)
    if (facet === 'credits') return t(`${REGISTER}.facets.creditsValue`, { count: value })
    if (facet === 'grading') return t(`${PAGE}.grading.${value}`)
    return t(`${REGISTER}.facets.${value}`)
  }

  const filters = computed(() =>
    facets.value.map(({ key, choices }) => ({
      key,
      label: t(`${REGISTER}.facets.${key}`),
      chosen: shown[key],
      choices: choices.map((one) => ({ ...one, label: choice(key, one.value) })),
    })),
  )

  /** A narrowing as it stands, for the chip that takes it away. */
  function narrowing(key, value) {
    if (key === 'q') return value
    if (key === 'college') return colleges.value.list.find((item) => item.id === value)?.name
    if (key === 'department') return departmentIndex.value.get(value)?.departmentName
    if (key === 'state') return t(`${REGISTER}.states.${value}`)
    if (key === 'reason') return t(`${REGISTER}.reasons.${value}`)
    return choice(key, value)
  }

  const chips = computed(() =>
    asking
      .filter((key) => shown[key])
      .map((key) => ({ key, text: narrowing(key, shown[key]) }))
      .filter((chip) => chip.text),
  )

  return { counted, sorts, filters, chips, week, year, credits }
}
