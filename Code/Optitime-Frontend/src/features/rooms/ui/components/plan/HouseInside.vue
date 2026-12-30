<template>
  <section class="house" :aria-label="place.name">
    <div>
      <AppButton
        data-back
        icon="bi bi-arrow-right ot-btn__back"
        size="small"
        variant="quiet"
        @click="plan.go('')"
      >
        {{ t(`${KEY}.back`) }}
      </AppButton>
    </div>
    <PlaceTitle :view="place" />
    <PlacesLegend />

    <PlanWalls :floors="floors" :place="place" :unsaid="unsaid">
      <template #roof>
        <PlanAdd
          v-if="grows"
          class="house__roof"
          :disabled="Boolean(desk.busy.value)"
          :label="t(`${KEY}.addFloor`)"
          :says="t(`${KEY}.addFloorTo`, { name: place.name })"
          @add="desk.setFloors(place, floors[0].level + 2)"
        />
      </template>
      <template #floor="{ floor }">
        <HouseFloor
          :floor="floor"
          :place="place"
          :removable="removable(floor)"
          @remove="floor.level < 0 ? (dug -= 1) : desk.setFloors(place, floor.level)"
        />
      </template>
      <template #earth>
        <PlanAdd
          v-if="digs"
          class="house__dig"
          :label="t(`${KEY}.addCellar`)"
          :says="t(`${KEY}.addCellarTo`, { name: place.name })"
          @add="dug = 1 - lowest"
        />
        <p v-if="dug" class="house__note">{{ t(`${KEY}.cellarHint`) }}</p>
      </template>
    </PlanWalls>
  </section>
</template>

<script setup>
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import PlanAdd from '@/components/plan/PlanAdd.vue'
import PlanWalls from '@/components/plan/PlanWalls.vue'
import { MIN_FLOOR } from '@/features/rooms/lib/roomDirectory'
import { usePlan } from '@/features/rooms/model/composables/usePlan'
import HouseFloor from '@/features/rooms/ui/components/plan/HouseFloor.vue'
import PlacesLegend from '@/features/rooms/ui/components/plan/PlacesLegend.vue'
import PlaceTitle from '@/features/rooms/ui/components/plan/PlaceTitle.vue'
import { floorsOf } from '@/lib/plan/building'

/**
 * A building gone into: its floors from the roof down to the ground, and what
 * is under the ground. Another floor is added over the roof and an empty one
 * taken away from under it; a cellar is dug, and stays once a room is in it.
 */
const KEY = 'pages.roomsManagement.plan'

const props = defineProps({
  /** @type {import('vue').PropType<{ place: any, rooms: any[] }>} */
  house: { type: Object, required: true },
})

const { t } = useI18n()
const plan = usePlan()
const { can, desk, editor } = plan

const place = computed(() => props.house.place)
/** How far down is dug though nothing is there yet. */
const dug = ref(0)
const floors = computed(() => floorsOf(place.value.row.floors_count, props.house.rooms, dug.value))
const lowest = computed(() => floors.value.at(-1).level)
const unsaid = computed(() => props.house.rooms.filter((room) => room.floor === null))

const grows = computed(() => can.building.update.value && place.value.isOpen && !editor.onPlan)
/** A cellar is only its rooms', so it is dug by those who may add one. */
const digs = computed(
  () =>
    (can.room.create.value || can.room.update.value) &&
    place.value.isOpen &&
    lowest.value > MIN_FLOOR,
)

/** An empty floor at the top, or the last one dug. */
function removable({ level, rooms }) {
  if (rooms.length || !level) return false
  return level < 0 ? level === lowest.value : grows.value && level === floors.value[0].level
}
</script>

<style scoped>
.house {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: var(--ot-s-3);
}

/* The floor not built yet, a little in from the walls it would stand on. */
.house__roof {
  inline-size: calc(100% - var(--ot-s-8));
  margin-inline: auto;
  border-block-end: 0;
  border-end-start-radius: 0;
  border-end-end-radius: 0;
}

.house__dig {
  inline-size: fit-content;
  margin-block-start: var(--ot-s-2);
  padding-inline: var(--ot-s-4);
  background: var(--ot-surface);
}

.house__note {
  justify-self: start;
  margin: 0;
  padding-inline: var(--ot-s-2);
  background: var(--ot-surface);
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}
</style>
