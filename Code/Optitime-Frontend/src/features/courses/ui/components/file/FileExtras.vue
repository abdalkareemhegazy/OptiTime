<template>
  <div class="ot-form">
    <!-- What its grade is usually made of -->
    <section class="ot-form__group">
      <header class="ot-form__head">
        <h3 class="ot-form__title">{{ t(`${KEY}.sections.components`) }}</h3>
        <AppButton
          v-if="canEditComponents"
          icon="bi bi-sliders"
          size="small"
          @click="emit('edit-components')"
        >
          {{ t(`${KEY}.components.edit`) }}
        </AppButton>
        <p class="ot-form__hint">{{ t(`${KEY}.sections.componentsHint`) }}</p>
      </header>

      <span v-if="editor.template.loading" class="ot-skeleton extras__wait"></span>
      <p v-else-if="editor.template.failed" class="ot-note is-danger">
        {{ t(`${KEY}.components.loadFailed`) }}
      </p>
      <template v-else>
        <WeightBar :parts="editor.template.strip" />
        <span
          class="ot-badge extras__source"
          :class="editor.template.hasOwn ? 'is-brand' : 'is-plain'"
        >
          {{ t(`${KEY}.components.${editor.template.hasOwn ? 'own' : 'standard'}`) }}
        </span>
      </template>
    </section>

    <!-- What it teaches, week by week -->
    <section class="ot-form__group">
      <header class="ot-form__head">
        <h3 class="ot-form__title">{{ t(`${KEY}.sections.syllabus`) }}</h3>
        <AppButton icon="bi bi-journal-text" size="small" @click="emit('edit-syllabus')">
          {{ t(`${KEY}.syllabus.${syllabus.count ? 'edit' : 'write'}`) }}
        </AppButton>
        <p class="ot-form__hint">{{ t(`${KEY}.sections.syllabusHint`) }}</p>
      </header>
      <p class="extras__syllabus">
        <template v-if="syllabus.count">
          {{
            t(countKey(`${CARD}.topics`, syllabus.count, { hundred: true }), {
              count: syllabus.count,
              week: syllabus.lastWeek,
            })
          }}
        </template>
        <template v-else>{{ t(`${KEY}.syllabus.none`) }}</template>
      </p>
    </section>
  </div>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import WeightBar from '@/features/exams/ui/components/assessment/WeightBar.vue'
import { countKey } from '@/lib/countKey'

/** A saved course's grade components and syllabus, each with the press that opens its own editor. */
const KEY = 'pages.coursesManagement.editor'
const CARD = 'pages.coursesManagement.register.card'

defineProps({
  editor: { type: Object, required: true },
  canEditComponents: { type: Boolean, default: false },
  /** The saved syllabus: { count, lastWeek }. */
  syllabus: { type: Object, required: true },
})
const emit = defineEmits(['edit-components', 'edit-syllabus'])

const { t } = useI18n()
</script>

<style scoped>
.extras__wait {
  --h: var(--ot-s-10);
}

.extras__source {
  justify-self: start;
}

.extras__syllabus {
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 600;
}
</style>
