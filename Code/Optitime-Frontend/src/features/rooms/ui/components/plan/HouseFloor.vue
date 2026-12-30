<template>
  <PlanLevel :facts="facts" :floor="floor" :name="name" :place="place" :target="takes">
    <template v-if="removable" #head>
      <button
        type="button"
        class="ot-link less"
        :disabled="Boolean(desk.busy.value)"
        @click="emit('remove')"
      >
        {{ t(`${KEY}.removeFloor`) }}
      </button>
    </template>

    <PlanCells>
      <RoomCell v-for="room in floor.rooms" :key="room.id" :view="room" />
      <PlanAdd
        v-if="takes && plan.moving.value"
        key="here"
        tall
        :label="t(`${KEY}.move.here.room`)"
        :says="t(`${KEY}.move.to`, { place: name })"
        @add="plan.putDown(key)"
      />
      <PlanAdd
        v-else-if="adds"
        key="add"
        tall
        :disabled="Boolean(plan.moving.value)"
        :label="t('pages.roomsManagement.new.room')"
        :says="t(`${KEY}.addRoom`, { place: name })"
        @add="plan.drawRoom(place, floor.level)"
      />
    </PlanCells>
  </PlanLevel>
</template>

<script setup>
import { computed } from 'vue'
import PlanAdd from '@/components/plan/PlanAdd.vue'
import PlanCells from '@/components/plan/PlanCells.vue'
import PlanLevel from '@/components/plan/PlanLevel.vue'
import { usePlan } from '@/features/rooms/model/composables/usePlan'
import { useRoomWords } from '@/features/rooms/model/composables/useRoomWords'
import RoomCell from '@/features/rooms/ui/components/plan/RoomCell.vue'
import { factLine } from '@/lib/formats'
import { floorKey } from '@/lib/plan/building'

/**
 * A floor of the building gone into: what it is called and holds, its rooms
 * along it, and a place left dashed for another, or for the one being moved.
 */
const KEY = 'pages.roomsManagement.plan'

const props = defineProps({
  place: { type: Object, required: true },
  /** The rooms whose floor was never said are on none. @type {import('vue').PropType<{ level: number | null, rooms: any[] }>} */
  floor: { type: Object, required: true },
  /** Nothing is on it and nothing over it: it may be taken away. */
  removable: { type: Boolean, default: false },
})
const emit = defineEmits(['remove'])

const { t, counted, floor: floorWords } = useRoomWords()
const plan = usePlan()
const { can, desk, editor } = plan

const key = computed(() => floorKey(props.place, props.floor.level))
const name = computed(() => floorWords(props.floor.level) || t(`${KEY}.unsaid`))
const facts = computed(() => {
  const { rooms } = props.floor
  const seats = rooms.reduce((sum, room) => sum + room.capacity, 0)
  return factLine([
    counted('pages.roomsManagement.shown.rooms', rooms.length, { zero: true }),
    seats && counted('pages.roomsManagement.seats', seats),
  ])
})

const takes = computed(() => plan.takes(key.value))
/** Nothing new goes into a closed building, nor on a floor one is being drawn on already. */
const adds = computed(
  () =>
    can.room.create.value &&
    props.place.isOpen &&
    !props.place.drawn &&
    props.floor.level !== null &&
    !(editor.onPlan && props.floor.rooms.some((room) => room.drawn)),
)
</script>

<style scoped>
.less {
  font-size: var(--ot-t-xs);
}
</style>
