<template>
  <RegisterGuide
    :base="`${KEY}.guide`"
    :eyebrow="t(`${KEY}.title`)"
    :steps="STEPS"
    :terms="terms"
  />
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import RegisterGuide from '@/components/register/RegisterGuide.vue'
import { TERM_LOOKS } from '@/features/semesters/lib/termView'

/**
 * How years and terms work: the year and then its terms, the current term,
 * a term's phases, its days and windows, and a year's holidays; then each
 * mark a term carries.
 */
const KEY = 'pages.semestersManagement'
const STEPS = ['add', 'current', 'phases', 'days', 'year']

const { t } = useI18n()

const terms = computed(() =>
  Object.entries(TERM_LOOKS).map(([key, look]) => ({
    label: t(`${KEY}.state.${key}`),
    look,
    text: t(`${KEY}.guide.terms.${key}`),
  })),
)
</script>
