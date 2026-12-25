<template>
  <p v-for="lack in course.lacks" :key="lack" class="ot-note is-danger">
    <i class="bi bi-exclamation-octagon-fill" aria-hidden="true"></i>
    {{ sayLack ? sayLack(course, lack) : t(`pages.requirements.wrong.${lack}`) }}
  </p>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import { useRequirements } from '@/features/requirements/model/composables/useRequirementsMap'

/** What no student could meet in a course's requirements, and what puts it right. */
defineProps({ course: { type: Object, required: true } })
const { t } = useI18n()
const { sayLack } = useRequirements()
</script>
