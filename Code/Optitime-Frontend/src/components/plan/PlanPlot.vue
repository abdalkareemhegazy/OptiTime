<template>
  <section
    class="plot"
    :class="{ 'is-drawn': drawn, 'is-shut': shut, 'is-target': target, 'is-over': over }"
    :style="{ '--deep': deep }"
    :aria-label="label"
  >
    <slot name="title" />

    <div class="plot__ground">
      <slot />
      <div v-if="$slots.free" class="plot__free">
        <slot name="free" />
        <span class="plot__earth plan-ground"></span>
      </div>
    </div>
  </section>
</template>

<script setup>
/**
 * A piece of ground: its title over it, and its buildings (PlanFront) side
 * by side on one line of earth, with a place left free for another where the
 * page has one.
 */
defineProps({
  label: { type: String, required: true },
  /** How many floors the deepest of its buildings is dug: they all stand on one ground. */
  deep: { type: Number, default: 0 },
  drawn: { type: Boolean, default: false },
  shut: { type: Boolean, default: false },
  /** What is carried, or picked up, may be put here; and would be, let go of now. */
  target: { type: Boolean, default: false },
  over: { type: Boolean, default: false },
})
</script>

<style scoped>
.plot {
  --plate: 5rem;

  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: var(--ot-s-5);
  padding: var(--ot-s-4);
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-lg);
  background: color-mix(in srgb, var(--ot-surface) 72%, transparent);
  transition:
    border-color var(--ot-d-base) var(--ot-ease),
    background-color var(--ot-d-base) var(--ot-ease),
    box-shadow var(--ot-d-base) var(--ot-ease);
}

.plot.is-shut {
  border-style: dashed;
}

.plot.is-drawn {
  border: 1px dashed var(--ot-brand-600);
  background: color-mix(in srgb, var(--ot-brand-50) 60%, transparent);
  animation: ot-rise var(--ot-d-stage) var(--ot-ease-out) both;
}

.plot.is-target {
  border: 1px dashed var(--ot-brand-600);
}

.plot.is-over {
  border-style: solid;
  background: var(--ot-brand-50);
  box-shadow: inset 0 0 0 1px var(--ot-brand-600);
}

/* Every building of a line stands on the same ground, whatever its height, and the ground runs the whole line. */
.plot__ground {
  position: relative;
  isolation: isolate;
  display: flex;
  flex-wrap: wrap;
  align-items: flex-end;
  row-gap: var(--ot-s-4);
}

.plot__ground > :deep(*) {
  flex: 1 0 auto;
}

.plot__free {
  display: grid;
  justify-items: center;
}

.plot__free > :deep(.add) {
  inline-size: 8.5rem;
  block-size: 6.5rem;
  margin-inline: var(--ot-s-2);
  border-end-start-radius: 0;
  border-end-end-radius: 0;
  border-block-end: 0;
}

.plot__earth {
  margin-block-end: var(--plate);
}

/*
 * As deep as the deepest of its buildings. Each thing on it draws the ground
 * of its whole line, in the same place as the others do: so it has no seams.
 */
.plot__ground :deep(.plan-ground) {
  display: grid;
  align-content: start;
  justify-items: center;
  inline-size: 100%;
  block-size: calc(var(--ot-s-2) + var(--deep) * 1.25rem);
}

.plot__ground :deep(.plan-ground)::before {
  content: '';
  position: absolute;
  inset-inline: 0;
  z-index: -1;
  block-size: inherit;
  border-block-start: var(--ot-rule) solid var(--plan-ink);
  background: var(--plan-earth);
}

@container register (max-width: 560px) {
  .plot {
    padding: var(--ot-s-3);
  }
}

/* One on a line: no other ground to stand level with. */
@container register (max-width: 400px) {
  .plot {
    --plate: auto;
  }

  .plot__ground > :deep(*) {
    flex-basis: 100%;
  }
}
</style>
