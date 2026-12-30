<template>
  <PlanLevel :facts="spreadOf(plan.within(floor.rooms))" :floor="floor" :name="name" :place="place">
    <PlanCells>
      <EquipmentCell v-for="room in floor.rooms" :key="room.id" :room="room" />
    </PlanCells>
  </PlanLevel>
</template>

<script setup>
import PlanCells from '@/components/plan/PlanCells.vue'
import PlanLevel from '@/components/plan/PlanLevel.vue'
import { useEquipmentPlan } from '@/features/equipment/model/composables/useEquipmentPlan'
import { useEquipmentWords } from '@/features/equipment/model/composables/useEquipmentWords'
import EquipmentCell from '@/features/equipment/ui/components/plan/EquipmentCell.vue'

/** A floor with its rooms along it, and how many devices are on it. */
defineProps({
  place: { type: Object, required: true },
  /** @type {import('vue').PropType<{ level: number | null, rooms: any[] }>} */
  floor: { type: Object, required: true },
  name: { type: String, required: true },
})

const { spreadOf } = useEquipmentWords()
const plan = useEquipmentPlan()
</script>
