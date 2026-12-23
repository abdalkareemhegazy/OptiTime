<template>
  <PlanCell
    :id="view.id"
    :chosen="chosen"
    :door="doorOf(view.code, building)"
    :drawn="view.drawn"
    :faint="plan.isFaint(view)"
    :lifted="lifted"
    :said="said"
    :span="spanOf(view.capacity)"
    :state="view.state"
    :use="usedOf(view)"
    @click="plan.choose(view)"
    @keydown.delete="plan.can.room.delete.value && plan.desk.askDelete(view)"
    @pointerdown="plan.carry($event, view)"
  >
    <template #mark><i :class="view.icon" aria-hidden="true"></i></template>
    {{ seats(view) }}
  </PlanCell>
</template>

<script setup>
import { computed } from 'vue'
import PlanCell from '@/components/plan/PlanCell.vue'
import { keyOf } from '@/features/rooms/lib/placesRegister'
import { usePlaces } from '@/features/rooms/model/composables/usePlacesRegister'
import { usedOf, usePlan } from '@/features/rooms/model/composables/usePlan'
import { useRoomWords } from '@/features/rooms/model/composables/useRoomWords'
import { factLine } from '@/lib/formats'
import { doorOf, spanOf } from '@/lib/plan/building'

/**
 * A room on its floor: the mark of its kind and its seats, filled from the
 * floor up as far as its week is busy. Pressed it is chosen; carried, it goes
 * to another floor.
 */
const props = defineProps({
  view: { type: Object, required: true },
  /** The one the hand has: what is left in its place is the one that is lifted. */
  held: { type: Boolean, default: false },
})

const { t, seats, week } = useRoomWords()
const { shown } = usePlaces()
const plan = usePlan()

/** The building it stands in: one being drawn does not say. */
const building = computed(() => props.view.building?.code ?? plan.house.value?.place.code ?? '')
const chosen = computed(
  () => plan.chosen.value?.id === props.view.id || shown.open === keyOf(props.view),
)
const lifted = computed(
  () => !props.held && [plan.carried.value?.view.id, plan.moving.value?.id].includes(props.view.id),
)
const said = computed(() =>
  factLine([
    props.view.code,
    props.view.name,
    props.view.drawn
      ? ''
      : t(`pages.roomsManagement.badge.room.${props.view.closedBy || props.view.state}`),
    seats(props.view),
    props.view.use && week(props.view),
  ]),
)
</script>
