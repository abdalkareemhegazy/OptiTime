<template>
  <RegisterHead :answer="answer">
    <template #line>
      <i class="bi bi-bookmark-star" aria-hidden="true"></i>
      <span>{{ t(`${KEY}.line`) }}</span>
    </template>
    <template #actions>
      <div class="ot-presses">
        <SpecialitiesGuide />
        <AppButton
          v-if="can.create.value"
          icon="bi bi-plus-lg"
          variant="primary"
          @click="emit('create')"
        >
          {{ t(`${KEY}.new`) }}
        </AppButton>
      </div>
    </template>

    <RegisterFigures
      v-if="store.initialized && views.length"
      :chosen="shown.state || 'all'"
      :figures="figures"
      :label="t(`${KEY}.figures.label`)"
      @pick="pick('state', $event === 'all' ? '' : $event)"
    />
  </RegisterHead>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import RegisterFigures from '@/components/register/RegisterFigures.vue'
import RegisterHead from '@/components/register/RegisterHead.vue'
import { useSpecialities } from '@/features/specialities/model/composables/useSpecialityRegister'
import SpecialitiesGuide from '@/features/specialities/ui/components/register/SpecialitiesGuide.vue'
import { number } from '@/lib/formats'
import { useCounted } from '@/lib/useCounted'

/**
 * The head of the specialities: whether any switched off still has teachers
 * under it, or any offered has none, and how many stand where.
 */
const KEY = 'pages.specialities'
const LOOKS = {
  all: { icon: 'bi bi-bookmark-star' },
  staffed: { icon: 'bi bi-people', tone: 'var(--ot-success)' },
  empty: { icon: 'bi bi-person-dash', tone: 'var(--ot-seal)' },
  stranded: { icon: 'bi bi-exclamation-octagon', tone: 'var(--ot-danger)' },
  retired: { icon: 'bi bi-slash-circle', tone: 'var(--ot-text-faint)' },
}

const emit = defineEmits(['create'])
const { t } = useI18n()
const counted = useCounted()
const { store, can, views, shown, pick, states } = useSpecialities()

const some = (state) => views.value.filter((view) => view.state === state).length

const answer = computed(() => {
  if (!store.initialized) return null
  if (!views.value.length) {
    return { key: 'none', tone: 'quiet', icon: 'bi bi-bookmark-star', ...words('none') }
  }
  const stranded = some('stranded')
  if (stranded) {
    return {
      key: 'stranded',
      tone: 'held',
      icon: 'bi bi-exclamation-lg',
      title: counted(`${KEY}.head.stranded`, stranded),
      text: t(`${KEY}.head.strandedText`),
    }
  }
  const empty = some('empty')
  if (empty) {
    return {
      key: 'empty',
      tone: 'quiet',
      icon: 'bi bi-person-dash',
      title: counted(`${KEY}.head.empty`, empty),
      text: t(`${KEY}.head.emptyText`),
    }
  }
  const teachers = views.value.reduce((sum, view) => sum + view.teachers, 0)
  return {
    key: 'ready',
    tone: 'ready',
    icon: 'bi bi-check-lg',
    title: t(`${KEY}.head.ready`),
    text: t(`${KEY}.head.readyText`, { count: number(teachers) }),
  }
})

const words = (key) => ({ title: t(`${KEY}.head.${key}`), text: t(`${KEY}.head.${key}Text`) })

const figures = computed(() =>
  [
    { key: 'all', count: states.value.reduce((sum, { count }) => sum + count, 0) },
    ...states.value,
  ].map(({ key, count }) => ({
    key,
    count,
    ...LOOKS[key],
    label: t(`${KEY}.figures.${key}`),
    note: t(`${KEY}.figures.${key}Note`),
    loud: key === 'stranded' && count > 0,
  })),
)
</script>
