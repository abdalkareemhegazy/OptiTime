<template>
  <RegisterGuide :base="`${KEY}.guide`" :eyebrow="t(`${KEY}.title`)" :steps="STEPS" />
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import RegisterGuide from '@/components/register/RegisterGuide.vue'

/**
 * How to read the requirements map: choosing the department or a plan,
 * following a course's path, what needs correcting, a course opened, and
 * drawing the requirements.
 */
const KEY = 'pages.requirements'
const STEPS = ['choose', 'read', 'check', 'open', 'draw']

const { t } = useI18n()
</script>
