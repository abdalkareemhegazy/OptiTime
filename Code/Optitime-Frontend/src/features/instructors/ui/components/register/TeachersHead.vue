<template>
  <RegisterHead :answer="answer">
    <template #line>
      <i class="bi bi-person-video3" aria-hidden="true"></i>
      <span>{{ t(`${KEY}.line`) }}</span>
    </template>
    <template #actions>
      <div class="ot-presses">
        <TeachersGuide />
        <AppButton
          v-if="can.create.value"
          icon="bi bi-person-plus"
          variant="primary"
          @click="emit('create')"
        >
          {{ t(`${KEY}.new`) }}
        </AppButton>
      </div>
    </template>

    <template v-if="store.initialized && views.length">
      <RegisterFigures
        :chosen="shown.state || 'all'"
        :figures="figures"
        :label="t(`${KEY}.figures.label`)"
        @pick="pick('state', $event === 'all' ? '' : $event)"
      />
      <RegisterReasons
        :chosen="shown.reason"
        :reasons="said"
        :title="t(`${KEY}.reasons.title`)"
        @pick="pick('reason', $event)"
      />
    </template>
  </RegisterHead>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import RegisterFigures from '@/components/register/RegisterFigures.vue'
import RegisterHead from '@/components/register/RegisterHead.vue'
import RegisterReasons from '@/components/register/RegisterReasons.vue'
import { useTeachers } from '@/features/instructors/model/composables/useTeacherRegister'
import TeachersGuide from '@/features/instructors/ui/components/register/TeachersGuide.vue'
import { localName } from '@/lib/names'
import { useCounted } from '@/lib/useCounted'

/**
 * The head of the teachers: whether every active teacher has what the
 * timetable needs of them, how many stand where against their hours, and
 * what is worth a look.
 */
const KEY = 'pages.teachers'
const LOOKS = {
  all: { icon: 'bi bi-person-video3' },
  ready: { icon: 'bi bi-check2-circle', tone: 'var(--ot-success)' },
  short: { icon: 'bi bi-hourglass-split', tone: 'var(--ot-seal)' },
  over: { icon: 'bi bi-exclamation-octagon', tone: 'var(--ot-danger)' },
  off: { icon: 'bi bi-slash-circle', tone: 'var(--ot-text-faint)' },
}

const emit = defineEmits(['create'])
const { t } = useI18n()
const counted = useCounted()
const { store, can, views, shown, pick, states, reasons } = useTeachers()

const answer = computed(() => {
  if (!store.initialized) return null
  if (!views.value.length)
    return { key: 'none', tone: 'quiet', icon: 'bi bi-person-video3', ...words('none') }
  for (const lack of ['over', 'noCourses']) {
    const some = views.value.filter((view) => view.lacks.includes(lack)).length
    if (some) {
      return {
        key: lack,
        tone: 'held',
        icon: 'bi bi-exclamation-lg',
        title: counted(`${KEY}.head.${lack}`, some),
        text: t(`${KEY}.head.${lack}Text`),
      }
    }
  }
  return { key: 'ready', tone: 'ready', icon: 'bi bi-check-lg', ...words('ready') }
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
    loud: key === 'over' && count > 0,
  })),
)
const term = computed(() => localName(store.term))
const said = computed(() =>
  reasons.value.map((reason) => ({
    ...reason,
    label: t(`${KEY}.reasons.${reason.key}`, { term: term.value }),
  })),
)
</script>
