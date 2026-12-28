<template>
  <AppSidePanel
    :open="Boolean(view)"
    icon="bi bi-person-video3"
    :title="kept?.name ?? ''"
    :eyebrow="kept ? [kept.departmentName, kept.facultyName].filter(Boolean).join(' · ') : ''"
    :close-label="t('common.actions.close')"
    @close="toggle(kept.id)"
  >
    <template v-if="kept" #chips>
      <span v-if="kept.number" class="re__chip" dir="ltr">{{ kept.number }}</span>
      <span v-if="kept.rank" class="re__chip">{{ rank(kept) }}</span>
      <TeacherBadge :state="kept.state" />
    </template>

    <template v-if="kept" #tools>
      <AppTabs
        v-model="tab"
        flush
        :label="t(`${KEY}.tabs.label`)"
        :panel-id="panelId"
        :tabs="tabs"
      />
    </template>

    <div v-if="kept" :id="panelId" role="tabpanel">
      <Transition name="ot-swap" mode="out-in">
        <TeacherFacts
          v-if="tab === 'about'"
          :key="`about-${kept.id}`"
          :profile="profile"
          :view="kept"
        />
        <TeacherCourses
          v-else-if="tab === 'courses'"
          :key="`courses-${kept.id}`"
          :profile="profile"
          :view="kept"
        />
        <PersonFacts v-else-if="tab === 'person'" :key="`person-${kept.id}`" :details="details" />
        <TeacherWeek v-else :key="`week-${kept.id}`" :profile="profile" :view="kept" />
      </Transition>
    </div>

    <template v-if="kept && mayEdit" #foot>
      <AppButton icon="bi bi-pencil" variant="primary" @click="desk.edit(kept, PARTS[tab])">
        {{ t(`${KEY}.edit`) }}
      </AppButton>
    </template>
  </AppSidePanel>
</template>

<script setup>
import { computed, ref, useId, watch } from 'vue'
import { useFresh } from '@/api/useFresh'
import AppButton from '@/components/common/AppButton.vue'
import AppSidePanel from '@/components/common/AppSidePanel.vue'
import AppTabs from '@/components/common/AppTabs.vue'
import { useTeacherDesk } from '@/features/instructors/model/composables/useTeacherActions'
import { useTeachers } from '@/features/instructors/model/composables/useTeacherRegister'
import { useTeacherWords } from '@/features/instructors/model/composables/useTeacherWords'
import TeacherCourses from '@/features/instructors/ui/components/details/TeacherCourses.vue'
import TeacherFacts from '@/features/instructors/ui/components/details/TeacherFacts.vue'
import TeacherWeek from '@/features/instructors/ui/components/details/TeacherWeek.vue'
import TeacherBadge from '@/features/instructors/ui/components/register/TeacherBadge.vue'
import PersonFacts from '@/features/people/ui/PersonFacts.vue'
import { useKept } from '@/lib/useKept'

/**
 * A teacher beside the register, a tab each: who they are and what they
 * carry, the courses they may teach, and their office hours and week. Their
 * profile is read when they are opened.
 */
const KEY = 'pages.teachers.details'
/** The part of the file each tab opens it at. */
const PARTS = { about: 'account', person: 'person', courses: 'courses', week: 'office' }

const props = defineProps({
  view: { type: Object, default: null },
  /** Counts the files saved: each time, what is open is read again. */
  saves: { type: Number, default: 0 },
})

const { t, rank } = useTeacherWords()
const { can, toggle } = useTeachers()
const desk = useTeacherDesk()
const panelId = useId()

const tab = ref('about')
const kept = useKept(
  () => props.view,
  () => (tab.value = 'about'),
)
const { data: profile, reload: reloadProfile } = useFresh(() =>
  kept.value ? `/admin/instructors/${encodeURIComponent(kept.value.id)}/profile` : '',
)
/** Their own record, read when its tab is opened. */
const { data: details, reload: reloadDetails } = useFresh(() =>
  kept.value && tab.value === 'person'
    ? `/admin/users/${encodeURIComponent(kept.value.row.user_id)}/details`
    : '',
)

watch(
  () => props.saves,
  () => {
    reloadProfile()
    reloadDetails()
  },
)

const mayEdit = computed(() => can.update.value || can.manage.value || can.degrees.value)
const tabs = computed(() =>
  [
    { key: 'about', label: t(`${KEY}.tabs.about`) },
    can.people.value && { key: 'person', label: t(`${KEY}.tabs.person`) },
    {
      key: 'courses',
      label: t(`${KEY}.tabs.courses`),
      count: kept.value.courses,
      wrong: kept.value.lacks.includes('noCourses') ? t('pages.teachers.lacksOne.noCourses') : '',
    },
    { key: 'week', label: t(`${KEY}.tabs.week`) },
  ].filter(Boolean),
)
</script>
