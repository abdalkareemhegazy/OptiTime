<template>
  <div class="ot-about">
    <p v-for="lack in view.lacks" :key="lack" class="ot-note is-danger">
      <i class="bi bi-exclamation-octagon" aria-hidden="true"></i
      >{{ t(`${KEY}.lacks.${lack}`, { term }) }}
    </p>
    <p v-if="view.missing.length" class="ot-note is-warning">
      <i class="bi bi-clipboard-x" aria-hidden="true"></i
      >{{ t('pages.people.missing', { fields: missing(view) }) }}
    </p>

    <dl class="ot-facts">
      <div
        v-for="(fact, index) in facts"
        :key="`${index}-${fact.label}`"
        class="ot-facts__item"
        :style="{ '--i': index }"
      >
        <dt>{{ fact.label }}</dt>
        <dd :dir="fact.ltr ? 'ltr' : undefined">{{ fact.value }}</dd>
      </div>
    </dl>

    <!-- Rarely done, under who the teacher is. -->
    <div v-if="can.update.value || can.delete.value" class="ot-about__more">
      <AppButton
        v-if="can.update.value"
        :icon="view.isActive ? 'bi bi-slash-circle' : 'bi bi-arrow-counterclockwise'"
        :loading="desk.busy.value === view.id"
        variant="quiet"
        @click="desk.setActive(view, !view.isActive)"
      >
        {{ t(`${KEY}.${view.isActive ? 'close' : 'reopen'}`) }}
      </AppButton>
      <AppButton
        v-if="can.delete.value"
        icon="bi bi-trash3"
        variant="danger"
        @click="desk.askDelete(view)"
      >
        {{ t(`${KEY}.delete`) }}
      </AppButton>
      <p v-if="can.update.value && view.isActive" class="ot-about__hint">
        {{ t(`${KEY}.closeHint`) }}
      </p>
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import { degreeWords } from '@/features/instructors/lib/teacherDegrees'
import { useTeacherDesk } from '@/features/instructors/model/composables/useTeacherActions'
import { useTeachers } from '@/features/instructors/model/composables/useTeacherRegister'
import { useTeacherWords } from '@/features/instructors/model/composables/useTeacherWords'
import { localName, localText } from '@/lib/names'

/** Who a teacher is and what they carry, a line each, with what the timetable lacks of them said first. */
const KEY = 'pages.teachers.details'

const props = defineProps({
  view: { type: Object, required: true },
  /** Their teaching profile, once read. */
  profile: { type: Object, default: null },
})

const { t, load, sections, rank, missing } = useTeacherWords()
const { locale } = useI18n()
const { store, can } = useTeachers()
const desk = useTeacherDesk()

const term = computed(() => localName(store.term))
const yes = (value) => t(`${KEY}.${value ? 'yes' : 'no'}`)
/** Each degree they hold, a line each; until their profile is read, the highest. */
function degreeFacts(view, profile) {
  const comma = t('pages.people.comma')
  if (!profile?.degrees?.length)
    return view.degree
      ? [{ label: t(`${KEY}.degree`), value: t(`pages.teachingProfile.degrees.${view.degree}`) }]
      : []
  return profile.degrees.map((degree) => {
    const { what, where } = degreeWords(degree, locale.value, comma)
    return {
      label: t(`pages.teachingProfile.degrees.${degree.level}`),
      value: [what, where].filter(Boolean).join(' · '),
    }
  })
}

const facts = computed(() => {
  const { view, profile } = props
  const fine = profile ? localText(profile, 'specialization') : ''
  return [
    { label: t(`${KEY}.email`), value: view.email, ltr: true },
    view.number && { label: t(`${KEY}.number`), value: view.number, ltr: true },
    {
      label: t(`${KEY}.department`),
      value:
        [view.departmentName, view.facultyName].filter(Boolean).join(' · ') ||
        t('pages.teachers.noDepartment'),
    },
    {
      label: t(`${KEY}.specialization`),
      value: [view.specialization || t('pages.teachers.noSpecialization'), fine]
        .filter(Boolean)
        .join(' · '),
    },
    view.rank && { label: t(`${KEY}.rank`), value: rank(view) },
    ...degreeFacts(view, profile),
    { label: t(`${KEY}.agreed`), value: t(`${KEY}.between`, { min: view.min, max: view.max }) },
    {
      label: term.value ? t(`${KEY}.carriesIn`, { term: term.value }) : t(`${KEY}.carries`),
      value: `${load(view)} · ${sections(view)}`,
    },
    { label: t(`${KEY}.partTime`), value: yes(view.partTime) },
    { label: t(`${KEY}.proctor`), value: yes(view.proctor) },
    profile?.office_location && { label: t(`${KEY}.office`), value: profile.office_location },
    {
      label: t(`${KEY}.account`),
      value: t(`${KEY}.${view.isActive ? 'accountOn' : 'accountOff'}`),
    },
  ].filter(Boolean)
})
</script>
