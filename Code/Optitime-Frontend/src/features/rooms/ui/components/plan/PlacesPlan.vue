<template>
  <PlanDesk
    ref="desk"
    :carrying="Boolean(carried)"
    :label="t(`${PAGE}.plan.label`)"
    @keydown.esc="plan.back()"
  >
    <LooseRooms v-if="site.loose.length" :rooms="site.loose" />

    <HouseInside v-if="house" :key="house.place.id" :house="house" />
    <template v-else>
      <PlacesLegend />
      <CampusPlot v-for="(plot, at) in site.plots" :key="plot.campus.id" :order="at" :plot="plot" />
      <PlanAdd
        v-if="can.campus.create.value && !drawsCampus"
        class="campus"
        :disabled="Boolean(moving)"
        :label="t(`${PAGE}.new.campus`)"
        @add="plan.drawCampus()"
      />
    </template>

    <PlanDock />
    <PlaceCarried v-if="carried" />
  </PlanDesk>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import PlanAdd from '@/components/plan/PlanAdd.vue'
import PlanDesk from '@/components/plan/PlanDesk.vue'
import { providePlan } from '@/features/rooms/model/composables/usePlan'
import CampusPlot from '@/features/rooms/ui/components/plan/CampusPlot.vue'
import PlanDock from '@/features/rooms/ui/components/plan/dock/PlanDock.vue'
import HouseInside from '@/features/rooms/ui/components/plan/HouseInside.vue'
import LooseRooms from '@/features/rooms/ui/components/plan/LooseRooms.vue'
import PlaceCarried from '@/features/rooms/ui/components/plan/PlaceCarried.vue'
import PlacesLegend from '@/features/rooms/ui/components/plan/PlacesLegend.vue'

/**
 * The whole place drawn: each campus a piece of ground with its buildings
 * standing on it, their floors over one another and a window for each room;
 * one gone into shows its floors and the rooms on each. What may be added
 * stands dashed where it would be, what is chosen is changed, moved or
 * deleted from the card at the foot, and narrowing fades what does not match
 * where it stands.
 */
const PAGE = 'pages.roomsManagement'

const { t } = useI18n()

const desk = ref(null)
const root = computed(() => desk.value?.$el ?? null)
const plan = providePlan(root)
const { can, site, house, carried, moving, editor } = plan

const drawsCampus = computed(
  () => editor.onPlan && editor.kind === 'campus' && editor.mode === 'create',
)

// Opened from a room's details, it is the room that is looked at.
onMounted(() =>
  root.value.querySelector('[data-room][aria-pressed="true"]')?.focus({ preventScroll: true }),
)
</script>

<style scoped>
.campus {
  min-block-size: var(--ot-emblem);
}
</style>
