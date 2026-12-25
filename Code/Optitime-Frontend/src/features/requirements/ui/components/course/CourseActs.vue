<template>
  <div class="acts">
    <AppButton
      v-if="can.update.value && !course.other"
      icon="bi bi-pencil"
      tag="router-link"
      :to="inCourses('requirements')"
      variant="primary"
    >
      {{ t(`${KEY}.edit`) }}
    </AppButton>
    <AppButton icon="bi bi-journal-bookmark" tag="router-link" :to="inCourses()">
      {{ t(`${KEY}.open`) }}
    </AppButton>
  </div>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import { useRequirements } from '@/features/requirements/model/composables/useRequirementsMap'

/** From a course of the map to the courses page: its details there, or its file at its requirements. */
const KEY = 'pages.requirements.course'

const props = defineProps({ course: { type: Object, required: true } })

const { t } = useI18n()
const { can } = useRequirements()
const inCourses = (part) => ({
  path: '/admin/courses',
  query: { open: props.course.id, ...(part && { edit: part }) },
})
</script>

<style scoped>
.acts {
  display: flex;
  flex-wrap: wrap;
  gap: var(--ot-s-2);
}
</style>
