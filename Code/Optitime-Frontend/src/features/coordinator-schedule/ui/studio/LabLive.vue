<template>
  <div class="live" :class="{ 'is-compact': compact }">
    <div class="live__row">
      <span class="live__phase" :class="`is-${phaseKey}`">
        <i :class="PHASE_ICONS[phaseKey] || 'bi bi-cpu'" aria-hidden="true"></i>
        {{ t(`${KEY}.phases.${phaseKey}`) }}
      </span>
      <span v-if="detail" class="live__detail">{{ detail }}</span>
    </div>
    <div v-if="best !== null" class="live__best">
      <span>{{ t(`${KEY}.best`) }}</span>
      <b dir="ltr">{{ number(best) }}</b>
      <small v-if="gain > 0">{{ t(`${KEY}.gain`, { percent: number(gain, 1) }) }}</small>
    </div>
    <svg
      v-if="series.length > 1 && !compact"
      class="live__spark"
      viewBox="0 0 200 40"
      preserveAspectRatio="none"
      role="img"
      :aria-label="t(`${KEY}.chart`)"
    >
      <line class="live__base" x1="0" y1="38" x2="200" y2="38" />
      <polyline class="live__line" :points="points" />
    </svg>
  </div>
</template>

<script setup>
/**
 * What the engine is doing while it runs (Phase 6, step 7), as the run says
 * it: its movement (building, mending, polishing; seeding and evolving;
 * searching), what it has to show for it (the clashes left, the generation,
 * how many lectures the search has placed), the best penalty it has found,
 * and that penalty falling over the run.
 */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { numberFormat } from '@/lib/formats'

const KEY = 'pages.timetableStudio.lab.live'
const PHASE_ICONS = {
  prepare: 'bi bi-hourglass-split',
  build: 'bi bi-bricks',
  repair: 'bi bi-bandaid',
  polish: 'bi bi-stars',
  seed: 'bi bi-flower1',
  evolve: 'bi bi-diagram-3',
  search: 'bi bi-signpost-split',
  done: 'bi bi-check2-circle',
}

const props = defineProps({
  phase: { type: String, default: '' },
  best: { type: Number, default: null },
  /** [[ms into the run, best penalty], …] */
  live: { type: Array, default: () => [] },
  /** What the engine last said: { hard, generation, placed, total } */
  engine: { type: Object, default: null },
  /** One line, without the chart: over the board, where room is short. */
  compact: { type: Boolean, default: false },
})

const { t, locale } = useI18n()

const phaseKey = computed(() => (PHASE_ICONS[props.phase] ? props.phase : 'prepare'))

function number(value, digits = 0) {
  return numberFormat(locale.value, { maximumFractionDigits: digits }).format(Number(value) || 0)
}

const detail = computed(() => {
  const engine = props.engine ?? {}
  if (props.phase === 'search' && Number(engine.total) > 0) {
    return t(`${KEY}.placed`, { placed: number(engine.placed), total: number(engine.total) })
  }
  if (props.phase === 'evolve' && engine.generation !== undefined) {
    return t(`${KEY}.generation`, { count: number(engine.generation) })
  }
  if (props.phase === 'repair' && Number(engine.hard) > 0) {
    return t(`${KEY}.clashes`, { count: number(engine.hard) })
  }
  return ''
})

const series = computed(() =>
  (Array.isArray(props.live) ? props.live : []).filter(
    (point) => Array.isArray(point) && Number.isFinite(Number(point[1])),
  ),
)

/** How much the penalty has fallen since the first best of the run, in percent. */
const gain = computed(() => {
  if (series.value.length < 2) return 0
  const first = Number(series.value[0][1])
  const last = Number(series.value[series.value.length - 1][1])
  return first > 0 ? ((first - last) / first) * 100 : 0
})

const points = computed(() => {
  const list = series.value
  const start = Number(list[0][0]) || 0
  const span = Math.max(1, (Number(list[list.length - 1][0]) || 0) - start)
  const values = list.map((point) => Number(point[1]))
  const top = Math.max(...values)
  const bottom = Math.min(...values)
  const range = Math.max(1e-9, top - bottom)
  return list
    .map((point, i) => {
      const x = (((Number(point[0]) || 0) - start) / span) * 196 + 2
      const y = 36 - ((values[i] - bottom) / range) * 32
      return `${x.toFixed(1)},${y.toFixed(1)}`
    })
    .join(' ')
})
</script>

<style scoped>
.live {
  display: grid;
  gap: 6px;
}

.live.is-compact {
  grid-auto-flow: column;
  justify-content: center;
  align-items: center;
  gap: 10px;
}

.live__row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px 10px;
}

.live__phase {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 2px 10px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, var(--ot-brand-500) 12%, var(--ot-surface));
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text);
}

.live__phase i {
  color: var(--ot-brand-500);
}

.live__detail {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.live__best {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 6px;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.live__best b {
  font-size: var(--ot-t-base);
  font-weight: 700;
  font-variant-numeric: tabular-nums;
  color: var(--ot-text);
}

.live__best small {
  font-weight: 600;
  color: var(--ot-success);
}

.live__spark {
  width: 100%;
  height: 40px;
  overflow: visible;
}

.live__base {
  stroke: var(--ot-border);
  stroke-width: 1;
}

.live__line {
  fill: none;
  stroke: var(--ot-brand-500);
  stroke-width: 2;
  stroke-linecap: round;
  stroke-linejoin: round;
  vector-effect: non-scaling-stroke;
}
</style>
