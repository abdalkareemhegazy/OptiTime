<template>
  <article class="hist" :aria-busy="history.state === 'loading' ? 'true' : 'false'">
    <header class="hist__head">
      <h4><i class="bi bi-clock-history" aria-hidden="true"></i>{{ t(`${KEY}.title`) }}</h4>
      <button
        type="button"
        class="hist__refresh"
        :aria-label="t(`${KEY}.refresh`)"
        :title="t(`${KEY}.refresh`)"
        :disabled="history.state === 'loading'"
        @click="$emit('refresh')"
      >
        <i
          :class="
            history.state === 'loading' ? 'bi bi-arrow-repeat hist__spin' : 'bi bi-arrow-clockwise'
          "
          aria-hidden="true"
        ></i>
      </button>
    </header>

    <p v-if="history.state === 'failed' && !items.length" class="hist__note is-bad">
      {{ t(`${KEY}.failed`) }}
    </p>
    <p v-else-if="!items.length && history.state !== 'loading'" class="hist__note">
      {{ t(`${KEY}.empty`) }}
    </p>

    <ol v-if="items.length" class="hist__list">
      <li
        v-for="run in items"
        :key="run.job_id"
        class="hist__row"
        :class="[`is-${run.status}`, { 'is-current': run.job_id === currentJobId }]"
      >
        <span class="hist__algo" aria-hidden="true"
          ><i :class="ALGO_ICONS[run.algorithm]"></i
        ></span>
        <div class="hist__main">
          <div class="hist__line">
            <b>{{ t(`pages.timetableStudio.lab.algorithms.${run.algorithm}`) }}</b>
            <span class="hist__status">{{ t(`${KEY}.status.${statusOf(run)}`) }}</span>
          </div>
          <div class="hist__line hist__muted">
            <span>{{ scopeName(run) }}</span>
            <span>· {{ when(run) }}</span>
            <span v-if="run.duration_ms">· {{ seconds(run.duration_ms) }}</span>
          </div>
          <div v-if="(run.mode && run.mode !== 'all') || run.relaxed_rule" class="hist__tags">
            <span v-if="run.mode && run.mode !== 'all'" class="hist__tag">
              <i class="bi bi-bullseye" aria-hidden="true"></i
              >{{ t(`pages.timetableStudio.lab.build.modes.${run.mode}`) }}
            </span>
            <span v-if="run.relaxed_rule" class="hist__tag is-relax">
              <i :class="RULE_ICONS[run.relaxed_rule]" aria-hidden="true"></i
              >{{ t(`pages.timetableStudio.lab.relax.short.${run.relaxed_rule}`) }}
            </span>
          </div>
          <div v-if="run.status === 'completed'" class="hist__figures">
            <span v-if="run.placed_count !== undefined && run.placed_count !== null">
              <i class="bi bi-check2-circle" aria-hidden="true"></i
              >{{ t(`${KEY}.placed`, { count: number(run.placed_count) }) }}
            </span>
            <span v-if="run.unplaced_count" class="is-warn">
              <i class="bi bi-inboxes" aria-hidden="true"></i
              >{{ t(`${KEY}.left`, { count: number(run.unplaced_count) }) }}
            </span>
            <span v-if="run.bent_count" class="is-warn">
              <i class="bi bi-sign-intersection" aria-hidden="true"></i
              >{{ t(`${KEY}.bent`, { count: number(run.bent_count) }) }}
            </span>
            <span v-if="run.objective_value !== undefined && run.objective_value !== null">
              <i class="bi bi-speedometer" aria-hidden="true"></i
              >{{ t(`${KEY}.score`, { value: number(run.objective_value) }) }}
            </span>
          </div>
        </div>
        <div class="hist__side">
          <svg
            v-if="trail(run).length > 1"
            class="hist__spark"
            viewBox="0 0 80 28"
            preserveAspectRatio="none"
            aria-hidden="true"
          >
            <polyline :points="points(trail(run))" />
          </svg>
          <button
            v-if="run.has_result"
            type="button"
            class="hist__open"
            :disabled="busy || !openable(run)"
            :title="openable(run) ? t(`${KEY}.openHint`) : t(`${KEY}.otherScope`)"
            @click="$emit('open', run)"
          >
            <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>{{ t(`${KEY}.open`) }}
          </button>
        </div>
      </li>
    </ol>
  </article>
</template>

<script setup>
/**
 * The reader's latest runs for the term (Phase 6, step 7), to be compared and
 * opened again: what each was asked (the algorithm, the college, what it
 * built, a rule let bend), how long it took and what it came to — lectures
 * placed, left and bent, its penalty, and how that fell while it ran.
 */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { RULE_ICONS } from '@/features/coordinator-schedule/lib/relaxRules'
import { numberFormat, relativeFormat } from '@/lib/formats'
import { localName } from '@/lib/names'

const KEY = 'pages.timetableStudio.lab.history'
const ALGO_ICONS = {
  hybrid: 'bi bi-stars',
  genetic: 'bi bi-diagram-3',
  backtracking: 'bi bi-signpost-split',
}

const props = defineProps({
  /** { state, items } */
  history: { type: Object, default: () => ({ state: 'idle', items: [] }) },
  /** The board's scope: a run opened again must be for it. */
  facultyId: { type: String, default: '' },
  departmentId: { type: String, default: '' },
  /** The run whose week is on review, if any. */
  currentJobId: { type: String, default: '' },
  busy: { type: Boolean, default: false },
})

defineEmits(['open', 'refresh'])

const { t, locale } = useI18n()

const items = computed(() => (Array.isArray(props.history?.items) ? props.history.items : []))

function number(value) {
  return numberFormat(locale.value, { maximumFractionDigits: 0 }).format(Number(value) || 0)
}

function seconds(ms) {
  return numberFormat(locale.value, {
    style: 'unit',
    unit: 'second',
    unitDisplay: 'short',
    maximumFractionDigits: 1,
  }).format((Number(ms) || 0) / 1000)
}

function when(run) {
  const at = Date.parse(run.finished_at || run.started_at || run.queued_at || '')
  if (!Number.isFinite(at)) return ''
  const minutes = Math.round((at - Date.now()) / 60000)
  const format = relativeFormat(locale.value, { numeric: 'auto' })
  if (Math.abs(minutes) < 60) return format.format(minutes, 'minute')
  const hours = Math.round(minutes / 60)
  if (Math.abs(hours) < 24) return format.format(hours, 'hour')
  return format.format(Math.round(hours / 24), 'day')
}

function statusOf(run) {
  const status = `${run.status || ''}`
  if (status === 'completed') {
    return Number(run.unplaced_count) > 0 || Number(run.bent_count) > 0 ? 'partial' : 'complete'
  }
  return ['queued', 'running', 'failed', 'cancelled'].includes(status) ? status : 'failed'
}

function scopeName(run) {
  const unit = run.department || run.faculty
  if (!unit) return t(`${KEY}.whole`)
  return localName(unit) || '—'
}

/** Only a week built for the board's own college can be opened onto it. */
function openable(run) {
  return (
    `${run.faculty?.id || ''}` === `${props.facultyId || ''}` &&
    `${run.department?.id || ''}` === `${props.departmentId || ''}`
  )
}

function trail(run) {
  return Array.isArray(run.trajectory) ? run.trajectory : []
}

/** The penalty over the run, as a line in an 80×28 box: lower is better. */
function points(series) {
  const first = Number(series[0][0]) || 0
  const span = Math.max(1, (Number(series[series.length - 1][0]) || 0) - first)
  const values = series.map((point) => Number(point[1]) || 0)
  const top = Math.max(...values)
  const bottom = Math.min(...values)
  const range = Math.max(1e-9, top - bottom)
  return series
    .map((point, i) => {
      const x = (((Number(point[0]) || 0) - first) / span) * 78 + 1
      const y = 26 - ((values[i] - bottom) / range) * 24
      return `${x.toFixed(1)},${y.toFixed(1)}`
    })
    .join(' ')
}
</script>

<style scoped>
.hist {
  display: grid;
  gap: 8px;
  padding: 12px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
}

.hist__head {
  display: flex;
  align-items: center;
  gap: 8px;
}

.hist__head h4 {
  display: flex;
  flex: 1;
  align-items: center;
  gap: 6px;
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 700;
}

.hist__refresh {
  display: grid;
  place-items: center;
  width: 30px;
  height: 30px;
  border: 1px solid var(--ot-border);
  border-radius: 50%;
  background: var(--ot-surface);
  color: var(--ot-text-muted);
  cursor: pointer;
}

.hist__note {
  margin: 0;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.hist__note.is-bad {
  color: var(--ot-danger);
}

.hist__list {
  display: grid;
  gap: 6px;
  max-height: 340px;
  margin: 0;
  padding: 0;
  overflow: auto;
  list-style: none;
}

.hist__row {
  --tone: var(--ot-success);

  display: grid;
  grid-template-columns: auto minmax(0, 1fr) auto;
  gap: 8px;
  align-items: start;
  padding: 8px;
  border: 1px solid var(--ot-border);
  border-inline-start: 3px solid var(--tone);
  border-radius: 10px;
}

.hist__row.is-failed {
  --tone: var(--ot-danger);
}

.hist__row.is-cancelled,
.hist__row.is-queued,
.hist__row.is-running {
  --tone: var(--ot-text-faint);
}

.hist__row.is-current {
  background: color-mix(in srgb, var(--ot-brand-500) 6%, var(--ot-surface));
}

.hist__algo {
  display: grid;
  place-items: center;
  width: 30px;
  height: 30px;
  border-radius: 10px;
  background: var(--ot-surface-2);
  color: var(--ot-brand-500);
}

.hist__main {
  display: grid;
  gap: 3px;
  min-width: 0;
}

.hist__line {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 2px 6px;
  font-size: var(--ot-t-xs);
}

.hist__muted {
  font-size: var(--ot-t-2xs);
  color: var(--ot-text-muted);
}

.hist__status {
  padding: 0 8px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, var(--tone) 14%, var(--ot-surface));
  font-size: var(--ot-t-2xs);
  font-weight: 600;
}

.hist__tags,
.hist__figures {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 8px;
  font-size: var(--ot-t-2xs);
  font-weight: 600;
}

.hist__tag {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  padding: 0 8px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-2);
}

.hist__tag.is-relax {
  background: color-mix(in srgb, var(--ot-warning) 16%, var(--ot-surface));
}

.hist__figures span {
  display: inline-flex;
  align-items: center;
  gap: 3px;
}

.hist__figures .is-warn i {
  color: var(--ot-warning);
}

.hist__side {
  display: grid;
  justify-items: end;
  gap: 6px;
}

.hist__spark {
  width: 80px;
  height: 28px;
  overflow: visible;
}

.hist__spark polyline {
  fill: none;
  stroke: var(--ot-brand-500);
  stroke-width: 1.5;
  stroke-linecap: round;
  stroke-linejoin: round;
  vector-effect: non-scaling-stroke;
}

.hist__open {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  min-height: 28px;
  padding: 0 10px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text);
  cursor: pointer;
}

.hist__open:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}

.hist__open:focus-visible,
.hist__refresh:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.hist__spin {
  animation: ot-spin 0.9s linear infinite;
}

@media (max-width: 420px) {
  .hist__row {
    grid-template-columns: auto minmax(0, 1fr);
  }

  .hist__side {
    grid-column: 1 / -1;
    grid-template-columns: 1fr auto;
    align-items: center;
    justify-items: stretch;
  }
}

@media (prefers-reduced-motion: reduce) {
  .hist__spin {
    animation: none;
  }
}
</style>
