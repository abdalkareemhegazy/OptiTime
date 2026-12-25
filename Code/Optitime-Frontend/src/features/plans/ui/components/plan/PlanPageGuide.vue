<template>
  <RegisterGuide :base="`${KEY}.guide`" :eyebrow="t('pages.plans.title')" :steps="STEPS" />
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import RegisterGuide from '@/components/register/RegisterGuide.vue'

/**
 * How a plan's page works: reading the plan, what its report found, drawing
 * it, approving it and its new versions, and its details. The states are the
 * list's guide's to say.
 */
const KEY = 'pages.plans.page'
const STEPS = ['read', 'report', 'draw', 'approve', 'more']

const { t } = useI18n()
</script>
