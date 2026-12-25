<template>
  <span v-if="!course.needs.length && !course.withs.length" class="needs is-none">
    {{ t(`${KEY}.nothing`) }}
  </span>
  <template v-else>
    <span v-for="(group, at) in course.needs" :key="at" class="needs">{{
      requirement(group)
    }}</span>
    <span v-for="(group, at) in course.withs" :key="`with-${at}`" class="needs is-with">
      {{ t(`${KEY}.with`, { courses: requirement(group) }) }}
    </span>
  </template>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import { useRequirementWords } from '@/features/requirements/model/composables/useRequirementWords'

/** What a course needs, a line each: all of the lines, and of one line any of its courses. */
const KEY = 'pages.requirements.table'

defineProps({ course: { type: Object, required: true } })
const { t } = useI18n()
const { requirement } = useRequirementWords()
</script>

<style scoped>
.needs {
  display: block;
}

.needs.is-none,
.needs.is-with {
  color: var(--ot-text-faint);
}
</style>
