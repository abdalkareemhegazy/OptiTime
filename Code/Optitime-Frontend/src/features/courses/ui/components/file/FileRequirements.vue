<template>
  <div class="ot-form">
    <section class="ot-form__group">
      <header class="ot-form__head">
        <h3 class="ot-form__title">{{ t(`${KEY}.requirements.section`) }}</h3>
        <p class="ot-form__hint">{{ t(`${KEY}.requirements.sectionHint`) }}</p>
      </header>
      <CourseRequirementsBuilder :editor="editor" />
    </section>

    <section class="ot-form__group">
      <header class="ot-form__head">
        <h3 class="ot-form__title">{{ t(`${KEY}.equivalencies.section`) }}</h3>
        <p class="ot-form__hint">{{ t(`${KEY}.equivalencies.sectionHint`) }}</p>
      </header>
      <CourseEquivalenciesEditor :editor="editor" />
    </section>
  </div>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import CourseEquivalenciesEditor from '@/features/courses/ui/components/CourseEquivalenciesEditor.vue'
import CourseRequirementsBuilder from '@/features/courses/ui/components/CourseRequirementsBuilder.vue'

/** What must come before the course and with it, and the courses whose pass counts for it. */
const KEY = 'pages.coursesManagement.editor'

defineProps({ editor: { type: Object, required: true } })
const { t } = useI18n()
</script>
