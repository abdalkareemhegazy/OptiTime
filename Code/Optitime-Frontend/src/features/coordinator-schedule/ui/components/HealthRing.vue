<template>
  <div
    class="ring"
    :class="`tone-${tone}`"
    role="img"
    :aria-label="`${label}: ${empty ? '—' : `${value}%`}`"
  >
    <svg viewBox="0 0 80 80" aria-hidden="true">
      <defs>
        <linearGradient :id="gradientId" x1="0" y1="0" x2="1" y2="1">
          <stop class="ring__stop-a" offset="0%" />
          <stop class="ring__stop-b" offset="100%" />
        </linearGradient>
      </defs>
      <circle class="ring__track" cx="40" cy="40" r="33" pathLength="100" />
      <circle
        class="ring__value"
        cx="40"
        cy="40"
        r="33"
        pathLength="100"
        :stroke="`url(#${gradientId})`"
        :style="{ strokeDashoffset: 100 - drawn }"
      />
    </svg>
    <span class="ring__center">
      <b v-if="empty">—</b>
      <b v-else><AppCountUp :value="value" /><small>%</small></b>
      <span class="ring__label">{{ label }}</span>
    </span>
  </div>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import AppCountUp from '@/components/common/AppCountUp.vue'

const props = defineProps({
  value: { type: Number, default: 100 },
  label: { type: String, default: '' },
  empty: { type: Boolean, default: false },
})

const gradientId = `ring-${Math.random().toString(36).slice(2, 9)}`

const tone = computed(() => {
  if (props.empty) return 'idle'
  if (props.value >= 95) return 'good'
  if (props.value >= 75) return 'warn'
  return 'bad'
})

// Starts empty and draws to the value, so the ring animates in.
const drawn = ref(0)

onMounted(() => {
  requestAnimationFrame(() => {
    drawn.value = props.empty ? 0 : props.value
  })
})

watch(
  () => [props.value, props.empty],
  () => {
    drawn.value = props.empty ? 0 : props.value
  },
)
</script>

<style scoped>
.ring {
  --a: var(--ot-emerald);
  --b: #10b981;

  position: relative;
  display: grid;
  place-items: center;
  width: 100%;
  height: 100%;
}

.tone-warn {
  --a: #fbbf24;
  --b: #f97316;
}

.tone-bad {
  --a: #fb7185;
  --b: #e11d48;
}

.tone-idle {
  --a: var(--ot-border-strong);
  --b: var(--ot-border-strong);
}

svg {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  transform: rotate(-90deg);
}

html[dir='rtl'] svg {
  transform: rotate(-90deg) scaleY(-1);
}

.ring__stop-a {
  stop-color: var(--a);
}

.ring__stop-b {
  stop-color: var(--b);
}

.ring__track {
  fill: none;
  stroke: var(--ot-surface-3);
  stroke-width: 7;
}

.ring__value {
  fill: none;
  stroke-width: 7;
  stroke-linecap: round;
  stroke-dasharray: 100;
  transition: stroke-dashoffset 1.3s var(--ot-ease-out);
  filter: drop-shadow(0 2px 6px color-mix(in srgb, var(--b) 45%, transparent));
}

.ring__center {
  position: relative;
  display: grid;
  justify-items: center;
  gap: 1px;
  text-align: center;
}

.ring__center b {
  font-size: 1.35rem;
  font-weight: 800;
  line-height: 1;
  letter-spacing: -0.03em;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.ring__center small {
  font-size: 0.7rem;
}

.ring__label {
  max-width: 70px;
  font-size: 0.56rem;
  font-weight: 800;
  line-height: 1.15;
  letter-spacing: 0.06em;
  text-transform: uppercase;
  color: var(--ot-text-faint);
}
</style>
