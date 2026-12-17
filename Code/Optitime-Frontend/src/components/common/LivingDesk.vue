<template>
  <div ref="desk" class="desk" aria-hidden="true">
    <span class="desk__light is-blue"></span>
    <span class="desk__light is-green"></span>
    <span class="desk__light is-gold"></span>
    <span class="desk__paper"></span>
    <span
      v-for="(lecture, index) in LECTURES"
      :key="index"
      class="desk__lecture"
      :class="{ 'is-wide': lecture.wide }"
      :style="placeOf(lecture)"
    ></span>
    <span ref="trail" class="desk__trail"></span>
  </div>
</template>

<script setup>
import { reactive, ref } from 'vue'
import { useDeskTrail } from '@/lib/motion/useDeskTrail'

/**
 * The desk behind a page that stands alone: squared paper with lectures going
 * from hour to hour on it, looking for their place, and squares that light up
 * under the hand. Everything moves on the compositor, so it stays smooth while
 * the page behind it loads.
 */

/**
 * Where each starts (shares of the width and height), how far it goes in
 * squares, and its colour. They keep to the top, the foot and the gap between
 * the two halves of a wide page, away from what is read.
 */
const LECTURES = [
  { x: 0.14, y: 0, span: 2, across: 3, down: 1, tint: 'cyan', lasts: 24 },
  { x: 0.5, y: 0, span: 3, across: -2, down: 1, tint: 'brand-400', lasts: 29 },
  { x: 0.8, y: 0, span: 2, across: -2, down: 0, tint: 'violet', lasts: 22 },
  { x: 0, y: 0.94, span: 2, across: 6, down: 0, tint: 'brand-500', lasts: 27 },
  { x: 0.46, y: 0.94, span: 2, across: 3, down: 0, tint: 'pink', lasts: 25 },
  { x: 0.86, y: 0.94, span: 1, across: -2, down: -1, tint: 'emerald', lasts: 21 },
  { x: 0.39, y: 0.2, span: 2, across: 0, down: 4, tint: 'seal', lasts: 26, wide: true },
  { x: 0.44, y: 0.74, span: 1, across: -1, down: -5, tint: 'cyan', lasts: 23, wide: true },
  { x: 0, y: 0.5, span: 1, across: 0, down: 4, tint: 'violet', lasts: 28, wide: true },
]

const desk = ref(null)
const trail = ref(null)
const squares = reactive({ across: 0, down: 0 })
useDeskTrail({ desk, trail, squares })

const placeOf = ({ x, y, span, across, down, tint, lasts }) => ({
  '--x': Math.round(x * squares.across),
  '--y': Math.round(y * squares.down),
  '--span': span,
  '--across': across,
  '--down': down,
  '--tint': `var(--ot-${tint})`,
  '--lasts': `${lasts}s`,
})
</script>

<style scoped>
.desk {
  --cell: 64px;

  position: absolute;
  inset: 0;
  z-index: -1;
  overflow: hidden;
  background: linear-gradient(170deg, var(--ot-surface), var(--ot-bg) 45%, var(--ot-bg-tint));
  pointer-events: none;
}

/* ---- Light through the window: soft already, so nothing is blurred as it moves ---- */

.desk__light {
  position: absolute;
  inline-size: max(58vw, 520px);
  aspect-ratio: 1;
  border-radius: 50%;
  will-change: transform;
}

.desk__light.is-blue {
  top: -32%;
  right: -12%;
  background: radial-gradient(circle, var(--ot-brand-200), transparent 66%);
  animation: desk-light 23s var(--ot-ease-in-out) infinite alternate;
}

.desk__light.is-green {
  bottom: -42%;
  left: -14%;
  background: radial-gradient(
    circle,
    color-mix(in srgb, var(--ot-cyan-soft) 62%, transparent),
    transparent 66%
  );
  animation: desk-light 29s var(--ot-ease-in-out) -9s infinite alternate-reverse;
}

.desk__light.is-gold {
  top: 18%;
  left: 24%;
  background: radial-gradient(
    circle,
    color-mix(in srgb, var(--ot-seal) 13%, transparent),
    transparent 62%
  );
  animation: desk-light 34s var(--ot-ease-in-out) -15s infinite alternate;
}

@keyframes desk-light {
  from {
    transform: translate3d(-6%, -5%, 0) scale(0.94);
  }
  to {
    transform: translate3d(10%, 12%, 0) scale(1.14);
  }
}

/* ---- The paper and what moves on it ---- */

.desk__paper {
  position: absolute;
  inset: 0;
  background-image:
    linear-gradient(var(--line) 1px, transparent 1px),
    linear-gradient(90deg, var(--line) 1px, transparent 1px);
  background-size: var(--cell) var(--cell);

  --line: color-mix(in srgb, var(--ot-brand-300) 26%, transparent);
}

.desk__lecture {
  position: absolute;
  top: calc(var(--y) * var(--cell) + 5px);
  left: calc(var(--x) * var(--cell) + 5px);
  inline-size: calc(var(--span) * var(--cell) - 9px);
  block-size: calc(var(--cell) - 9px);
  border: 1px solid color-mix(in srgb, var(--tint) 32%, transparent);
  border-block-start-width: var(--ot-rule);
  border-radius: var(--ot-r-sm);
  background: color-mix(in srgb, var(--tint) 13%, transparent);
  will-change: transform, opacity;
  animation: desk-lecture var(--lasts) var(--ot-ease-in-out) calc(var(--lasts) * -0.4) infinite;
}

/* Along, down, back and up again, resting in an hour each time. */
@keyframes desk-lecture {
  0%,
  10% {
    opacity: 0.55;
    transform: none;
  }
  18% {
    opacity: 1;
  }
  26%,
  36% {
    opacity: 0.55;
    transform: translate3d(calc(var(--across) * var(--cell)), 0, 0);
  }
  44% {
    opacity: 1;
  }
  52%,
  62% {
    opacity: 0.55;
    transform: translate3d(calc(var(--across) * var(--cell)), calc(var(--down) * var(--cell)), 0);
  }
  70% {
    opacity: 1;
  }
  78%,
  88% {
    opacity: 0.55;
    transform: translate3d(0, calc(var(--down) * var(--cell)), 0);
  }
  94% {
    opacity: 1;
  }
}

/* ---- The squares under the hand (useDeskTrail puts them in) ---- */

.desk__trail :deep(b) {
  position: absolute;
  top: 0;
  left: 0;
  inline-size: calc(var(--cell) - 1px);
  block-size: calc(var(--cell) - 1px);
  margin: 1px 0 0 1px;
  background: var(--ot-brand-300);
  opacity: 0;
}

@media (max-width: 980px) {
  .desk {
    --cell: 52px;
  }

  .desk__lecture.is-wide {
    display: none;
  }
}

@media (prefers-reduced-motion: reduce) {
  .desk__light,
  .desk__lecture {
    animation: none;
  }
}
</style>
