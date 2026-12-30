<template>
  <PlanPlot
    :data-drop="key"
    :deep="depthOf(plot.houses.flatMap((house) => house.rooms))"
    :drawn="campus.drawn"
    :label="campus.name"
    :over="plan.over.value === key"
    :shut="!campus.isOpen"
    :target="takes"
  >
    <template #title>
      <PlaceTitle :view="campus">
        <PlanAdd
          v-if="takes && plan.moving.value"
          class="here"
          :label="t(`${KEY}.move.here.building`)"
          :says="t(`${KEY}.move.to`, { place: campus.name })"
          @add="plan.putDown(key)"
        />
      </PlaceTitle>
    </template>

    <HouseFront
      v-for="(house, at) in plot.houses"
      :key="house.place.id"
      :house="house"
      :style="{ '--order': order * 2 + at }"
    />
    <span v-if="!plot.houses.length && !adds" class="plan-ground"></span>

    <template v-if="adds" #free>
      <PlanAdd
        tall
        :disabled="Boolean(plan.moving.value)"
        :label="t(`${PAGE}.new.building`)"
        :says="t(`${KEY}.addBuilding`, { name: campus.name })"
        @add="plan.drawBuilding(campus)"
      />
    </template>
  </PlanPlot>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import PlanAdd from '@/components/plan/PlanAdd.vue'
import PlanPlot from '@/components/plan/PlanPlot.vue'
import { usePlan } from '@/features/rooms/model/composables/usePlan'
import { campusKey } from '@/features/rooms/model/composables/usePlanMoves'
import HouseFront from '@/features/rooms/ui/components/plan/HouseFront.vue'
import PlaceTitle from '@/features/rooms/ui/components/plan/PlaceTitle.vue'
import { depthOf } from '@/lib/plan/building'

/**
 * A campus: its name and what may be done to it, and its buildings side by
 * side on its ground, with a place left dashed for another.
 */
const PAGE = 'pages.roomsManagement'
const KEY = `${PAGE}.plan`

const props = defineProps({
  /** @type {import('vue').PropType<{ campus: any, houses: any[] }>} */
  plot: { type: Object, required: true },
  /** Its place among the campuses: they are built one after another. */
  order: { type: Number, default: 0 },
})

const { t } = useI18n()
const plan = usePlan()
const { can, editor } = plan

const campus = computed(() => props.plot.campus)
const key = computed(() => campusKey(campus.value))

/** Nothing new is built on a closed campus, nor where one is being drawn already. */
const adds = computed(
  () =>
    can.building.create.value &&
    campus.value.isOpen &&
    !campus.value.drawn &&
    !(editor.onPlan && editor.mode === 'create' && editor.draft.campus_id === campus.value.id),
)

/** A building in the hand, or picked up, may be put here. */
const takes = computed(() => plan.takes(key.value))
</script>

<style scoped>
.here {
  inline-size: auto;
  padding-inline: var(--ot-s-4);
}
</style>
