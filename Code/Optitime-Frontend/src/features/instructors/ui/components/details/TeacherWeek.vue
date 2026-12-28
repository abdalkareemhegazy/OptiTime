<template>
  <div class="week">
    <section class="week__part">
      <h4 class="week__title">{{ t(`${KEY}.officeHours`) }}</h4>
      <RegisterWait v-if="!profile" :rows="2" />
      <OfficeHoursEditor v-else-if="slots.length" :slots="slots" read-only />
      <p v-else class="ot-paper__sub">{{ t(`${KEY}.noOfficeHours`) }}</p>
    </section>
    <section class="week__part">
      <h4 class="week__title">
        {{ term ? t(`${KEY}.weekOf`, { term }) : t(`${KEY}.weekNoTerm`) }}
      </h4>
      <p class="week__state" :class="`is-${view.week}`">
        {{ t(`pages.teachers.week.${view.week}`) }}
      </p>
      <p class="ot-paper__sub">{{ t(`${KEY}.weekHint.${view.week}`) }}</p>
      <AppButton
        v-if="mayLook && term"
        icon="bi bi-calendar-week"
        tag="router-link"
        :to="{ name: 'availability-overview', query: { instructor: view.id } }"
      >
        {{ t(`${KEY}.lookAtWeek`) }}
      </AppButton>
    </section>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import RegisterWait from '@/components/register/RegisterWait.vue'
import { profileDraft } from '@/features/instructors/lib/teachingProfile'
import { useTeachers } from '@/features/instructors/model/composables/useTeacherRegister'
import OfficeHoursEditor from '@/features/instructors/ui/components/OfficeHoursEditor.vue'
import { localName } from '@/lib/names'
import { useAuthStore } from '@/store/auth.store'

/** When a teacher is in their office for students, and whether their week for the term being collected is in. */
const KEY = 'pages.teachers.details.week'

const props = defineProps({
  view: { type: Object, required: true },
  profile: { type: Object, default: null },
})

const { t } = useI18n()
const { store } = useTeachers()
const mayLook = useAuthStore().hasPermission('instructor_availability.overview')
const term = computed(() => localName(store.term))
const slots = computed(() => profileDraft(props.profile ?? {}).office_hours)
</script>

<style scoped>
.week {
  display: grid;
  gap: var(--ot-s-5);
}

.week__part {
  display: grid;
  justify-items: start;
  gap: var(--ot-s-2);
}

.week__part > :not(.week__title, .week__state, .ot-paper__sub, a) {
  justify-self: stretch;
}

.week__title {
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 700;
}

.week__state {
  margin: 0;
  font-weight: 600;
}

.week__state.is-submitted {
  color: var(--ot-success);
}

.week__state.is-none {
  color: var(--ot-text-muted);
}
</style>
