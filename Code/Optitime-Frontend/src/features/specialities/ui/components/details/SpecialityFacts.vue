<template>
  <div class="ot-about">
    <p v-if="note" class="ot-note" :class="note.look">
      <i :class="note.icon" aria-hidden="true"></i>{{ note.text }}
    </p>

    <dl class="ot-facts">
      <div
        v-for="(fact, index) in facts"
        :key="fact.label"
        class="ot-facts__item"
        :style="{ '--i': index }"
      >
        <dt>{{ fact.label }}</dt>
        <dd :dir="fact.dir">{{ fact.value }}</dd>
      </div>
    </dl>

    <!-- Rarely done, under what the speciality is. -->
    <div v-if="can.update.value || can.delete.value" class="ot-about__more">
      <AppButton
        v-if="can.update.value"
        :icon="view.isActive ? 'bi bi-slash-circle' : 'bi bi-arrow-counterclockwise'"
        :loading="busy"
        variant="quiet"
        @click="emit('active', !view.isActive)"
      >
        {{ t(`${KEY}.${view.isActive ? 'switchOff' : 'switchOn'}`) }}
      </AppButton>
      <AppButton
        v-if="can.delete.value"
        icon="bi bi-trash3"
        variant="danger"
        @click="emit('delete')"
      >
        {{ t(`${KEY}.delete`) }}
      </AppButton>
      <p v-if="can.update.value && view.isActive" class="ot-about__hint">
        {{ t(`${KEY}.switchOffHint`) }}
      </p>
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import AppButton from '@/components/common/AppButton.vue'
import { useSpecialities } from '@/features/specialities/model/composables/useSpecialityRegister'
import { useSpecialityWords } from '@/features/specialities/model/composables/useSpecialityWords'

/**
 * What a speciality is: its code and names, how it stands and what stands on
 * it, what needs doing about it, and under that switching it off or deleting it.
 */
const KEY = 'pages.specialities.details'
const NOTES = {
  stranded: { look: 'is-danger', icon: 'bi bi-exclamation-octagon' },
  allOff: { look: 'is-warning', icon: 'bi bi-person-slash' },
  empty: { look: 'is-seal', icon: 'bi bi-person-dash' },
  retired: { look: '', icon: 'bi bi-info-circle' },
}

const props = defineProps({
  view: { type: Object, required: true },
  /** Being switched on or off. */
  busy: { type: Boolean, default: false },
})
const emit = defineEmits(['active', 'delete'])

const words = useSpecialityWords()
const { t, locale } = words
const { can } = useSpecialities()

/** What most needs saying about it, if anything. */
const note = computed(() => {
  const { view } = props
  const key = view.state === 'staffed' && view.off === view.teachers ? 'allOff' : view.state
  if (!NOTES[key]) return null
  return { ...NOTES[key], text: t(`${KEY}.notes.${key}`, { teachers: words.teachers(view) }) }
})

const facts = computed(() => {
  const { view } = props
  return [
    { label: t('pages.specialities.facts.code'), value: view.code, dir: 'ltr' },
    {
      label: t(`pages.specialities.facts.${locale.value === 'ar' ? 'nameEn' : 'nameAr'}`),
      value: view.alt,
      dir: locale.value === 'ar' ? 'ltr' : 'rtl',
    },
    {
      label: t('pages.specialities.facts.state'),
      value: t(`pages.specialities.state.${view.state}`),
    },
    { label: t('pages.specialities.facts.teachers'), value: words.teachers(view) },
    view.teachers && { label: t(`${KEY}.accounts`), value: words.accounts(view) },
    { label: t('pages.specialities.facts.sections'), value: words.sections(view) },
    { label: t(`${KEY}.lectures`), value: words.lectures(view) },
  ].filter(Boolean)
})
</script>
