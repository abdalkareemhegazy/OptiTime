<template>
  <dl class="ot-facts">
    <div
      v-for="(fact, index) in facts"
      :key="fact.key"
      class="ot-facts__item"
      :style="{ '--i': index }"
    >
      <dt>{{ fact.label }}</dt>
      <dd :class="{ 'is-quiet': fact.quiet, 'is-text': fact.text }">{{ fact.value }}</dd>
    </div>
  </dl>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRegisterWords } from '@/features/courses/model/composables/useRegisterWords'
import { countKey } from '@/lib/countKey'

/**
 * What the course is, a line each: its kind, hours and week, its year and who
 * may take it, how it is graded, its syllabus and grade components, and what
 * it is about.
 */
const KEY = 'pages.coursesManagement.register.details'
const CARD = 'pages.coursesManagement.register.card'
const PAGE = 'pages.coursesManagement'

const props = defineProps({ view: { type: Object, required: true } })

const { t } = useI18n()
const { week, credits, year } = useRegisterWords()

const facts = computed(() => {
  const { view } = props
  return [
    { key: 'kind', label: t(`${KEY}.kind`), value: t(`${PAGE}.categories.${view.category}`) },
    { key: 'credits', label: t(`${KEY}.credits`), value: credits(view) },
    { key: 'week', label: t(`${KEY}.week`), value: week(view) },
    { key: 'year', label: t(`${PAGE}.register.table.year`), value: year(view) },
    { key: 'openTo', label: t(`${CARD}.openTo`), value: yearsSaid.value },
    {
      key: 'grading',
      label: t(`${CARD}.grading`),
      value: [t(`${PAGE}.grading.${view.gradingMode}`), view.repeatable && t(`${CARD}.repeatable`)]
        .filter(Boolean)
        .join(' · '),
    },
    {
      key: 'syllabus',
      label: t(`${CARD}.syllabus`),
      quiet: !view.topicsCount,
      value: view.topicsCount
        ? t(countKey(`${CARD}.topics`, view.topicsCount, { hundred: true }), {
            count: view.topicsCount,
            week: view.topicsLastWeek,
          })
        : t(`${CARD}.noTopics`),
    },
    {
      key: 'components',
      label: t(`${CARD}.components`),
      value: view.templateCount
        ? t(countKey(`${CARD}.ownComponents`, view.templateCount, { hundred: true }), {
            count: view.templateCount,
          })
        : t(`${CARD}.usualComponents`),
    },
    {
      key: 'description',
      label: t(`${CARD}.description`),
      quiet: !view.description,
      text: Boolean(view.description),
      value: view.description || t(`${CARD}.noDescription`),
    },
  ]
})

const yearsSaid = computed(() => {
  const { minYear: min, maxYear: max } = props.view
  if (min && max) {
    return min === max
      ? t(`${PAGE}.card.yearOnly`, { count: min })
      : t(`${PAGE}.card.years`, { min, max })
  }
  if (min) return t(`${PAGE}.card.yearsFrom`, { count: min })
  if (max) return t(`${PAGE}.card.yearsTo`, { count: max })
  return t(`${PAGE}.card.anyYear`)
})
</script>

<style scoped>
.is-quiet {
  font-weight: 400;
  color: var(--ot-text-faint);
}

.is-text {
  font-weight: 400;
  line-height: var(--ot-lh-base);
  color: var(--ot-text-muted);
}
</style>
