<template>
  <PlanLegend :hint="hint" :label="t(`${KEY}.key`)" :marks="marks" :windows="windows" />
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import PlanLegend from '@/components/plan/PlanLegend.vue'
import { CATEGORIES, iconForCategory } from '@/features/equipment/lib/equipment'
import { roomKey } from '@/features/equipment/lib/equipmentSite'
import { useEquipmentPlan } from '@/features/equipment/model/composables/useEquipmentPlan'
import { useEquipment } from '@/features/equipment/model/composables/useEquipmentRegister'

/**
 * Over the drawing: what a press on it does, what a room's light says, and
 * the marks of what is in the building gone into.
 */
const KEY = 'pages.equipment.plan'
/** A room's lights, as the key shows them: how far each is filled, and in which ink. */
const LIGHTS = [
  { key: 'most', state: 'ready', use: 100 },
  { key: 'few', state: 'ready', use: 35 },
  { key: 'lacking', state: 'lacking' },
  { key: 'none', state: 'aside' },
]

const { t } = useI18n()
const { can, narrowed, visible } = useEquipment()
const { drags, house, held } = useEquipmentPlan()

const hint = computed(() => {
  if (narrowed.value) return t(`${KEY}.hint.${visible.value.length ? 'narrowed' : 'nothing'}`)
  const press = t(`${KEY}.hint.${house.value ? 'house' : 'site'}`)
  if (!house.value || !can.update.value) return press
  return `${press} ${t(`${KEY}.hint.${drags.value ? 'drags' : 'presses'}`)}`
})

const windows = computed(() =>
  LIGHTS.map(({ key, ...light }) => ({ ...light, label: t(`${KEY}.lights.${key}`) })),
)
const marks = computed(() => {
  const here = new Set(
    (house.value?.rooms ?? []).flatMap((room) =>
      held.value(roomKey(room.id)).kinds.map((kind) => kind.category),
    ),
  )
  return CATEGORIES.filter((category) => here.has(category)).map((category) => ({
    icon: iconForCategory(category),
    label: t(`pages.equipment.categories.${category}`),
  }))
})
</script>
