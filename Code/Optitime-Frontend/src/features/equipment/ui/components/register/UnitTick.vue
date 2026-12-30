<template>
  <label class="ot-tick">
    <input
      type="checkbox"
      :aria-label="label"
      :checked="some === units.length && some > 0"
      :indeterminate.prop="some > 0 && some < units.length"
      @change="set(units, $event.target.checked)"
    />
  </label>
</template>

<script setup>
import { computed } from 'vue'
import { usePickedUnits } from '@/features/equipment/model/composables/usePickedUnits'

/** The box that ticks a unit, or all of some at once. */
const props = defineProps({
  units: { type: Array, required: true },
  label: { type: String, required: true },
})
const { ids, set } = usePickedUnits()
const some = computed(() => props.units.filter((unit) => ids.value.has(unit.id)).length)
</script>
