<template>
  <AppSidePanel
    :open="Boolean(view)"
    wide
    icon="bi bi-journal-bookmark"
    :title="kept?.name ?? ''"
    :eyebrow="kept ? `${kept.departmentName} · ${kept.facultyName}` : ''"
    :close-label="t(`${KEY}.close`)"
    @close="toggle(kept.id)"
  >
    <template v-if="kept" #chips>
      <span class="re__chip" dir="ltr">{{ kept.code }}</span>
      <span class="re__chip">{{ year(kept) }}</span>
      <span class="re__chip">{{ credits(kept) }}</span>
      <ReadinessBadge v-if="kept.archived" :view="kept" />
      <OfferBadge v-else :view="kept" />
    </template>

    <template v-if="kept" #tools>
      <AppTabs v-model="tab" flush :label="t(`${TABS}.label`)" :panel-id="panelId" :tabs="tabs" />
    </template>

    <div v-if="kept" :id="panelId" role="tabpanel">
      <Transition name="ot-swap" mode="out-in">
        <CourseReadiness v-if="tab === 'ready'" :key="`ready-${kept.id}`" :view="kept" />

        <div v-else-if="tab === 'about'" :key="`about-${kept.id}`" class="details__part">
          <DetailsFacts :view="kept" />
          <!-- Rarely done, and what cannot be undone, under what the course is. -->
          <div v-if="can.update.value || can.delete.value" class="details__more">
            <AppButton
              v-if="can.update.value"
              :disabled="kept.offered && !kept.archived"
              :icon="kept.archived ? 'bi bi-arrow-counterclockwise' : 'bi bi-archive'"
              :loading="desk.archivingId.value === kept.id"
              :title="kept.offered && !kept.archived ? t(`${KEY}.archiveOffered`) : undefined"
              variant="quiet"
              @click="desk.setArchived(kept, !kept.archived)"
            >
              {{ t(`${CARD}.${kept.archived ? 'restore' : 'archive'}`) }}
            </AppButton>
            <AppButton
              v-if="can.delete.value"
              icon="bi bi-trash3"
              variant="danger"
              @click="desk.askDelete(kept)"
            >
              {{ t(`${CARD}.delete`) }}
            </AppButton>
          </div>
        </div>

        <DetailsNeeds v-else-if="tab === 'needs'" :key="`needs-${kept.id}`" :view="kept" />
        <DetailsSections v-else :key="`sections-${kept.id}`" :view="kept" />
      </Transition>
    </div>

    <template v-if="kept" #foot>
      <div class="details__foot">
        <AppButton
          v-if="can.update.value"
          icon="bi bi-pencil"
          variant="primary"
          @click="desk.edit(kept, EDIT_PART[tab])"
        >
          {{ t(`${CARD}.edit`) }}
        </AppButton>
        <AppButton icon="bi bi-journal-text" @click="desk.syllabus(kept)">
          {{ t(`${CARD}.editSyllabus`) }}
        </AppButton>
        <AppButton
          v-if="can.components.value"
          icon="bi bi-pie-chart"
          @click="desk.components(kept)"
        >
          {{ t(`${CARD}.editComponents`) }}
        </AppButton>
      </div>
    </template>
  </AppSidePanel>
</template>

<script setup>
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppSidePanel from '@/components/common/AppSidePanel.vue'
import AppTabs from '@/components/common/AppTabs.vue'
import { useDesk } from '@/features/courses/model/composables/useCourseActions'
import { useRegister } from '@/features/courses/model/composables/useCourseRegister'
import { useRegisterWords } from '@/features/courses/model/composables/useRegisterWords'
import CourseReadiness from '@/features/courses/ui/components/register/CourseReadiness.vue'
import DetailsFacts from '@/features/courses/ui/components/register/DetailsFacts.vue'
import DetailsNeeds from '@/features/courses/ui/components/register/DetailsNeeds.vue'
import DetailsSections from '@/features/courses/ui/components/register/DetailsSections.vue'
import OfferBadge from '@/features/courses/ui/components/register/OfferBadge.vue'
import ReadinessBadge from '@/features/courses/ui/components/register/ReadinessBadge.vue'
import { useKept } from '@/lib/useKept'

/**
 * A course's details beside the register, which stays where it was, a tab
 * each: whether the timetable will take it and what it lacks, what the course
 * is, what it requires, and its sections this term. The editor opens at the
 * part of the tab being read. Those who only read find everything here.
 */
const KEY = 'pages.coursesManagement.register.details'
const TABS = `${KEY}.tabs`
const CARD = 'pages.coursesManagement.register.card'
/** The part of the course's file each tab is changed in. */
const EDIT_PART = { ready: 'card', about: 'card', needs: 'requirements', sections: 'teaching' }

const props = defineProps({ view: { type: Object, default: null } })

const { t } = useI18n()
const { can, toggle } = useRegister()
const { year, credits } = useRegisterWords()
const desk = useDesk()
const panelId = `details-${Math.random().toString(36).slice(2, 8)}`

// A course opened anew opens at whether it reaches the timetable.
const tab = ref('ready')
const kept = useKept(
  () => props.view,
  () => (tab.value = 'ready'),
)

const wrongSection = (section) =>
  section.noTeacher || section.teachersOff || section.noLab || section.tooBig

const tabs = computed(() => {
  const view = kept.value
  if (!view) return []
  const needs = view.requirements.length + view.corequisites.length + view.equivalents.length
  return [
    {
      key: 'ready',
      label: t(`${TABS}.ready`),
      wrong: view.blockers.length ? t(`${TABS}.readyWrong`) : '',
    },
    { key: 'about', label: t(`${TABS}.about`) },
    { key: 'needs', label: t(`${TABS}.needs`), count: needs },
    {
      key: 'sections',
      label: t(`${TABS}.sections`),
      count: view.sectionsCount,
      wrong: view.sections.some(wrongSection) ? t(`${TABS}.sectionsWrong`) : '',
    },
  ]
})
</script>

<style scoped>
.details__part {
  display: grid;
  gap: var(--ot-s-5);
}

.details__more,
.details__foot {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--ot-s-2);
}

/* A phone: the first across the foot, the other two side by side under it. */
@media (max-width: 640px) {
  .details__foot > * {
    flex: 1 1 0;
  }

  .details__foot > :first-child:not(:only-child) {
    flex-basis: 100%;
  }
}
</style>
