<template>
  <aside class="aside" :aria-label="course.name">
    <header class="aside__head">
      <div class="aside__titles">
        <span class="ot-code" dir="ltr">{{ course.code }}</span>
        <h3 class="aside__name">{{ course.name }}</h3>
        <p class="ot-paper__sub">{{ chips.join(' · ') }}</p>
      </div>
      <AppButton
        :aria-label="t('common.actions.close')"
        icon="bi bi-x-lg"
        size="small"
        variant="quiet"
        @click="close()"
      />
    </header>
    <CourseNotes :course="course" />

    <AppTabs v-model="tab" :label="course.name" :panel-id="panelId" :tabs="tabs" />
    <div :id="panelId" class="aside__part" role="tabpanel">
      <Transition name="ot-swap" mode="out-in">
        <CoursePart :key="`${course.id} ${tab}`" :course="course" :tab="tab" />
      </Transition>
    </div>
    <CourseActs :course="course" />
  </aside>
</template>

<script setup>
import { useId } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppTabs from '@/components/common/AppTabs.vue'
import { useCourseTabs } from '@/features/requirements/model/composables/useCourseTabs'
import { useRequirements } from '@/features/requirements/model/composables/useRequirementsMap'
import CourseActs from '@/features/requirements/ui/components/course/CourseActs.vue'
import CourseNotes from '@/features/requirements/ui/components/course/CourseNotes.vue'
import CoursePart from '@/features/requirements/ui/components/course/CoursePart.vue'

/** The chosen course beside the map or the table: what it needs, what it opens, what counts for it. */
const props = defineProps({ course: { type: Object, required: true } })

const { t } = useI18n()
const panelId = useId()
const { close } = useRequirements()
const { tab, tabs, chips } = useCourseTabs(() => props.course)
</script>

<style scoped>
/* Beside what scrolls, it stays in sight. */
.aside {
  position: sticky;
  inset-block-start: calc(var(--page-pad, 0px) * -1);
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  align-content: start;
  align-self: start;
  gap: var(--ot-s-4);
  max-block-size: calc(100dvh - var(--ot-s-20));
  padding: var(--ot-s-5);
  overflow-y: auto;
  overscroll-behavior: contain;
  animation: ot-arrive var(--ot-d-stage) var(--ot-ease-drawer) both;
}

.aside__head {
  display: flex;
  align-items: flex-start;
  gap: var(--ot-s-2);
}

.aside__titles {
  display: grid;
  flex: 1;
  justify-items: start;
  gap: var(--ot-s-1);
  min-inline-size: 0;
}

.aside__name {
  margin: 0;
  font-family: var(--ot-font-display);
  font-size: var(--ot-t-md);
  font-weight: 700;
  line-height: var(--ot-lh-snug);
}

.aside > .tabs {
  border-block-end: 1px solid var(--ot-border-soft);
}

@media (prefers-reduced-motion: reduce) {
  .aside {
    animation: none;
  }
}
</style>
