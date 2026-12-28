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
import { RECORD_LOOK, STATE_LOOKS, STATES } from '@/features/instructors/lib/teacherView'

/**
 * How the teachers page works: adding a teacher, the courses they can teach,
 * their hours, narrowing, and a teacher opened; then where a teacher's hours
 * stand, an account switched off, and a record still incomplete.
 */
const KEY = 'pages.teachers'
const STEPS = ['add', 'courses', 'load', 'find', 'open']

const { t } = useI18n()

const terms = computed(() => [
  ...STATES.map((key) => ({
    label: t(`${KEY}.badge.${key}`),
    look: STATE_LOOKS[key],
    text: t(key === 'off' ? `${KEY}.details.closeHint` : `${KEY}.guide.terms.${key}`),
  })),
  {
    label: t(`${KEY}.record.incomplete`),
    look: RECORD_LOOK,
    text: t(`${KEY}.guide.terms.incomplete`),
  },
])
</script>
