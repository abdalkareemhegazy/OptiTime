<template>
  <RegisterHead :answer="answer">
    <template #line>
      <i class="bi bi-journals" aria-hidden="true"></i>
      <span>{{ t(`${KEY}.line`) }}</span>
    </template>
    <template #actions>
      <div class="ot-presses">
        <PlansGuide />
        <AppButton
          v-if="can.create.value && programs.length"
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
import { usePlans } from '@/features/plans/model/composables/usePlansRegister'
import PlansGuide from '@/features/plans/ui/components/register/PlansGuide.vue'
import { useCounted } from '@/lib/useCounted'

/**
 * The head of the plans: whether every open programme has an approved plan
 * its students follow, how many plans stand where, and what is worth a look.
 */
const KEY = 'pages.plans'
const LOOKS = {
  all: { icon: 'bi bi-journals' },
  active: { icon: 'bi bi-patch-check', tone: 'var(--ot-success)' },
  draft: { icon: 'bi bi-pencil-square', tone: 'var(--ot-seal)' },
  archived: { icon: 'bi bi-archive', tone: 'var(--ot-text-faint)' },
}

const emit = defineEmits(['create'])
const { t } = useI18n()
const counted = useCounted()
const { store, can, programs, views, shown, pick, states, reasons } = usePlans()

const answer = computed(() => {
  if (!store.initialized) return null
  if (!programs.value.length)
    return { key: 'none', tone: 'quiet', icon: 'bi bi-journals', ...words('none') }
  const uncovered = programs.value.filter((one) => one.uncovered).length
  if (uncovered) {
    return {
      key: 'uncovered',
      tone: 'held',
      icon: 'bi bi-exclamation-lg',
      title: counted(`${KEY}.head.uncovered`, uncovered),
      text: t(`${KEY}.head.uncoveredText`),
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
    label: t(`${KEY}.${key === 'all' ? 'figures' : 'states'}.${key}`),
    note: t(`${KEY}.figures.${key}Note`),
  })),
)
const said = computed(() =>
  reasons.value.map((reason) => ({ ...reason, label: t(`${KEY}.reasons.${reason.key}`) })),
)
</script>
