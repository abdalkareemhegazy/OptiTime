<template>
  <div
    ref="paper"
    class="plan plan-inks ot-desk"
    :class="{ 'is-carrying': carrying, 'is-rising': rising }"
    role="group"
    tabindex="-1"
    :aria-label="label"
  >
    <slot />
  </div>
</template>

<script setup>
import { onMounted, ref } from 'vue'

/**
 * The paper a drawing is drawn on, with its inks: buildings on the ground of
 * their campus, or the one gone into, and a card at its foot. The page tells
 * the parts what is in each room through usePlanSurface.
 */
defineProps({
  label: { type: String, required: true },
  /** A thing is in the hand. */
  carrying: { type: Boolean, default: false },
})

/** The buildings are built as the drawing is first seen, and stand from then on. */
const rising = ref(true)
const paper = ref(null)
onMounted(async () => {
  await Promise.allSettled(paper.value.getAnimations({ subtree: true }).map((one) => one.finished))
  rising.value = false
})
</script>

<style>
/* The drawing's measures and inks, one each; what the hand carries over the page is drawn the same. */
.plan-inks {
  --plan-line: 2px;
  --plan-ink: color-mix(in srgb, var(--ot-brand-800) 62%, var(--ot-border-strong));
  --plan-earth: repeating-linear-gradient(
    135deg,
    color-mix(in srgb, var(--plan-ink) 45%, var(--ot-surface)) 0 1px,
    var(--ot-surface) 1px var(--ot-s-2)
  );
  --tone: var(--ot-brand-500);

  /* A room's ink says its state: one in order is glass, the rest say what they are. */
  :is(.win, .cell).is-lacking {
    --tone: var(--ot-danger);
  }

  :is(.win, .cell).is-aside {
    --tone: var(--ot-text-faint);
  }

  :is(.win, .cell).is-closed {
    --tone: var(--ot-warning);
  }

  :is(.win, .cell).is-done {
    --tone: var(--ot-success);
  }
}

.plan-inks.is-carrying,
.plan-inks.is-carrying * {
  cursor: grabbing;
  user-select: none;
}

/* Into a building and out of it, its walls and each of its floors go from the one drawing to the other. */
html[data-transition='plan'] {
  &::view-transition-group(plan-house),
  &::view-transition-group(.plan-floor) {
    animation-duration: var(--ot-d-stage);
    animation-timing-function: var(--ot-ease-drawer);
  }

  &::view-transition-old(.plan-floor),
  &::view-transition-new(.plan-floor) {
    animation-duration: var(--ot-d-slow);
  }
}
</style>

<style scoped>
.plan {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: var(--ot-s-5);
  padding: var(--ot-s-5);
  outline: none;
}

@container register (max-width: 560px) {
  .plan {
    padding: var(--ot-s-3);
  }
}
</style>
