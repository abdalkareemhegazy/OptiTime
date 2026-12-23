<template>
  <RegisterHead :answer="answer">
    <template #line>
      <i class="bi bi-diagram-3" aria-hidden="true"></i>
      <span>{{ t(`${KEY}.line`) }}</span>
    </template>
    <template #actions>
      <div class="ot-presses">
        <StructureGuide />
        <AppButton
          v-for="(kind, index) in adds"
          :key="kind"
          icon="bi bi-plus-lg"
          :variant="index === adds.length - 1 ? 'primary' : 'ghost'"
          @click="emit('create', kind)"
        >
          {{ t(`${KEY}.new.${kind}`) }}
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
import { LACKS } from '@/features/organization/lib/structureView'
import { useStructure } from '@/features/organization/model/composables/useStructureRegister'
import StructureGuide from '@/features/organization/ui/components/register/StructureGuide.vue'
import { useCounted } from '@/lib/useCounted'

/**
 * The head of the structure: whether every open faculty, department and
 * office has a leader who holds the post, how many stand where on the side
 * shown, and what is missing.
 */
const KEY = 'pages.organization'
const LOOKS = {
  all: { icon: 'bi bi-diagram-3' },
  ready: { icon: 'bi bi-check2-circle', tone: 'var(--ot-success)' },
  lacking: { icon: 'bi bi-exclamation-octagon', tone: 'var(--ot-danger)' },
  closed: { icon: 'bi bi-slash-circle', tone: 'var(--ot-text-faint)' },
}
/** What is made from the head on each side. */
const ADDS = { academic: ['faculty', 'department'], units: ['unit'] }

const emit = defineEmits(['create'])
const { t } = useI18n()
const counted = useCounted()
const { store, can, views, shown, pick, states, reasons } = useStructure()

const adds = computed(() => ADDS[shown.side].filter((kind) => can[kind].create.value))

/** The whole institution's answer, whichever side is shown: the gravest first. */
const answer = computed(() => {
  if (!store.initialized) return null
  if (!views.value.length) return { tone: 'quiet', icon: 'bi bi-diagram-3', ...words('none') }
  for (const lack of LACKS) {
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
  return { tone: 'ready', icon: 'bi bi-check-lg', ...words('ready') }
})

const words = (key) => ({
  key,
  title: t(`${KEY}.head.${key}`),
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
