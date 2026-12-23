<template>
  <RegisterHead :answer="answer">
    <template #line>
      <i class="bi bi-mortarboard" aria-hidden="true"></i>
      <span>{{ t(`${KEY}.line`) }}</span>
    </template>
    <template #actions>
      <div class="ot-presses">
        <ProgramsGuide />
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
import { usePrograms } from '@/features/programs/model/composables/useProgramRegister'
import ProgramsGuide from '@/features/programs/ui/components/register/ProgramsGuide.vue'
import { useCounted } from '@/lib/useCounted'

/**
 * The head of the programmes: whether every open one has what its students
 * need and every department awards something, how many stand where, and what
 * is missing.
 */
const KEY = 'pages.programs'
const LOOKS = {
  all: { icon: 'bi bi-mortarboard' },
  ready: { icon: 'bi bi-check2-circle', tone: 'var(--ot-success)' },
  lacking: { icon: 'bi bi-exclamation-octagon', tone: 'var(--ot-danger)' },
  closed: { icon: 'bi bi-slash-circle', tone: 'var(--ot-text-faint)' },
}

const emit = defineEmits(['create'])
const { t } = useI18n()
const counted = useCounted()
const { store, can, views, bare, shown, pick, states, reasons } = usePrograms()

const answer = computed(() => {
  if (!store.initialized) return null
  if (!views.value.length) {
    return { tone: 'quiet', icon: 'bi bi-mortarboard', ...words('none') }
  }
  const lacking = views.value.filter((view) => view.state === 'lacking').length
  if (lacking) return held('lacking', lacking)
  if (bare.value.length) return held('bare', bare.value.length)
  return { tone: 'ready', icon: 'bi bi-check-lg', ...words('ready') }
})

const words = (key) => ({
  key,
  title: t(`${KEY}.head.${key}`),
  text: t(`${KEY}.head.${key}Text`),
})
const held = (key, count) => ({
  key,
  tone: 'held',
  icon: 'bi bi-exclamation-lg',
  title: counted(`${KEY}.head.${key}`, count),
  text: t(`${KEY}.head.${key}Text`),
})

const figures = computed(() =>
  [
    { key: 'all', count: states.value.reduce((sum, { count }) => sum + count, 0) },
    ...states.value,
  ].map(({ key, count }) => ({
    key,
    count,
    ...LOOKS[key],
    label: t(`${KEY}.${key === 'all' ? 'figures' : 'states'}.${key}`),
    note: t(`${KEY}.figures.${key}Note`),
    loud: key === 'lacking' && count > 0,
  })),
)
const said = computed(() =>
  reasons.value.map((reason) => ({ ...reason, label: t(`${KEY}.reasons.${reason.key}`) })),
)
</script>
