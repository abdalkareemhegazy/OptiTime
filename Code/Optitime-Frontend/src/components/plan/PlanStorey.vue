<template>
  <span
    class="storey"
    :class="{ 'is-over': over === key }"
    :data-drop="key"
    :style="flight(place, floor.level)"
  >
    <slot />
    <PlanWindow
      v-for="room in floor.rooms"
      :key="room.id"
      :span="spanOf(room.capacity)"
      v-bind="windowOf(room)"
    />
  </span>
</template>

<script setup>
import { computed } from 'vue'
import PlanWindow from '@/components/plan/PlanWindow.vue'
import { floorKey, spanOf } from '@/lib/plan/building'
import { usePlanSurface } from '@/lib/plan/usePlanSurface'

/**
 * One floor of a building from outside: a window for each of its rooms, as
 * the page says each looks. What the hand carries may be dropped on it.
 */
const props = defineProps({
  place: { type: Object, required: true },
  /** @type {import('vue').PropType<{ level: number, rooms: any[] }>} */
  floor: { type: Object, required: true },
})
const { flight, over, windowOf } = usePlanSurface()
const key = computed(() => floorKey(props.place, props.floor.level))
</script>

<style scoped>
.storey {
  display: flex;
  align-items: center;
  gap: var(--win-gap);
  block-size: var(--storey);
  transition:
    background-color var(--ot-d-base) var(--ot-ease),
    box-shadow var(--ot-d-fast) var(--ot-ease);
}

.storey.is-over {
  box-shadow: inset 0 0 0 2px var(--ot-brand-600);
}
</style>
