<template>
  <div class="load" :class="[`is-${state}`, { 'is-compact': compact }]">
    <div class="load__numbers">
      <span class="load__hours">
        {{ t(`${KEY}.hours`, { count: format(plannedHours) }) }}
      </span>
      <span class="load__max">{{ t(`${KEY}.ofMax`, { max: format(maxHours) }) }}</span>
    </div>

    <div
      class="load__track"
      role="img"
      :aria-label="t(`${KEY}.aria`, { planned: format(plannedHours), max: format(maxHours) })"
    >
      <!-- The minimum they expect to teach, marked on the track. -->
      <span
        v-if="minMark > 0 && minMark < 100"
        class="load__min"
        :style="{ '--at': `${minMark}%` }"
        aria-hidden="true"
      >
        <span class="load__min-tip">{{ t(`${KEY}.min`, { count: format(minHours) }) }}</span>
      </span>
      <span class="load__fill" :style="{ '--w': `${Math.round(ratio * 100)}%` }"></span>
    </div>

    <p v-if="!compact" class="load__state">
      <i :class="icon" aria-hidden="true"></i>
      {{ label }}
    </p>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

const KEY = 'pages.instructorsManagement.load'

const STATE_ICONS = {
  over: 'bi bi-exclamation-octagon-fill',
  tight: 'bi bi-thermometer-half',
  ok: 'bi bi-check2-circle',
  under: 'bi bi-arrow-down-circle',
  free: 'bi bi-circle',
}

const props = defineProps({
  plannedHours: { type: Number, default: 0 },
  minHours: { type: Number, default: 0 },
  maxHours: { type: Number, default: 0 },
  ratio: { type: Number, default: 0 },
  overBy: { type: Number, default: 0 },
  state: { type: String, default: 'free' },
  compact: { type: Boolean, default: false },
})

const { t, locale } = useI18n()

function format(value) {
  return new Intl.NumberFormat(locale.value === 'ar' ? 'ar-EG-u-nu-latn' : 'en-US', {
    maximumFractionDigits: 1,
  }).format(Number(value) || 0)
}

const minMark = computed(() =>
  props.maxHours > 0 ? Math.min(100, (props.minHours / props.maxHours) * 100) : 0,
)
const icon = computed(() => STATE_ICONS[props.state] || STATE_ICONS.free)
const label = computed(() =>
  props.state === 'over'
    ? t(`${KEY}.states.over`, { count: format(props.overBy) })
    : t(`${KEY}.states.${props.state}`),
)
</script>

<style scoped>
.load {
  --tone: var(--ot-emerald);
  display: grid;
  gap: 5px;
  min-width: 0;
}

.load.is-over {
  --tone: var(--ot-danger);
}

.load.is-tight {
  --tone: var(--ot-amber);
}

.load.is-under {
  --tone: var(--ot-cyan);
}

.load.is-free {
  --tone: var(--ot-text-faint);
}

.load__numbers {
  display: flex;
  align-items: baseline;
  gap: 5px;
  font-variant-numeric: tabular-nums;
}

.load__hours {
  font-size: var(--ot-t-sm);
  font-weight: 800;
  color: var(--ot-text);
}

.load.is-over .load__hours {
  color: #be123c;
}

.load__max {
  font-size: 0.68rem;
  font-weight: 700;
  color: var(--ot-text-faint);
}

.load__track {
  position: relative;
  height: 8px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, var(--tone) 14%, var(--ot-surface-3));
  overflow: visible;
}

.load__fill {
  position: absolute;
  inset-block: 0;
  inset-inline-start: 0;
  width: var(--w);
  border-radius: inherit;
  background: linear-gradient(90deg, color-mix(in srgb, var(--tone) 65%, #fff), var(--tone));
  transition: width var(--ot-d-slow) var(--ot-ease-out);
  animation: fill 900ms var(--ot-ease-out) backwards;
}

@keyframes fill {
  from {
    width: 0;
  }
}

/* A hairline where the minimum sits, so a light load is visible at a glance. */
.load__min {
  position: absolute;
  top: -3px;
  bottom: -3px;
  inset-inline-start: var(--at);
  width: 2px;
  border-radius: 2px;
  background: color-mix(in srgb, var(--ot-text) 35%, transparent);
}

.load__min-tip {
  position: absolute;
  bottom: calc(100% + 5px);
  inset-inline-start: 50%;
  transform: translateX(-50%);
  padding: 2px 6px;
  border-radius: 6px;
  background: var(--ot-text);
  color: #fff;
  font-size: 0.6rem;
  font-weight: 700;
  white-space: nowrap;
  opacity: 0;
  pointer-events: none;
  transition: opacity var(--ot-d-fast) var(--ot-ease);
}

html[dir='rtl'] .load__min-tip {
  transform: translateX(50%);
}

.load__track:hover .load__min-tip {
  opacity: 1;
}

.load__state {
  display: flex;
  align-items: center;
  gap: 6px;
  margin: 0;
  font-size: 0.68rem;
  font-weight: 700;
  color: color-mix(in srgb, var(--tone) 75%, #000);
}

.load.is-free .load__state {
  color: var(--ot-text-faint);
}

.load__state i {
  font-size: 10px;
}
</style>
