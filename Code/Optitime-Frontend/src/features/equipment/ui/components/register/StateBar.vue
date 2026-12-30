<template>
  <ShareBar class="states" :parts="parts" />
</template>

<script setup>
import { computed } from 'vue'
import { STATES, STATE_INKS } from '@/features/equipment/lib/equipment'
import ShareBar from '@/features/equipment/ui/components/ShareBar.vue'

/** How a kind's units are shared among the states. */
const props = defineProps({
  /** @type {import('vue').PropType<Record<string, number>>} */
  states: { type: Object, required: true },
})

const parts = computed(() =>
  STATES.map((key) => ({ key, count: props.states[key], ink: STATE_INKS[key] })),
)
</script>

<style scoped>
.states {
  max-inline-size: 11rem;
}
</style>
