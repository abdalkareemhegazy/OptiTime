<template>
  <div class="walls" :class="{ 'is-shut': !place.isOpen }" :style="flight(place)">
    <slot name="roof" />
    <TransitionGroup class="walls__floors" name="ot-fold" tag="div">
      <div v-for="floor in above" :key="floor.level" class="ot-fold">
        <slot name="floor" :floor="floor" />
      </div>
    </TransitionGroup>

    <div class="walls__earth">
      <TransitionGroup class="walls__cellar" name="ot-fold" tag="div">
        <div v-for="floor in below" :key="floor.level" class="ot-fold">
          <slot name="floor" :floor="floor" />
        </div>
      </TransitionGroup>
      <slot name="earth" />
    </div>
  </div>

  <!-- Rooms whose floor nobody said stand apart, until they are put on one. -->
  <div v-if="unsaid.length" class="walls__unsaid">
    <slot name="floor" :floor="{ level: null, rooms: unsaid }" />
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { usePlanSurface } from '@/lib/plan/usePlanSurface'

/**
 * A building gone into: its floors (the `floor` slot, PlanLevel) from the
 * roof down to the ground, and what is under the ground. What may be built
 * over the roof or dug in the earth is the page's own.
 */
const props = defineProps({
  place: { type: Object, required: true },
  /** From the roof down, as `floorsOf` gives them. */
  floors: { type: Array, required: true },
  /** The rooms on no floor. */
  unsaid: { type: Array, default: () => [] },
})

const { flight } = usePlanSurface()

const above = computed(() => props.floors.filter((floor) => floor.level >= 0))
const below = computed(() => props.floors.filter((floor) => floor.level < 0))
</script>

<style scoped>
.walls {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
}

.walls__floors {
  border: var(--plan-line) solid var(--plan-ink);
  border-block-end: 0;
  background: var(--ot-surface);
}

.walls.is-shut > .walls__floors {
  background: var(--ot-surface-3);
}

.walls__floors > :last-child > :deep(.floor),
.walls__unsaid > :deep(.floor) {
  border-block-end: 0;
}

/* The ground, and what is dug under it. */
.walls__earth {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: var(--ot-s-2);
  padding: 0 var(--ot-s-4) var(--ot-s-3);
  border-block-start: var(--ot-rule) solid var(--plan-ink);
  background: var(--plan-earth);
}

.walls__cellar:not(:empty) {
  border: var(--plan-line) solid var(--plan-ink);
  border-block-start: 0;
  background: var(--ot-surface-2);
}

.walls__unsaid {
  border: 1px dashed var(--ot-border-control);
  border-radius: var(--ot-r-sm);
  background: var(--ot-surface);
}

@container register (max-width: 560px) {
  .walls__earth {
    padding-inline: var(--ot-s-2);
  }
}
</style>
