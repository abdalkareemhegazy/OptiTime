<template>
  <RegisterWait v-if="!profile" :rows="4" />
  <div v-else class="courses">
    <p v-if="!rows.length" class="ot-note is-danger">
      <i class="bi bi-exclamation-octagon" aria-hidden="true"></i>{{ t(`${KEY}.none`) }}
    </p>
    <ul v-else class="ot-lines">
      <li v-for="row in rows" :key="row.courseId">
        <QualifiedCourseRow :row="row" />
      </li>
    </ul>
    <p v-if="unlisted.length" class="ot-note">
      <i class="bi bi-info-circle" aria-hidden="true"></i
      >{{ t(`${KEY}.unlisted`, { courses: unlisted }) }}
    </p>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import RegisterWait from '@/components/register/RegisterWait.vue'
import { courseRows } from '@/features/instructors/lib/teachingProfile'
import QualifiedCourseRow from '@/features/instructors/ui/components/QualifiedCourseRow.vue'
import { localName } from '@/lib/names'

/** The courses a teacher may teach, with the parts and how much they would like each, and those taught but not listed. */
const KEY = 'pages.teachers.details.courses'

const props = defineProps({
  view: { type: Object, required: true },
  profile: { type: Object, default: null },
})

const { t } = useI18n()
const rows = computed(() => courseRows(props.profile ?? {}))
const unlisted = computed(() =>
  (props.profile?.unlisted_courses ?? [])
    .map((course) => `${course.code} ${localName(course)}`)
    .join('، '),
)
</script>

<style scoped>
.courses {
  display: grid;
  gap: var(--ot-s-3);
}
</style>
