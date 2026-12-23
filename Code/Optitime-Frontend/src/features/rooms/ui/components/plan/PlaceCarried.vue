<template>
  <PlanCarried :point="point" :where="where">
    <RoomCell
      v-if="view.kind === 'room'"
      held
      :style="{ inlineSize: `${carried.width}px` }"
      :view="view"
    />
    <span v-else class="plan-slip">
      <i :class="KIND_ICONS.building" aria-hidden="true"></i>{{ view.name }}
    </span>
  </PlanCarried>
</template>

<script setup>
import { computed } from 'vue'
import PlanCarried from '@/components/plan/PlanCarried.vue'
import { KIND_ICONS } from '@/features/rooms/lib/placeView'
import { usePlaces } from '@/features/rooms/model/composables/usePlacesRegister'
import { usePlan } from '@/features/rooms/model/composables/usePlan'
import { useRoomWords } from '@/features/rooms/model/composables/useRoomWords'
import RoomCell from '@/features/rooms/ui/components/plan/RoomCell.vue'

/** The room or the building in the hand, and the floor or the campus it would be put on. */
const { spot } = useRoomWords()
const { places, shown } = usePlaces()
const { carried, point, over } = usePlan()

const view = computed(() => carried.value.view)
const where = computed(() => {
  const [kind, id, level] = over.value.split(':')
  const place = places.value.find((one) => one.id === id)
  if (!place) return ''
  return kind === 'campus' ? place.name : spot(place, Number(level), shown.at)
})
</script>
