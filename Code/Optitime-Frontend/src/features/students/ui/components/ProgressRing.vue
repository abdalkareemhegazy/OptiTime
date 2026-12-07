<template>
  <div class="ring" :class="[`is-${tone}`, { 'is-lg': size === 'lg' }]">
    <svg :aria-label="label" class="ring__svg" role="img" viewBox="0 0 44 44">
      <circle class="ring__track" cx="22" cy="22" :r="RADIUS" />
      <circle
        class="ring__value"
        cx="22"
        cy="22"
        :r="RADIUS"
        :stroke-dasharray="CIRCUMFERENCE"
        :stroke-dashoffset="offset"
      />
    </svg>
    <span class="ring__label" aria-hidden="true">
      <template v-if="hasTarget">{{ percentText }}</template>
      <i v-else class="bi bi-dash" />
    </span>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

const KEY = 'pages.studentsManagement.progress'
const RADIUS = 19
const CIRCUMFERENCE = 2 * Math.PI * RADIUS

const props = defineProps({
  /** Filled proportion of the degree, 0 to 1. */
  ratio: { type: Number, default: 0 },
  completedHours: { type: Number, default: 0 },
  graduationHours: { type: Number, default: 0 },
  size: { type: String, default: 'md' },
})

const { t, locale } = useI18n()

const hasTarget = computed(() => props.graduationHours > 0)

function format(value) {
  return new Intl.NumberFormat(locale.value === 'ar' ? 'ar-EG-u-nu-latn' : 'en-US').format(
    Number(value) || 0,
  )
}

const percent = computed(() => Math.round(Math.min(1, Math.max(0, props.ratio)) * 100))
const percentText = computed(() => `${format(percent.value)}%`)
const offset = computed(() => CIRCUMFERENCE * (1 - Math.min(1, Math.max(0, props.ratio))))

const tone = computed(() => {
  if (!hasTarget.value) return 'none'
  if (percent.value >= 100) return 'done'
  if (percent.value >= 90) return 'near'
  if (percent.value >= 40) return 'mid'
  return 'early'
})

const label = computed(() =>
  hasTarget.value
    ? t(`${KEY}.aria`, {
        percent: format(percent.value),
        done: format(props.completedHours),
        total: format(props.graduationHours),
      })
    : t(`${KEY}.noTarget`),
)
</script>

<style scoped>
.ring {
  --tone: var(--ot-amber);
  position: relative;
  width: 38px;
  height: 38px;
  flex: none;
}

.ring.is-lg {
  width: 56px;
  height: 56px;
}

.ring.is-early {
  --tone: var(--ot-cyan);
}

.ring.is-mid {
  --tone: var(--ot-amber);
}

.ring.is-near {
  --tone: #7c3aed;
}

.ring.is-done {
  --tone: var(--ot-emerald);
}

.ring.is-none {
  --tone: var(--ot-text-faint);
}

.ring__svg {
  width: 100%;
  height: 100%;
  /* Start the arc at the top and run it clockwise in both directions. */
  transform: rotate(-90deg);
}

html[dir='rtl'] .ring__svg {
  transform: rotate(-90deg) scaleY(-1);
}

.ring__track {
  fill: none;
  stroke: color-mix(in srgb, var(--tone) 16%, var(--ot-surface-3));
  stroke-width: 4;
}

.ring__value {
  fill: none;
  stroke: var(--tone);
  stroke-width: 4;
  stroke-linecap: round;
  transition: stroke-dashoffset var(--ot-d-slow) var(--ot-ease-out);
  animation: sweep 900ms var(--ot-ease-out) backwards;
}

@keyframes sweep {
  from {
    stroke-dashoffset: 119.38;
  }
}

.ring.is-none .ring__value {
  display: none;
}

.ring__label {
  position: absolute;
  inset: 0;
  display: grid;
  place-items: center;
  font-size: 0.62rem;
  font-weight: 800;
  font-variant-numeric: tabular-nums;
  color: color-mix(in srgb, var(--tone) 78%, #000);
}

.ring.is-lg .ring__label {
  font-size: var(--ot-t-sm);
}

.ring.is-none .ring__label {
  color: var(--ot-text-faint);
}

/* The finished ring gets a soft halo, so a completed degree reads instantly. */
.ring.is-done::after {
  content: '';
  position: absolute;
  inset: -3px;
  border-radius: 50%;
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--ot-emerald) 16%, transparent);
  pointer-events: none;
}

@media (prefers-reduced-motion: reduce) {
  .ring__value {
    animation: none;
  }
}
</style>
