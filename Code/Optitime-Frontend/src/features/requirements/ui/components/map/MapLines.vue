<template>
  <svg
    class="lines"
    :class="{ 'is-path': path }"
    :width="width"
    :height="height"
    :viewBox="`0 0 ${width} ${height}`"
    aria-hidden="true"
  >
    <!-- Every requirement, faint: what there is, not what is being read. -->
    <g v-if="!path" :key="stamp" class="lines__all">
      <g
        v-for="line in lines"
        :key="line.key"
        :class="{ 'is-back': line.back, 'is-soft': line.soft }"
      >
        <path :d="line.d" />
        <path class="lines__tip" :d="line.tip" />
      </g>
    </g>
    <!-- The ones of the course being read, drawn out from it. -->
    <g v-if="focus" :key="`${stamp} ${focus.id}`" class="lines__lit">
      <g
        v-for="line in lit"
        :key="line.key"
        :class="[`is-${line.side}`, { 'is-back': line.back, 'is-soft': line.soft }]"
        :style="{ '--i': line.far }"
      >
        <path class="lines__line" :pathLength="line.soft ? null : 1" :d="line.d" />
        <path class="lines__tip" :d="line.tip" />
      </g>
    </g>
  </svg>
</template>

<script setup>
import { computed } from 'vue'

/**
 * The lines of the map: all of them faint, and over them those of the course
 * under the hand or chosen, what it hangs on in one colour and what hangs on
 * it in another, drawn out from it a year at a time.
 */
const props = defineProps({
  /** What layOut gives. */
  lines: { type: Array, required: true },
  width: { type: Number, required: true },
  height: { type: Number, required: true },
  /** The course being read. */
  focus: { type: Object, default: null },
  /** The column it stands in, for how far each line is from it. */
  column: { type: Number, default: 0 },
  /** Only its own courses are on the map. */
  path: { type: Boolean, default: false },
  /** Another when the map is laid out anew: the lines are drawn again. */
  stamp: { type: String, required: true },
})

const lit = computed(() => {
  const { focus } = props
  const before = (id) => id === focus.id || focus.before.has(id)
  const after = (id) => id === focus.id || focus.after.has(id)
  const sideOf = (line) => {
    if (before(line.from) && before(line.to)) return 'before'
    return after(line.from) && after(line.to) ? 'after' : ''
  }
  return props.lines
    .map((line) => ({
      ...line,
      side: sideOf(line),
      far: Math.abs(line.column - props.column),
    }))
    .filter((line) => line.side)
})
</script>

<style scoped>
.lines {
  position: absolute;
  inset-block-start: 0;
  inset-inline-start: 0;
  overflow: visible;
  pointer-events: none;
}

/* Measured from the reading start, and Arabic reads from the right. */
html[dir='rtl'] .lines {
  transform: scaleX(-1);
}

.lines path {
  fill: none;
  stroke-linecap: round;
}

.lines__all {
  animation: ot-fade var(--ot-d-slow) var(--ot-ease) both;
  transition: opacity var(--ot-d-base) var(--ot-ease);
}

.lines__all {
  --ink: color-mix(in oklab, var(--ot-brand-600) 30%, var(--ot-surface));
}

.lines__all path:not(.lines__tip) {
  stroke: var(--ink);
  stroke-width: 1.25;
}

.lines__all:has(+ .lines__lit) {
  opacity: 0.35;
}

.lines__all .is-soft > path:not(.lines__tip) {
  stroke-dasharray: 3 4;
}

.lines__all .is-back {
  --ink: var(--ot-danger);
}

/* ---- The course being read ---- */

.lines__lit {
  --wait: 0ms;
}

/* The courses first go to their places. */
.lines.is-path .lines__lit {
  --wait: var(--ot-d-slow);
}

.lines__lit > g {
  --ink: var(--ot-brand-600);
  --at: calc(var(--wait) + var(--i) * 90ms);
}

.lines__lit > .is-after {
  --ink: var(--ot-seal);
}

.lines__lit > .is-back {
  --ink: var(--ot-danger);
}

.lines__line {
  stroke: var(--ink);
  stroke-width: 2;
  stroke-dasharray: 1;
  animation: lines-draw var(--ot-d-slow) var(--ot-ease-out) var(--at) both;
}

/* One studied together with the other is a broken line, which cannot be drawn out: it comes in. */
.lines__lit .is-soft > .lines__line {
  stroke-dasharray: 5 5;
  animation-name: ot-fade;
}

.lines .lines__tip {
  fill: var(--ink);
}

.lines__lit .lines__tip {
  animation: ot-fade var(--ot-d-fast) var(--ot-ease) calc(var(--at) + var(--ot-d-base)) both;
}

@keyframes lines-draw {
  from {
    stroke-dashoffset: 1;
  }
}

@media (prefers-reduced-motion: reduce) {
  .lines__line,
  .lines__lit .lines__tip {
    animation: none;
  }
}
</style>
