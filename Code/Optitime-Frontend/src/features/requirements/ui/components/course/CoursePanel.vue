<template>
  <AppSidePanel
    :open="Boolean(chosen)"
    icon="bi bi-signpost-split"
    :title="kept?.name ?? ''"
    :eyebrow="kept?.code ?? ''"
    :close-label="t('common.actions.close')"
    @close="close()"
  >
    <template v-if="kept" #chips>
      <span v-for="chip in chips" :key="chip" class="re__chip">{{ chip }}</span>
    </template>
    <template v-if="kept" #tools>
      <AppTabs v-model="tab" flush :label="kept.name" :panel-id="panelId" :tabs="tabs" />
    </template>

    <div v-if="kept" :id="panelId" class="panel" role="tabpanel">
      <CourseNotes :course="kept" />
      <Transition name="ot-swap" mode="out-in">
        <CoursePart :key="`${kept.id} ${tab}`" :course="kept" :tab="tab" />
      </Transition>
    </div>

    <template v-if="kept" #foot><CourseActs :course="kept" /></template>
  </AppSidePanel>
</template>

<script setup>
import { useId } from 'vue'
import { useI18n } from 'vue-i18n'
import AppSidePanel from '@/components/common/AppSidePanel.vue'
import AppTabs from '@/components/common/AppTabs.vue'
import { useCourseTabs } from '@/features/requirements/model/composables/useCourseTabs'
import { useRequirements } from '@/features/requirements/model/composables/useRequirementsMap'
import CourseActs from '@/features/requirements/ui/components/course/CourseActs.vue'
import CourseNotes from '@/features/requirements/ui/components/course/CourseNotes.vue'
import CoursePart from '@/features/requirements/ui/components/course/CoursePart.vue'
import { useKept } from '@/lib/useKept'

/** The chosen course on a phone, over the list: its path first, since there is no map. */
const { t } = useI18n()
const panelId = useId()
const { chosen, close } = useRequirements()
const kept = useKept(() => chosen.value)
const { tab, tabs, chips } = useCourseTabs(() => kept.value, { path: true })
</script>

<style scoped>
.panel {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: var(--ot-s-4);
}
</style>
