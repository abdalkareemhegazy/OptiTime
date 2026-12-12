<template>
  <div class="donut">
    <svg class="donut__svg" :viewBox="`0 0 ${SIZE} ${SIZE}`" role="img" :aria-label="ariaLabel">
      <circle class="donut__rail" :cx="C" :cy="C" :r="R" fill="none" :stroke-width="STROKE" />
      <circle
        v-for="(arc, index) in arcs"
        :key="arc.key"
        class="donut__arc"
        :cx="C"
        :cy="C"
        :r="R"
        fill="none"
        :stroke="arc.color"
        :stroke-width="STROKE"
        stroke-linecap="round"
        :stroke-dasharray="`${arc.length} ${CIRC}`"
        :stroke-dashoffset="-arc.offset"
        :style="{ '--i': index }"
      />
    </svg>

    <div class="donut__center">
      <AppCountUp class="donut__total" :value="total" :delay="220" />
      <span class="donut__label">{{ centerLabel }}</span>
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import AppCountUp from '@/components/common/AppCountUp.vue'

const props = defineProps({
  /** [{ key, label, value, color }] */
  segments: { type: Array, default: () => [] },
  centerLabel: { type: String, default: '' },
  ariaLabel: { type: String, default: '' },
})

const SIZE = 160
const C = SIZE / 2
const STROKE = 18
const R = C - STROKE / 2 - 4
const CIRC = 2 * Math.PI * R
/** Visual breathing room between arcs, in path units. */
const GAP = 3

const total = computed(() => props.segments.reduce((sum, s) => sum + (Number(s.value) || 0), 0))

const arcs = computed(() => {
  const sum = total.value
  if (!sum) return []

  let cursor = 0
  return props.segments
    .filter((segment) => Number(segment.value) > 0)
    .map((segment) => {
      const share = (Number(segment.value) || 0) / sum
      const raw = share * CIRC
      // Never let the gap eat a thin slice entirely.
      const length = Math.max(raw - GAP, Math.min(raw, 1.5))
      const arc = { key: segment.key, color: segment.color, length, offset: cursor }
      cursor += raw
      return arc
    })
})
</script>

<style scoped>
.donut {
  position: relative;
  display: grid;
  place-items: center;
  width: 160px;
  height: 160px;
  flex-shrink: 0;
}

.donut__svg {
  width: 100%;
  height: 100%;
  /* Start the first arc at 12 o'clock. */
  transform: rotate(-90deg);
  overflow: visible;
}

.donut__rail {
  stroke: var(--ot-surface-3);
}

/* dasharray/offset are bound inline per segment, so the reveal animates
   transform and opacity instead of the dash properties. */
.donut__arc {
  transform-origin: center;
  animation: arc-bloom 760ms var(--ot-ease-spring) both calc(160ms + var(--i) * 110ms);
  transition: stroke-width var(--ot-d-base) var(--ot-ease);
}

.donut__arc:hover {
  stroke-width: 22;
}

@keyframes arc-bloom {
  0% {
    opacity: 0;
    transform: scale(0.72) rotate(-24deg);
  }
  100% {
    opacity: 1;
    transform: scale(1) rotate(0);
  }
}

.donut__center {
  position: absolute;
  display: grid;
  place-items: center;
  gap: 1px;
  pointer-events: none;
}

.donut__total {
  font-size: 1.7rem;
  font-weight: 800;
  letter-spacing: -0.03em;
  color: var(--ot-text);
  line-height: 1;
}

.donut__label {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
  font-weight: 600;
}

@media (prefers-reduced-motion: reduce) {
  .donut__arc {
    animation: none;
  }
}
</style>
