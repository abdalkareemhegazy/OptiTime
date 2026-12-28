<template>
  <div class="ot-form">
    <section class="ot-form__group">
      <header class="ot-form__head">
        <h3 class="ot-form__title">{{ t(`${KEY}.groups.courses`) }}</h3>
        <p class="ot-form__hint">{{ t(`${KEY}.groups.coursesHint`) }}</p>
      </header>
      <CourseSearch
        :disabled="editor.saving || editor.reading"
        :listed="editor.listed"
        @pick="editor.addCourse($event)"
      />
      <p v-if="editor.reading" class="ot-paper__sub">{{ t(`${KEY}.reading`) }}</p>
      <p v-else-if="!editor.rows.length" class="ot-note">{{ t(`${KEY}.noCourses`) }}</p>
      <ul v-else class="ot-lines">
        <li v-for="row in editor.rows" :key="row.courseId">
          <QualifiedCourseRow
            :disabled="editor.saving"
            mode="manage"
            :problem="editor.errors[`courses.${row.courseId}`] || ''"
            :row="row"
            @remove="editor.removeCourse(row.courseId)"
            @restore="editor.restoreCourse(row.courseId)"
            @toggle="editor.toggleComponent(row.courseId, $event)"
          />
        </li>
      </ul>
    </section>
  </div>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import CourseSearch from '@/features/instructors/ui/components/CourseSearch.vue'
import QualifiedCourseRow from '@/features/instructors/ui/components/QualifiedCourseRow.vue'

/** The courses a teacher may teach, and which parts of each: found by code or name and added one at a time. */
const KEY = 'pages.teachers.file'

defineProps({ editor: { type: Object, required: true } })
const { t } = useI18n()
</script>
