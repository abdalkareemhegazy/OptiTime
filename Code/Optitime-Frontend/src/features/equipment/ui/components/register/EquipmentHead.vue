<template>
  <RegisterHead :answer="answer">
    <template #line>
      <i class="bi bi-pc-display" aria-hidden="true"></i>
      <span>{{ t(`${KEY}.line`) }}</span>
    </template>
    <template #actions>
      <div class="ot-presses">
        <EquipmentGuide />
        <AppButton
          v-if="can.imports.value && can.create.value"
          icon="bi bi-file-earmark-arrow-up"
          tag="RouterLink"
          :to="{ name: 'import-center', query: { type: 'equipment' } }"
        >
          {{ t(`${KEY}.import`) }}
        </AppButton>
        <AppButton
          icon="bi bi-file-earmark-arrow-down"
          tag="RouterLink"
          :to="{ name: 'export-center', query: { type: 'equipment' } }"
        >
          {{ t(`${KEY}.export`) }}
        </AppButton>
        <AppButton
          v-if="shown.side === 'counts' && can.count.value"
          icon="bi bi-clipboard-plus"
          variant="primary"
          @click="emit('count')"
        >
          {{ t(`${KEY}.counts.begin.press`) }}
        </AppButton>
        <AppButton
          v-else-if="can.create.value"
          icon="bi bi-plus-lg"
          variant="primary"
          @click="emit('create')"
        >
          {{ t(`${KEY}.new`) }}
        </AppButton>
      </div>
    </template>

    <template v-if="found?.go && !isThere" #press>
      <div>
        <AppButton arrow size="small" variant="quiet" @click="found.go()">
          {{ t(`${KEY}.head.see.${found.key}`) }}
        </AppButton>
      </div>
    </template>

    <template v-if="store.initialized && units.length">
      <RegisterFigures
        :chosen="shown.side === 'counts' ? '' : shown.state || 'all'"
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
import { STATE_ICONS, STATE_INKS } from '@/features/equipment/lib/equipment'
import { useEquipment } from '@/features/equipment/model/composables/useEquipmentRegister'
import EquipmentGuide from '@/features/equipment/ui/components/register/EquipmentGuide.vue'
import { number } from '@/lib/formats'
import { useCounted } from '@/lib/useCounted'

/**
 * The head of the page: whether every unit is where it should be and works,
 * the gravest that is not first, and how many stand in each state. What left
 * service is on record only, so it is chosen among the filters and counted
 * beside the rest.
 */
const KEY = 'pages.equipment'
/** What needs somebody: the units to see, and how the list is narrowed to them. */
const GRAVE = [
  { key: 'missing', by: 'state', is: (unit) => unit.state === 'missing' },
  { key: 'overdue', by: 'reason', is: (unit) => unit.lacks.includes('overdue') },
  { key: 'unreported', by: 'reason', is: (unit) => unit.lacks.includes('unreported') },
]
const LOUD = ['down', 'missing']

const emit = defineEmits(['create', 'count'])
const { t } = useI18n()
const counted = useCounted()
const { store, can, units, inService, counts, shown, states, reasons, pick, turnTo, show } =
  useEquipment()

/** The whole answer, whatever is shown: the gravest first, then what is worth knowing. */
const found = computed(() => {
  if (!store.initialized) return null
  if (!units.value.length) return { key: 'none', tone: 'quiet', icon: 'bi bi-pc-display' }
  for (const { key, by, is } of GRAVE) {
    const count = inService.value.filter(is).length
    if (count)
      return { key, count, tone: 'held', icon: 'bi bi-exclamation-lg', by, go: see(key, by) }
  }
  const count = counts.value.find((one) => one.status === 'open')
  if (count) {
    return {
      key: 'counting',
      count: count.left,
      zero: true,
      words: { reference: count.reference },
      tone: 'quiet',
      icon: 'bi bi-clipboard-check',
      side: 'counts',
      go: () => {
        turnTo('counts')
        shown.at = count.id
      },
    }
  }
  const soon = inService.value.filter((unit) => unit.lacks.includes('warranty')).length
  if (soon) {
    const key = 'warranty'
    return {
      key,
      count: soon,
      tone: 'quiet',
      icon: 'bi bi-shield-exclamation',
      by: 'reason',
      go: see(key, 'reason'),
    }
  }
  return { key: 'ready', tone: 'ready', icon: 'bi bi-check-lg' }
})
const see = (key, by) => () => show('units', { [by]: key })

const answer = computed(() => {
  const one = found.value
  if (!one) return null
  const title = `${KEY}.head.${one.key}`
  return {
    ...one,
    title:
      one.count === undefined ? t(title) : counted(title, one.count, { zero: one.zero }, one.words),
    text: t(`${title}Text`, one.words ?? {}),
  }
})

/** What the answer speaks of is shown already. */
const isThere = computed(() => {
  const { key, by, side } = found.value
  return side ? shown.side === side : shown.side !== 'counts' && shown[by] === key
})

const figures = computed(() => {
  const told = states.value.filter(({ key }) => key !== 'retired')
  const retired = states.value.find(({ key }) => key === 'retired').count
  const all = told.reduce((sum, { count }) => sum + count, 0)
  return [{ key: 'all', count: all }, ...told].map(({ key, count }) => ({
    key,
    count,
    icon: STATE_ICONS[key] ?? 'bi bi-pc-display',
    tone: STATE_INKS[key],
    label: t(`${KEY}.${key === 'all' ? 'figures.all' : `states.${key}`}`),
    note:
      key === 'all' && retired
        ? t(`${KEY}.figures.retiredNote`, { count: number(retired) })
        : t(`${KEY}.figures.${key}Note`),
    loud: LOUD.includes(key) && count > 0,
  }))
})
const said = computed(() =>
  reasons.value.map((reason) => ({ ...reason, label: t(`${KEY}.reasons.${reason.key}`) })),
)
</script>
