<template>
  <RegisterDock
    ref="dock"
    :about="part === 'moving' ? '' : ABOUT"
    :label="t(`${KEY}.${part || 'chosen'}`)"
    :part="part"
  >
    <component :is="PARTS[part]" />
  </RegisterDock>
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import RegisterDock from '@/components/register/RegisterDock.vue'
import { usePlan } from '@/features/rooms/model/composables/usePlan'
import ChosenRoom from '@/features/rooms/ui/components/plan/dock/ChosenRoom.vue'
import DrawnWords from '@/features/rooms/ui/components/plan/dock/DrawnWords.vue'
import MoveUnderWay from '@/features/rooms/ui/components/plan/dock/MoveUnderWay.vue'

/**
 * The card at the foot of the drawing: the room chosen and what may be done
 * to it, the words of what is being drawn, or what is being moved.
 */
const KEY = 'pages.roomsManagement.plan.dock'
const PARTS = { chosen: ChosenRoom, drawn: DrawnWords, moving: MoveUnderWay }
/** On the drawing: what is being drawn, or the room pressed. */
const ABOUT = '.is-drawn, [aria-pressed="true"]'

const { t } = useI18n()
const { moving, editor, chosen } = usePlan()

const part = computed(() => {
  if (moving.value) return 'moving'
  if (editor.onPlan) return 'drawn'
  return chosen.value ? 'chosen' : ''
})

const dock = ref(null)
watch([() => chosen.value?.id, () => chosen.value?.floor], () => dock.value?.reveal(), {
  immediate: true,
  flush: 'post',
})
</script>
