<template>
  <RegisterDock
    ref="dock"
    :about="about"
    :label="t(`pages.equipment.plan.dock.${part || 'chosen'}`)"
    :part="part"
  >
    <component :is="PARTS[part]" />
  </RegisterDock>
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import RegisterDock from '@/components/register/RegisterDock.vue'
import { useEquipmentPlan } from '@/features/equipment/model/composables/useEquipmentPlan'
import ChosenPlace from '@/features/equipment/ui/components/plan/dock/ChosenPlace.vue'
import MoveAsked from '@/features/equipment/ui/components/plan/dock/MoveAsked.vue'
import MoveUnderWay from '@/features/equipment/ui/components/plan/dock/MoveUnderWay.vue'

/**
 * The card at the foot of the drawing: what is in the place chosen and what
 * may be done to it, what is being moved, and how many of it go.
 */
const PARTS = { chosen: ChosenPlace, moving: MoveUnderWay, asked: MoveAsked }
const { t } = useI18n()
const { chosen, moving, asked } = useEquipmentPlan()

const part = computed(() => {
  if (asked.value) return 'asked'
  if (moving.value) return 'moving'
  return chosen.value ? 'chosen' : ''
})
/** What it speaks of on the drawing: the place pressed, or the one units are put down in. */
const about = computed(() => {
  if (part.value === 'chosen') return '[data-drop][aria-pressed="true"]'
  return part.value === 'asked' ? `[data-drop="${asked.value.to.key}"]` : ''
})

const dock = ref(null)
watch(
  () => chosen.value?.key,
  () => dock.value?.reveal(),
  { immediate: true, flush: 'post' },
)
</script>
