<template>
  <RegisterGuide :base="`${KEY}.guide`" :eyebrow="t(`${KEY}.title`)" :steps="STEPS" />
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import RegisterGuide from '@/components/register/RegisterGuide.vue'

/**
 * How grading schemes work: choosing a scheme, trying a mark on it, the
 * special codes, changing or adding to it, and the default the programmes
 * follow.
 */
const KEY = 'pages.gradingSchemes'
const STEPS = ['choose', 'try', 'codes', 'edit', 'programs']

const { t } = useI18n()
</script>
