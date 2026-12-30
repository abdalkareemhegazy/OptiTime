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

    <PlanTitle :code="place.code" :facts="facts" icon="bi bi-buildings" :name="place.name">
      <AppButton
        icon="bi bi-list-ul"
        size="small"
        variant="ghost"
        @click="show('units', { branch: place.id })"
      >
        {{ t(`${KEY}.list`) }}
      </AppButton>
      <AppButton
        v-if="can.count.value"
        icon="bi bi-clipboard-check"
        size="small"
        variant="ghost"
        @click="desk.startCount({ scope: 'building', building_id: place.id })"
      >
        {{ t(`${KEY}.count`) }}
      </AppButton>
    </PlanTitle>
    <EquipmentLegend />

    <PlanWalls :floors="floors" :place="place" :unsaid="unsaid">
      <template #floor="{ floor }">
        <EquipmentFloor
          :floor="floor"
          :name="floorName(floor.level) || t(`${KEY}.unsaid`)"
          :place="place"
        />
      </template>
    </PlanWalls>
  </section>
</template>

<script setup>
import { computed } from 'vue'
import AppButton from '@/components/common/AppButton.vue'
import PlanTitle from '@/components/plan/PlanTitle.vue'
import PlanWalls from '@/components/plan/PlanWalls.vue'
import { useEquipmentDesk } from '@/features/equipment/model/composables/useEquipmentDesk'
import { useEquipmentPlan } from '@/features/equipment/model/composables/useEquipmentPlan'
import { useEquipment } from '@/features/equipment/model/composables/useEquipmentRegister'
import { useEquipmentWords } from '@/features/equipment/model/composables/useEquipmentWords'
import EquipmentFloor from '@/features/equipment/ui/components/plan/EquipmentFloor.vue'
import EquipmentLegend from '@/features/equipment/ui/components/plan/EquipmentLegend.vue'
import { factLine } from '@/lib/formats'
import { floorsOf } from '@/lib/plan/building'

/**
 * A building gone into: its rooms along its floors, each with how many
 * devices are in it and the marks of what they are; from here to its units
 * one by one, and to a stock-take of it.
 */
const KEY = 'pages.equipment.plan'

const props = defineProps({
  /** @type {import('vue').PropType<{ place: any, campus: any, storeys: number, rooms: any[] }>} */
  house: { type: Object, required: true },
})

const { t, floor: floorName, spreadOf } = useEquipmentWords()
const { can, show } = useEquipment()
const desk = useEquipmentDesk()
const plan = useEquipmentPlan()

const place = computed(() => props.house.place)
const floors = computed(() => floorsOf(props.house.storeys, props.house.rooms))
const unsaid = computed(() => props.house.rooms.filter((room) => room.floor === null))
const facts = computed(() =>
  factLine([props.house.campus.name, spreadOf(plan.within(props.house.rooms))]),
)
</script>

<style scoped>
.house {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: var(--ot-s-3);
}
</style>
