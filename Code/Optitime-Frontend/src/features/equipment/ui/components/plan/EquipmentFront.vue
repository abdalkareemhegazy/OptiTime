<template>
  <PlanFront
    :facts="facts"
    :faint="narrowed && !here.units"
    :floors="floorsOf(house.storeys, house.rooms)"
    :matches="matches"
    :place="house.place"
    :said="factLine([t(`${KEY}.enter`, { name: house.place.name }), facts, matches])"
    @click="plan.go(house.place.id)"
  />
</template>

<script setup>
import { computed } from 'vue'
import PlanFront from '@/components/plan/PlanFront.vue'
import { useEquipmentPlan } from '@/features/equipment/model/composables/useEquipmentPlan'
import { useEquipment } from '@/features/equipment/model/composables/useEquipmentRegister'
import { useEquipmentWords } from '@/features/equipment/model/composables/useEquipmentWords'
import { factLine } from '@/lib/formats'
import { floorsOf } from '@/lib/plan/building'

/** A building from its campus, its windows lit by what is in them. Pressed, it is gone into. */
const KEY = 'pages.equipment.plan'

const props = defineProps({
  /** @type {import('vue').PropType<{ place: any, storeys: number, rooms: any[] }>} */
  house: { type: Object, required: true },
})

const { t, counted, devices } = useEquipmentWords()
const { narrowed } = useEquipment()
const plan = useEquipmentPlan()

const here = computed(() => plan.within(props.house.rooms))
const facts = computed(() => devices(plan.within(props.house.rooms, plan.all).units))
const matches = computed(() =>
  narrowed.value ? counted(`${KEY}.matches`, here.value.units, { zero: true }) : '',
)
</script>
