<template>
  <button
    type="button"
    class="algo"
    :class="[`algo--${value}`, { 'is-selected': selected }]"
    role="radio"
    :aria-checked="selected ? 'true' : 'false'"
    :disabled="disabled"
    @click="$emit('select', value)"
  >
    <span class="algo__viz" aria-hidden="true">
      <!-- Genetic: a double helix of genes swapping places -->
      <span v-if="value === 'genetic'" class="helix">
        <span v-for="n in 14" :key="n" class="helix__pair" :style="{ '--i': n }">
          <span class="helix__dot helix__dot--a"></span>
          <span class="helix__rung"></span>
          <span class="helix__dot helix__dot--b"></span>
        </span>
      </span>

      <!-- Hybrid: a week built block by block, a clash mended, the cost falling -->
      <svg v-else-if="value === 'hybrid'" class="hyb" viewBox="0 0 160 64">
        <g class="hyb__grid">
          <rect
            v-for="(cell, n) in HYBRID_CELLS"
            :key="n"
            class="hyb__cell"
            :class="{ 'hyb__cell--clash': n === 5 }"
            :x="cell[0]"
            :y="cell[1]"
            width="16"
            height="11"
            rx="3"
            :style="{ '--i': n }"
          />
        </g>
        <polyline class="hyb__track" points="96,10 108,20 118,24 128,40 138,44 150,54" />
        <polyline
          class="hyb__curve"
          points="96,10 108,20 118,24 128,40 138,44 150,54"
          pathLength="1"
        />
        <circle class="hyb__dot" cx="150" cy="54" r="3.5" />
      </svg>

      <!-- Backtracking: a search tree that hits a dead end and steps back -->
      <svg v-else class="tree" viewBox="0 0 160 64">
        <path class="tree__edge e1" d="M12 32 L52 14" pathLength="1" />
        <path class="tree__edge e2" d="M12 32 L52 50" pathLength="1" />
        <path class="tree__edge e3" d="M52 14 L92 6" pathLength="1" />
        <path class="tree__edge tree__edge--dead e4" d="M52 14 L92 24" pathLength="1" />
        <path class="tree__edge e5" d="M52 50 L92 42" pathLength="1" />
        <path class="tree__edge tree__edge--win e6" d="M52 50 L92 58" pathLength="1" />
        <path class="tree__edge tree__edge--win e7" d="M92 58 L136 50" pathLength="1" />
        <circle class="tree__node n0" cx="12" cy="32" r="5" />
        <circle class="tree__node n1" cx="52" cy="14" r="4.5" />
        <circle class="tree__node n2" cx="52" cy="50" r="4.5" />
        <circle class="tree__node n3" cx="92" cy="6" r="4" />
        <circle class="tree__node tree__node--dead n4" cx="92" cy="24" r="4" />
        <circle class="tree__node n5" cx="92" cy="42" r="4" />
        <circle class="tree__node tree__node--win n6" cx="92" cy="58" r="4" />
        <circle class="tree__node tree__node--goal n7" cx="136" cy="50" r="6" />
      </svg>
    </span>

    <span class="algo__body">
      <span class="algo__title">
        <i :class="ICONS[value] || 'bi bi-diagram-3'" aria-hidden="true"></i>
        {{ title }}
        <span v-if="recommended" class="algo__badge">{{ recommended }}</span>
        <span class="algo__check" aria-hidden="true"><i class="bi bi-check-lg"></i></span>
      </span>
      <span class="algo__desc">{{ description }}</span>
      <span class="algo__best">
        <b>{{ bestForLabel }}:</b>
        {{ bestFor }}
      </span>
    </span>
  </button>
</template>

<script setup>
const ICONS = {
  genetic: 'bi bi-diagram-3',
  backtracking: 'bi bi-signpost-split',
  hybrid: 'bi bi-stars',
}

/** Where the hybrid's picture puts its blocks: a small week of four days and three hours. */
const HYBRID_CELLS = [0, 1, 2, 3].flatMap((col) =>
  [0, 1, 2].map((row) => [8 + col * 20, 8 + row * 17]),
)

defineProps({
  value: { type: String, required: true },
  /** A badge beside the title, such as "recommended". */
  recommended: { type: String, default: '' },
  title: { type: String, required: true },
  description: { type: String, default: '' },
  bestForLabel: { type: String, default: '' },
  bestFor: { type: String, default: '' },
  selected: { type: Boolean, default: false },
  disabled: { type: Boolean, default: false },
})

defineEmits(['select'])
</script>

<style scoped>
.algo {
  position: relative;
  display: grid;
  grid-template-rows: auto 1fr;
  gap: 14px;
  width: 100%;
  min-width: 0;
  padding: 16px;
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface);
  border: 1.5px solid var(--ot-border);
  font: inherit;
  color: inherit;
  text-align: start;
  cursor: pointer;
  transition:
    border-color var(--ot-d-base) var(--ot-ease),
    box-shadow var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-spring);
}

.algo:hover:not(:disabled) {
  transform: translateY(-2px);
  border-color: var(--ot-brand-300);
  box-shadow: var(--ot-shadow-md);
}

.algo:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.algo:disabled {
  cursor: not-allowed;
  opacity: 0.6;
}

.algo.is-selected {
  border-color: var(--ot-brand-500);
  background: color-mix(in srgb, var(--ot-brand-500) 4%, var(--ot-surface));
  box-shadow:
    0 0 0 4px color-mix(in srgb, var(--ot-brand-500) 12%, transparent),
    var(--ot-shadow-md);
}

/* ---- Visual --------------------------------------------------------------------- */

.algo__viz {
  display: grid;
  place-items: center;
  height: 78px;
  border-radius: var(--ot-r-md);
  background:
    radial-gradient(
      circle at 20% 30%,
      color-mix(in srgb, var(--ot-brand-500) 12%, transparent),
      transparent 60%
    ),
    radial-gradient(
      circle at 80% 70%,
      color-mix(in srgb, var(--ot-cyan) 12%, transparent),
      transparent 60%
    ),
    var(--ot-surface-2);
  border: 1px solid var(--ot-border-soft);
  overflow: hidden;
}

/* Genetic helix */
.helix {
  display: flex;
  align-items: center;
  gap: 7px;
  height: 56px;
}

.helix__pair {
  position: relative;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: space-between;
  width: 8px;
  height: 100%;
}

.helix__dot {
  width: 8px;
  height: 8px;
  border-radius: 50%;
  animation: strand 2.4s var(--ot-ease) infinite;
  animation-delay: calc(var(--i) * -0.17s);
}

.helix__dot--a {
  background: var(--ot-brand-500);
}

.helix__dot--b {
  background: var(--ot-pink);
  animation-name: strand-b;
}

.helix__rung {
  flex: 1;
  width: 1.5px;
  margin-block: 2px;
  background: linear-gradient(
    var(--ot-brand-300),
    color-mix(in srgb, var(--ot-pink) 60%, transparent)
  );
  opacity: 0.5;
  animation: rung 2.4s var(--ot-ease) infinite;
  animation-delay: calc(var(--i) * -0.17s);
}

@keyframes strand {
  0%,
  100% {
    transform: translateY(0) scale(1);
  }
  50% {
    transform: translateY(40px) scale(0.6);
    opacity: 0.55;
  }
}

@keyframes strand-b {
  0%,
  100% {
    transform: translateY(0) scale(0.6);
    opacity: 0.55;
  }
  50% {
    transform: translateY(-40px) scale(1);
    opacity: 1;
  }
}

@keyframes rung {
  0%,
  100% {
    transform: scaleY(1);
  }
  50% {
    transform: scaleY(0.1);
  }
}

/* Backtracking tree: edges draw in order; the dead end turns red and retracts. */
.tree {
  width: 170px;
  height: 64px;
  overflow: visible;
}

html[dir='rtl'] .tree {
  transform: scaleX(-1);
}

.tree__edge {
  fill: none;
  stroke: var(--ot-brand-400);
  stroke-width: 2;
  stroke-linecap: round;
  stroke-dasharray: 1;
  stroke-dashoffset: 1;
  animation: draw 4.8s var(--ot-ease) infinite;
}

.tree__edge--dead {
  animation-name: dead;
}

.tree__edge--win {
  stroke: var(--ot-emerald);
}

.e1 {
  animation-delay: 0s;
}
.e2 {
  animation-delay: 0.2s;
}
.e3 {
  animation-delay: 0.5s;
}
.e4 {
  animation-delay: 0.8s;
}
.e5 {
  animation-delay: 1.4s;
}
.e6 {
  animation-delay: 1.7s;
}
.e7 {
  animation-delay: 2s;
}

@keyframes draw {
  0% {
    stroke-dashoffset: 1;
  }
  18%,
  86% {
    stroke-dashoffset: 0;
  }
  100% {
    stroke-dashoffset: 1;
    opacity: 0;
  }
}

@keyframes dead {
  0% {
    stroke-dashoffset: 1;
  }
  12% {
    stroke-dashoffset: 0;
    stroke: var(--ot-brand-400);
  }
  20% {
    stroke: #f43f5e;
    stroke-dashoffset: 0;
  }
  30%,
  100% {
    stroke: #f43f5e;
    stroke-dashoffset: 1;
  }
}

.tree__node {
  fill: var(--ot-surface);
  stroke: var(--ot-brand-500);
  stroke-width: 2;
  transform-box: fill-box;
  transform-origin: center;
  animation: node 4.8s var(--ot-ease) infinite;
}

.tree__node--dead {
  animation-name: node-dead;
}

.tree__node--win {
  stroke: var(--ot-emerald);
}

.tree__node--goal {
  fill: var(--ot-emerald);
  stroke: #047857;
  animation-name: goal;
}

.n0 {
  animation-delay: 0s;
}
.n1 {
  animation-delay: 0.3s;
}
.n2 {
  animation-delay: 0.5s;
}
.n3 {
  animation-delay: 0.8s;
}
.n4 {
  animation-delay: 1.1s;
}
.n5 {
  animation-delay: 1.7s;
}
.n6 {
  animation-delay: 2s;
}
.n7 {
  animation-delay: 2.4s;
}

@keyframes node {
  0%,
  8% {
    transform: scale(0);
  }
  16%,
  86% {
    transform: scale(1);
  }
  100% {
    transform: scale(0);
  }
}

@keyframes node-dead {
  0%,
  8% {
    transform: scale(0);
  }
  14% {
    transform: scale(1.2);
    stroke: #f43f5e;
    fill: #ffe4e6;
  }
  26%,
  100% {
    transform: scale(0);
  }
}

@keyframes goal {
  0%,
  8% {
    transform: scale(0);
  }
  18% {
    transform: scale(1.35);
  }
  24%,
  86% {
    transform: scale(1);
  }
  100% {
    transform: scale(0);
  }
}

/* ---- Text -------------------------------------------------------------------------- */

.algo__body {
  display: grid;
  gap: 6px;
  align-content: start;
}

.algo__title {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text);
}

.algo__badge {
  padding: 1px 8px;
  border-radius: var(--ot-r-pill);
  background: linear-gradient(120deg, var(--ot-brand-500), var(--ot-violet));
  color: #fff;
  font-size: var(--ot-t-2xs);
  font-weight: 600;
}

/* ---- Hybrid: build, mend, polish ----------------------------------------------------------- */

.hyb {
  width: 100%;
  height: 100%;
}

/* The week's outline is always there; the blocks fill it in, one by one. */
.hyb__cell {
  fill: color-mix(in srgb, var(--ot-brand-500) 22%, transparent);
  stroke: var(--ot-brand-400);
  stroke-width: 1;
  opacity: 0.3;
  animation: hyb-fill 4.8s var(--ot-ease) infinite;
  animation-delay: calc(var(--i) * 0.14s);
}

.hyb__track {
  fill: none;
  stroke: var(--ot-brand-500);
  stroke-width: 2.5;
  stroke-linecap: round;
  stroke-linejoin: round;
  opacity: 0.16;
}

.hyb__cell--clash {
  animation-name: hyb-clash;
}

.hyb__curve {
  fill: none;
  stroke: var(--ot-brand-500);
  stroke-width: 2.5;
  stroke-linecap: round;
  stroke-linejoin: round;
  stroke-dasharray: 1;
  stroke-dashoffset: 1;
  animation: hyb-curve 4.8s var(--ot-ease) infinite;
}

.hyb__dot {
  fill: #10b981;
  opacity: 0;
  animation: hyb-dot 4.8s var(--ot-ease) infinite;
}

@keyframes hyb-fill {
  0%,
  6% {
    opacity: 0.3;
    transform: translateY(-4px);
  }

  16%,
  92% {
    opacity: 1;
    transform: none;
  }

  100% {
    opacity: 0.3;
  }
}

@keyframes hyb-clash {
  0%,
  6% {
    opacity: 0.3;
  }

  16%,
  40% {
    opacity: 1;
    fill: color-mix(in srgb, #f43f5e 40%, transparent);
    stroke: #f43f5e;
  }

  52%,
  92% {
    opacity: 1;
    fill: color-mix(in srgb, #10b981 35%, transparent);
    stroke: #10b981;
  }

  100% {
    opacity: 0;
  }
}

@keyframes hyb-curve {
  0%,
  45% {
    stroke-dashoffset: 1;
  }

  80%,
  100% {
    stroke-dashoffset: 0;
  }
}

@keyframes hyb-dot {
  0%,
  78% {
    opacity: 0;
  }

  86%,
  100% {
    opacity: 1;
  }
}

@media (prefers-reduced-motion: reduce) {
  .hyb__cell,
  .hyb__curve,
  .hyb__dot {
    animation: none;
    opacity: 1;
    stroke-dashoffset: 0;
  }
}

.algo__title > i {
  color: var(--ot-brand-600);
}

.algo__check {
  display: grid;
  place-items: center;
  width: 22px;
  height: 22px;
  margin-inline-start: auto;
  border-radius: 50%;
  border: 1.5px solid var(--ot-border-strong);
  color: transparent;
  font-size: 13px;
  transition:
    background var(--ot-d-base) var(--ot-ease),
    border-color var(--ot-d-base) var(--ot-ease),
    color var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-slow) var(--ot-ease-spring);
}

.algo.is-selected .algo__check {
  background: linear-gradient(140deg, var(--ot-brand-500), var(--ot-brand-700));
  border-color: transparent;
  color: #fff;
  transform: scale(1.1);
}

.algo__desc {
  font-size: var(--ot-t-xs);
  line-height: var(--ot-lh-base);
  color: var(--ot-text-muted);
}

.algo__best {
  font-size: var(--ot-t-xs);
  line-height: var(--ot-lh-snug);
  color: var(--ot-text-muted);
}

.algo__best b {
  color: var(--ot-brand-700);
  font-weight: 600;
}
</style>
