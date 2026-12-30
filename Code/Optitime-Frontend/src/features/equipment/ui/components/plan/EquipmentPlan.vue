<template>
  <PlanDesk
    ref="desk"
    class="stood"
    :carrying="Boolean(carried)"
    :label="t(`${KEY}.label`)"
    @keydown.esc="plan.back()"
  >
    <EquipmentHouse v-if="house" :key="house.place.id" :house="house" />
    <template v-else>
      <EquipmentLegend />
      <StoreRacks />
      <PlanPlot
        v-for="(plot, at) in site.plots"
        :key="plot.campus.id"
        :deep="depthOf(roomsOn(plot))"
        :label="plot.campus.name"
      >
        <template #title>
          <PlanTitle
            :code="plot.campus.code"
            :facts="devices(within(roomsOn(plot)).units)"
            icon="bi bi-geo-alt"
            :name="plot.campus.name"
          />
        </template>
        <EquipmentFront
          v-for="(one, order) in plot.houses"
          :key="one.place.id"
          :house="one"
          :style="{ '--order': at * 2 + order }"
        />
      </PlanPlot>
      <section v-if="site.loose.length" class="stood__loose">
        <EquipmentFloor
          :floor="{ level: null, rooms: site.loose }"
          :name="t('pages.equipment.noBuilding')"
          :place="{ id: NO_BUILDING }"
        />
      </section>
    </template>

    <EquipmentDock />
    <PlanCarried v-if="carried" :point="point" :where="placeOf(over)?.name">
      <span class="plan-slip">
        <i :class="carried.view.units[0].icon" aria-hidden="true"></i>
        {{ batchName(carried.view) }}
      </span>
    </PlanCarried>
  </PlanDesk>
</template>

<script setup>
import { computed, ref } from 'vue'
import PlanCarried from '@/components/plan/PlanCarried.vue'
import PlanDesk from '@/components/plan/PlanDesk.vue'
import PlanPlot from '@/components/plan/PlanPlot.vue'
import PlanTitle from '@/components/plan/PlanTitle.vue'
import { NO_BUILDING } from '@/features/equipment/lib/unitView'
import { provideEquipmentPlan } from '@/features/equipment/model/composables/useEquipmentPlan'
import { useEquipmentWords } from '@/features/equipment/model/composables/useEquipmentWords'
import EquipmentDock from '@/features/equipment/ui/components/plan/dock/EquipmentDock.vue'
import EquipmentFloor from '@/features/equipment/ui/components/plan/EquipmentFloor.vue'
import EquipmentFront from '@/features/equipment/ui/components/plan/EquipmentFront.vue'
import EquipmentHouse from '@/features/equipment/ui/components/plan/EquipmentHouse.vue'
import EquipmentLegend from '@/features/equipment/ui/components/plan/EquipmentLegend.vue'
import StoreRacks from '@/features/equipment/ui/components/plan/StoreRacks.vue'
import { depthOf } from '@/lib/plan/building'

/**
 * The equipment drawn where it stands, on the same buildings as the rooms
 * page draws: a room is lit by how much is in it, and red when something
 * there does not work or is missing; what is in no room stands on the shelves
 * of its store. A place pressed says what is in it, and what is in it is
 * moved from there by the hand, or with two presses.
 */
const KEY = 'pages.equipment.plan'

const { t, devices, batchName } = useEquipmentWords()

const desk = ref(null)
const plan = provideEquipmentPlan(computed(() => desk.value?.$el ?? null))
const { site, house, carried, point, over, placeOf, within } = plan
const roomsOn = (plot) => plot.houses.flatMap((one) => one.rooms)
</script>

<style scoped>
.stood__loose {
  border: 1px dashed var(--ot-border-control);
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface);
}

.stood__loose > :deep(.floor) {
  border-block-end: 0;
}

/* While something is in the hand, the rooms under the card may be reached. */
.stood :deep(.dock) {
  transition: opacity var(--ot-d-base) var(--ot-ease);
}

.stood.is-carrying :deep(.dock) {
  opacity: 0.35;
  pointer-events: none;
}
</style>
