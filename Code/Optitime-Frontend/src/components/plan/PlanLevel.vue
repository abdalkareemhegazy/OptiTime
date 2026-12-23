<template>
  <section
    class="floor"
    :class="{ 'is-target': target, 'is-over': over === key }"
    :aria-label="name"
    :data-drop="key"
    :style="flight(place, floor.level)"
  >
    <header class="floor__head">
      <h4 class="floor__name">{{ name }}</h4>
      <p class="floor__facts">{{ facts }}</p>
      <slot name="head" />
    </header>

    <slot />
  </section>
</template>

<script setup>
import { computed } from 'vue'
import { floorKey } from '@/lib/plan/building'
import { usePlanSurface } from '@/lib/plan/usePlanSurface'

/** A floor of the building gone into: what it is called and holds, and its rooms along it (PlanCells). */
const props = defineProps({
  place: { type: Object, required: true },
  /** The rooms whose floor was never said are on none. @type {import('vue').PropType<{ level: number | null, rooms: any[] }>} */
  floor: { type: Object, required: true },
  name: { type: String, required: true },
  facts: { type: String, default: '' },
  /** What is carried, or picked up, may be put on it. */
  target: { type: Boolean, default: false },
})

const { flight, over } = usePlanSurface()
const key = computed(() => floorKey(props.place, props.floor.level))
</script>

<style scoped>
.floor {
  display: grid;
  grid-template-columns: 7.5rem minmax(0, 1fr);
  gap: var(--ot-s-2) var(--ot-s-4);
  padding: var(--ot-s-3);
  border-block-end: 1px solid color-mix(in srgb, var(--plan-ink) 30%, transparent);
  transition:
    background-color var(--ot-d-base) var(--ot-ease),
    box-shadow var(--ot-d-fast) var(--ot-ease);
}

.floor__head {
  display: grid;
  align-content: center;
  justify-items: start;
  gap: var(--ot-s-half);
}

.floor__name {
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 700;
  line-height: var(--ot-lh-snug);
}

.floor__facts {
  margin: 0;
  font-size: var(--ot-t-xs);
  line-height: var(--ot-lh-snug);
  color: var(--ot-text-muted);
}

/* Where what is in the hand may go, and where it would go now. */
.floor.is-target {
  background: color-mix(in srgb, var(--ot-brand-50) 65%, transparent);
}

.floor.is-over {
  background: var(--ot-brand-50);
  box-shadow: inset 0 0 0 2px var(--ot-brand-600);
}

@container register (max-width: 640px) {
  .floor {
    grid-template-columns: minmax(0, 1fr);
  }

  .floor__head {
    display: flex;
    flex-wrap: wrap;
    align-items: baseline;
    gap: var(--ot-s-1) var(--ot-s-3);
  }
}
</style>
