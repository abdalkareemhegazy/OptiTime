<template>
  <span
    class="ring"
    :style="{ '--role': color, '--size': `${size}px` }"
    role="img"
    :aria-label="label"
  >
    <svg :viewBox="`0 0 ${box} ${box}`" aria-hidden="true">
      <circle class="ring__track" :cx="box / 2" :cy="box / 2" :r="radius" />
      <circle
        class="ring__fill"
        :cx="box / 2"
        :cy="box / 2"
        :r="radius"
        :stroke-dasharray="circumference"
        :stroke-dashoffset="offset"
      />
    </svg>
    <span class="ring__value">{{ percent }}<small>%</small></span>
  </span>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'

const props = defineProps({
  ratio: { type: Number, default: 0 },
  color: { type: String, required: true },
  size: { type: Number, default: 56 },
  label: { type: String, default: '' },
})

const box = 64
const stroke = 7
const radius = (box - stroke) / 2
const circumference = 2 * Math.PI * radius

// Starts empty and fills to its value once mounted, so the ring draws itself.
const shown = ref(0)
onMounted(() => {
  requestAnimationFrame(() => {
    shown.value = 1
  })
})

const clamped = computed(() => Math.min(1, Math.max(0, props.ratio || 0)))
const percent = computed(() => Math.round(clamped.value * 100))
const offset = computed(() => circumference * (1 - clamped.value * shown.value))
</script>

<style scoped>
.ring {
  position: relative;
  display: inline-grid;
  place-items: center;
  flex-shrink: 0;
  width: var(--size);
  height: var(--size);
}

.ring svg {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  transform: rotate(-90deg);
}

html[dir='rtl'] .ring svg {
  transform: rotate(-90deg) scaleY(-1);
}

.ring__track {
  fill: none;
  stroke: color-mix(in srgb, var(--role) 13%, transparent);
  stroke-width: 7;
}

.ring__fill {
  fill: none;
  stroke: var(--role);
  stroke-width: 7;
  stroke-linecap: round;
  transition: stroke-dashoffset 1.1s var(--ot-ease-out);
}

.ring__value {
  position: relative;
  font-size: calc(var(--size) * 0.25);
  font-weight: 600;
  letter-spacing: var(--ot-track-tight);
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.ring__value small {
  font-size: 0.62em;
  font-weight: 600;
  color: var(--ot-text-faint);
}
</style>
