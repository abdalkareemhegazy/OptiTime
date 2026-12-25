<template>
  <svg
    class="lines"
    :width="width"
    :height="height"
    :viewBox="`0 0 ${width} ${height}`"
    aria-hidden="true"
  >
    <g
      v-for="line in lines"
      :key="line.key"
      class="line"
      :class="[
        `is-${line.pen}`,
        {
          'is-chosen': chosen === line.key,
          'is-wrong': line.wrong,
          'is-drawn': line.isNew,
          'is-faint': line.faint,
        },
      ]"
      @click="emit('choose', line.key)"
    >
      <path class="line__hold" :d="line.d" />
      <path class="line__ink" :pathLength="line.pen === 'with' ? null : 1" :d="line.d" />
      <path v-if="line.pen === 'equals'" class="line__core" :d="line.d" />
      <path v-if="line.tip" class="line__tip" :d="line.tip" />
    </g>
  </svg>
</template>

<script setup>
/**
 * The lines on the board, each in the ink of what it says: passed before, a
 * broken one for studied with, a double one for counting for each other.
 * Each is wide enough to be taken hold of, and pressed opens its card.
 */
defineProps({
  /** @type {Array<{ key: string, pen: string, d: string, tip: string, wrong: boolean, isNew: boolean, faint: boolean }>} */
  lines: { type: Array, required: true },
  width: { type: Number, required: true },
  height: { type: Number, required: true },
  chosen: { type: String, default: '' },
})
const emit = defineEmits(['choose'])
</script>

<style scoped>
.lines {
  position: absolute;
  inset-block-start: 0;
  inset-inline-start: 0;
  overflow: visible;
  pointer-events: none;
}

html[dir='rtl'] .lines {
  transform: scaleX(-1);
}

.line {
  --ink: var(--pen-needs);

  cursor: pointer;
  transition: opacity var(--ot-d-base) var(--ot-ease);
}

.line.is-with {
  --ink: var(--pen-with);
}

.line.is-equals {
  --ink: var(--pen-equals);
}

.line.is-wrong {
  --ink: var(--ot-danger);
}

.line path {
  fill: none;
  stroke-linecap: round;
}

.line.is-faint {
  opacity: 0.22;
}

.line .line__hold {
  stroke: transparent;
  stroke-width: 16;
  pointer-events: stroke;
}

.line__ink {
  stroke: color-mix(in oklab, var(--ink) 62%, var(--ot-surface));
  stroke-width: 1.75;
  transition:
    stroke var(--ot-d-fast) var(--ot-ease),
    stroke-width var(--ot-d-fast) var(--ot-ease);
}

.line .line__tip {
  fill: color-mix(in oklab, var(--ink) 62%, var(--ot-surface));
  transition: fill var(--ot-d-fast) var(--ot-ease);
}

.line.is-with .line__ink {
  stroke-dasharray: 5 5;
}

/* Two lines side by side: the paper shows between them. */
.line.is-equals .line__ink {
  stroke-width: 5;
}

.line__core {
  stroke: var(--ot-bg);
  stroke-width: 2;
}

/* Just drawn, it runs out of its course. */
.line.is-drawn:not(.is-with) .line__ink {
  stroke-dasharray: 1;
  animation: line-draw var(--ot-d-slow) var(--ot-ease-out) both;
}

.line:is(.is-chosen, :hover) .line__ink {
  stroke: var(--ink);
  stroke-width: 3;
}

.line.is-equals:is(.is-chosen, :hover) .line__ink {
  stroke-width: 7;
}

.line:is(.is-chosen, :hover) .line__tip {
  fill: var(--ink);
}

.line.is-chosen .line__hold {
  stroke: color-mix(in oklab, var(--ink) 16%, transparent);
}

@keyframes line-draw {
  from {
    stroke-dashoffset: 1;
  }
}

@media (prefers-reduced-motion: reduce) {
  .line.is-drawn .line__ink {
    animation: none;
  }
}
</style>
