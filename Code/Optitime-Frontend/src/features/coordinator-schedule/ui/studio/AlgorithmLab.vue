<template>
  <section class="lab" :aria-label="t(`${KEY}.lab.title`)">
    <!-- ============ A generated week, to review ============ -->
    <template v-if="reviewing">
      <header class="lab__result" :class="resultTone">
        <span class="lab__result-icon" aria-hidden="true">
          <i
            :class="
              bent
                ? 'bi bi-exclamation-diamond-fill'
                : complete
                  ? 'bi bi-patch-check-fill'
                  : 'bi bi-puzzle-fill'
            "
          ></i>
        </span>
        <div>
          <h3>{{ resultTitle }}</h3>
          <p>
            {{
              t(`${KEY}.lab.placed`, { placed: placedCount, total: placedCount + unplaced.length })
            }}
            <template v-if="algorithmUsed">
              · {{ t(`${KEY}.lab.algorithms.${algorithmUsed}`) }}</template
            >
          </p>
        </div>
      </header>

      <p v-if="meta.completed_by === 'hybrid'" class="lab__note">
        <i class="bi bi-arrow-left-right" aria-hidden="true"></i>
        {{
          t(
            `${KEY}.lab.${meta.termination_reason === 'memory_exceeded' ? 'completedByHybridLarge' : 'completedByHybrid'}`,
          )
        }}
      </p>
      <p v-if="meta.repair" class="lab__note">
        <i class="bi bi-bandaid" aria-hidden="true"></i>
        {{
          t(`${KEY}.lab.repaired`, { before: meta.repair.hard_before, steps: meta.repair.steps })
        }}
      </p>

      <!-- A run that let a hard rule bend says where it bent (Phase 6, step 7). -->
      <LabBends
        v-if="meta.relaxed"
        :course-name="courseName"
        :day-name="dayName"
        :relaxed="meta.relaxed"
        :room-name="roomName"
      />

      <div v-if="unplaced.length && reviewSuggestions.length" class="lab__retry">
        <span>{{ t(`${KEY}.lab.retry.unplaced`) }}</span>
        <div class="lab__chips">
          <button
            v-for="item in reviewSuggestions"
            :key="item.rule"
            type="button"
            class="lab__chip"
            :disabled="busy || !canRun"
            @click="$emit('retry', item.rule)"
          >
            <i :class="RULE_ICONS[item.rule]" aria-hidden="true"></i>
            {{ t(`${KEY}.lab.relax.rules.${item.rule}`) }}
            <small>{{
              t(countKey(`${KEY}.lab.retry.places`, item.count), { count: item.count })
            }}</small>
          </button>
        </div>
      </div>

      <div class="lab__showing" role="group" :aria-label="t(`${KEY}.lab.showing`)">
        <button
          type="button"
          :class="{ 'is-on': showing === 'generated' }"
          @click="$emit('update:showing', 'generated')"
        >
          <i class="bi bi-stars" aria-hidden="true"></i>{{ t(`${KEY}.lab.showProposal`) }}
        </button>
        <button
          type="button"
          :class="{ 'is-on': showing === 'current' }"
          @click="$emit('update:showing', 'current')"
        >
          <i class="bi bi-clock-history" aria-hidden="true"></i>{{ t(`${KEY}.lab.showCurrent`) }}
        </button>
      </div>

      <dl class="lab__metrics">
        <div
          v-for="row in metrics"
          :key="row.key"
          class="lab__metric"
          :class="row.tone ? `is-${row.tone}` : ''"
        >
          <dt>
            <i v-if="row.icon" :class="row.icon" aria-hidden="true"></i>
            {{ row.label }}
          </dt>
          <dd>{{ row.value }}</dd>
        </div>
      </dl>

      <!-- How the hybrid got there: its three movements, and how the week improved. -->
      <article v-if="phases.length" class="lab__card">
        <h4>{{ t(`${KEY}.lab.phases`) }}</h4>
        <div class="phases" aria-hidden="true">
          <span
            v-for="phase in phases"
            :key="phase.key"
            class="phases__seg"
            :class="`is-${phase.key}`"
            :style="{ flexGrow: Math.max(1, phase.ms) }"
          ></span>
        </div>
        <ul class="phases__legend">
          <li v-for="phase in phases" :key="`l-${phase.key}`">
            <span class="phases__key" :class="`is-${phase.key}`"></span>
            <b>{{ t(`${KEY}.lab.phase.${phase.key}`) }}</b>
            <span>{{ seconds(phase.ms) }}</span>
            <small>{{ phase.detail }}</small>
          </li>
        </ul>
      </article>

      <article v-if="hardMoved || softSeries.length > 1" class="lab__card">
        <h4>{{ t(`${KEY}.lab.convergence`) }}</h4>
        <div class="spark-grid">
          <figure v-if="hardMoved" class="spark">
            <figcaption>{{ t(`${KEY}.lab.hardOverTime`) }}</figcaption>
            <svg
              viewBox="0 0 200 60"
              preserveAspectRatio="none"
              role="img"
              :aria-label="t(`${KEY}.lab.hardOverTime`)"
            >
              <line class="spark__base" x1="0" y1="58" x2="200" y2="58" />
              <polyline class="spark__line" :points="points(hardSeries, 'hard')" />
              <circle
                class="spark__end"
                r="3.5"
                :cx="end(hardSeries, 'hard').x"
                :cy="end(hardSeries, 'hard').y"
              />
            </svg>
            <p class="spark__read">
              {{ hardSeries[0].hard }} → <b>{{ hardSeries[hardSeries.length - 1].hard }}</b>
            </p>
          </figure>
          <figure v-if="softSeries.length > 1" class="spark">
            <figcaption>{{ t(`${KEY}.lab.softOverTime`) }}</figcaption>
            <svg
              viewBox="0 0 200 60"
              preserveAspectRatio="none"
              role="img"
              :aria-label="t(`${KEY}.lab.softOverTime`)"
            >
              <line class="spark__base" x1="0" y1="58" x2="200" y2="58" />
              <polyline class="spark__line" :points="points(softSeries, 'soft')" />
              <circle
                class="spark__end"
                r="3.5"
                :cx="end(softSeries, 'soft').x"
                :cy="end(softSeries, 'soft').y"
              />
            </svg>
            <p class="spark__read">
              {{ round(softSeries[0].soft) }} →
              <b>{{ round(softSeries[softSeries.length - 1].soft) }}</b>
            </p>
          </figure>
        </div>
      </article>

      <LabPreflight v-if="preflight.length" :issues="preflight" />

      <article v-if="unplaced.length" class="lab__card">
        <h4>
          <i class="bi bi-inboxes" aria-hidden="true"></i>
          {{ t(countKey(`${KEY}.lab.unplaced`, unplaced.length), { count: unplaced.length }) }}
        </h4>
        <p class="lab__sub">{{ t(`${KEY}.lab.unplacedHint`) }}</p>
        <ul class="left">
          <li v-for="(row, index) in unplaced" :key="index" class="left__row">
            <span class="left__course">
              <bdi>{{ row.course_code }}</bdi>
              {{ courseName(row) }}
            </span>
            <span class="left__meta">
              {{ teacherName(row) }} · {{ t(`${KEY}.lab.minutes`, { count: row.minutes }) }}
              <template v-if="row.enrollment">
                · {{ t(`${KEY}.lab.seats`, { count: row.enrollment }) }}</template
              >
            </span>
            <span class="left__reasons">
              <span v-for="reason in row.reasons" :key="reason" class="left__reason">
                {{ t(`${KEY}.lab.reasons.${reason}`) }}
              </span>
            </span>
          </li>
        </ul>
      </article>

      <div class="lab__decide">
        <button
          type="button"
          class="lab__btn lab__btn--go"
          :disabled="busy || !canAccept"
          @click="$emit('accept')"
        >
          <i
            :class="busy ? 'bi bi-arrow-repeat lab__spin' : 'bi bi-box-arrow-in-down'"
            aria-hidden="true"
          ></i>
          {{ acceptLabel || t(`${KEY}.lab.accept`) }}
        </button>
        <button type="button" class="lab__btn" :disabled="busy" @click="$emit('discard')">
          <i class="bi bi-x-lg" aria-hidden="true"></i>
          {{ t(`${KEY}.lab.discard`) }}
        </button>
      </div>
    </template>

    <!-- ============ Choosing, and running ============ -->
    <template v-else>
      <header class="lab__head">
        <span class="lab__icon" aria-hidden="true"><i class="bi bi-cpu"></i></span>
        <div>
          <h3>{{ t(`${KEY}.lab.title`) }}</h3>
          <p>{{ t(`${KEY}.lab.subtitle`) }}</p>
        </div>
      </header>

      <div class="lab__algos" role="radiogroup" :aria-label="t(`${KEY}.lab.choose`)">
        <AlgorithmCard
          v-for="value in ALGORITHMS"
          :key="value"
          :best-for="t(`${KEY}.lab.bestFor.${value}`)"
          :best-for-label="t(`${KEY}.lab.bestForLabel`)"
          :description="t(`${KEY}.lab.descriptions.${value}`)"
          :disabled="generating"
          :recommended="value === 'hybrid' ? t(`${KEY}.lab.recommended`) : ''"
          :selected="algorithm === value"
          :title="t(`${KEY}.lab.algorithms.${value}`)"
          :value="value"
          @select="$emit('update:algorithm', $event)"
        />
      </div>

      <slot name="scope"></slot>

      <template v-if="!generating">
        <LabBuildOptions
          :counts="modeCounts"
          :disabled="!canGenerate"
          :pending="countsPending"
          :mode="mode"
          :relax="relax"
          :rules="relaxable"
          @update:mode="$emit('update:mode', $event)"
          @update:relax="$emit('update:relax', $event)"
        />
        <LabReadiness
          :can-check="canGenerate"
          :check="check"
          :course-name="courseName"
          :stale="checkStale"
          @check="$emit('check')"
          @relax="$emit('update:relax', $event)"
        />
      </template>

      <div v-if="generating" class="lab__progress" role="status" aria-live="polite">
        <div class="lab__progress-head">
          <b>{{ t(`${KEY}.lab.algorithms.${algorithm}`) }}</b>
          <span>{{ statusText }}</span>
          <span class="lab__clock" dir="ltr">{{ clock }}</span>
        </div>
        <div class="lab__bar"><span :style="{ width: `${Math.max(4, progress)}%` }"></span></div>
        <LabLive
          v-if="status === 'running' && livePhase"
          :best="best"
          :engine="engine"
          :live="live"
          :phase="livePhase"
        />
        <p class="lab__sub">{{ t(`${KEY}.lab.runningHint.${algorithm}`) }}</p>
        <button
          v-if="canStop"
          type="button"
          class="lab__stop"
          :disabled="stopping"
          @click="$emit('stop')"
        >
          <i
            :class="stopping ? 'bi bi-arrow-repeat lab__spin' : 'bi bi-stop-circle-fill'"
            aria-hidden="true"
          ></i>
          {{ stopping ? t(`${KEY}.lab.stopping`) : t(`${KEY}.lab.stop`) }}
        </button>
      </div>

      <button v-else type="button" class="lab__run" :disabled="!canRun" @click="$emit('run')">
        <i class="bi bi-magic" aria-hidden="true"></i>
        {{ t(`${KEY}.lab.run`) }}
      </button>
      <p v-if="!generating" class="lab__sub">
        <i class="bi bi-info-circle" aria-hidden="true"></i>
        {{ canGenerate ? t(`${KEY}.lab.runHint`) : t(`${KEY}.lab.noPermission`) }}
      </p>

      <div
        v-if="failure && !generating"
        class="lab__fail"
        :class="{ 'lab__fail--note': failure.note }"
        :role="failure.note ? 'status' : 'alert'"
      >
        <i
          :class="failure.note ? 'bi bi-stop-circle' : 'bi bi-exclamation-octagon-fill'"
          aria-hidden="true"
        ></i>
        <span>{{ failure.text }}</span>
      </div>
      <LabPreflight v-if="failure?.preflight?.length && !generating" :issues="failure.preflight" />
      <div v-if="failure && !generating && failureSuggestions.length" class="lab__retry">
        <span>{{ t(`${KEY}.lab.retry.failed`) }}</span>
        <div class="lab__chips">
          <button
            v-for="item in failureSuggestions"
            :key="item.rule"
            type="button"
            class="lab__chip"
            :disabled="!canRun"
            @click="$emit('retry', item.rule)"
          >
            <i :class="RULE_ICONS[item.rule]" aria-hidden="true"></i>
            {{ t(`${KEY}.lab.relax.rules.${item.rule}`) }}
          </button>
        </div>
      </div>

      <LabRunHistory
        v-if="!generating"
        :busy="busy"
        :current-job-id="currentJobId"
        :department-id="departmentId"
        :faculty-id="facultyId"
        :history="history"
        @open="$emit('open-run', $event)"
        @refresh="$emit('refresh-history')"
      />
    </template>
  </section>
</template>

<script setup>
/**
 * The algorithm lab: which algorithm builds the week, running it with its
 * progress in view, and the week it hands back — whole or not, what the
 * search went through to get there, why anything was left out, and what the
 * week asks for that it does not have — to be added to the version or let go.
 */
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { countKey } from '@/lib/countKey'
import AlgorithmCard from '@/features/coordinator-schedule/ui/components/AlgorithmCard.vue'
import LabBends from '@/features/coordinator-schedule/ui/studio/LabBends.vue'
import LabBuildOptions from '@/features/coordinator-schedule/ui/studio/LabBuildOptions.vue'
import LabLive from '@/features/coordinator-schedule/ui/studio/LabLive.vue'
import LabPreflight from '@/features/coordinator-schedule/ui/studio/LabPreflight.vue'
import LabReadiness from '@/features/coordinator-schedule/ui/studio/LabReadiness.vue'
import LabRunHistory from '@/features/coordinator-schedule/ui/studio/LabRunHistory.vue'
import { RULE_ICONS, suggestedRules } from '@/features/coordinator-schedule/lib/relaxRules'
import { numberFormat } from '@/lib/formats'

const KEY = 'pages.timetableStudio'
const ALGORITHMS = ['hybrid', 'genetic', 'backtracking']

const props = defineProps({
  algorithm: { type: String, default: 'hybrid' },
  generating: { type: Boolean, default: false },
  progress: { type: Number, default: 0 },
  status: { type: String, default: '' },
  queuePosition: { type: Number, default: 0 },
  startedAt: { type: Number, default: 0 },
  canRun: { type: Boolean, default: false },
  canGenerate: { type: Boolean, default: false },
  /** { text, preflight } of the last run that gave nothing back. */
  failure: { type: Object, default: null },
  reviewing: { type: Boolean, default: false },
  /** The generated week's own account (the server's `meta`). */
  meta: { type: Object, default: () => ({}) },
  metrics: { type: Array, default: () => [] },
  placedCount: { type: Number, default: 0 },
  algorithmUsed: { type: String, default: '' },
  showing: { type: String, default: 'generated' },
  canAccept: { type: Boolean, default: false },
  acceptLabel: { type: String, default: '' },
  busy: { type: Boolean, default: false },
  /** Whether the run under way can be stopped from here (it is the reader's own). */
  canStop: { type: Boolean, default: false },
  /** A stop was asked for and the server has not answered yet. */
  stopping: { type: Boolean, default: false },
  /* ---- Phase 6, step 7 ---- */
  /** What the run builds: 'all' | 'missing' | 'conflicts' */
  mode: { type: String, default: 'all' },
  /** A hard rule the run may let bend; '' for none. */
  relax: { type: String, default: '' },
  /** How many lectures each choice would place. */
  modeCounts: { type: Object, default: () => ({ all: 0, missing: 0, conflicts: 0 }) },
  /** The counts are not known yet (the sections still to place are being read). */
  countsPending: { type: Boolean, default: false },
  /** The rules that may bend in the run's settings. */
  relaxable: { type: Array, default: () => [] },
  /** The check before a run: { state, data } */
  check: { type: Object, default: () => ({ state: 'idle', data: null }) },
  /** The check was for other choices than the ones made now. */
  checkStale: { type: Boolean, default: false },
  /** The reader's latest runs: { state, items } */
  history: { type: Object, default: () => ({ state: 'idle', items: [] }) },
  facultyId: { type: String, default: '' },
  departmentId: { type: String, default: '' },
  /** The run whose week is under review. */
  currentJobId: { type: String, default: '' },
  /** What the engine is doing while it runs. */
  livePhase: { type: String, default: '' },
  best: { type: Number, default: null },
  live: { type: Array, default: () => [] },
  engine: { type: Object, default: null },
  dayName: { type: Function, default: (day) => day },
  roomName: { type: Function, default: (id) => id },
  courseName: { type: Function, default: (row) => row.course_name },
})

defineEmits([
  'run',
  'stop',
  'accept',
  'discard',
  'update:algorithm',
  'update:showing',
  'update:mode',
  'update:relax',
  'check',
  'retry',
  'open-run',
  'refresh-history',
])

const { t, locale } = useI18n()

const unplaced = computed(() => (Array.isArray(props.meta?.unplaced) ? props.meta.unplaced : []))
const complete = computed(() => props.meta?.complete !== false && !unplaced.value.length)
/** Lectures placed only by bending the rule the run let bend (Phase 6, step 7). */
const bent = computed(() => Number(props.meta?.relaxed?.count) || 0)
const resultTone = computed(() =>
  bent.value ? 'is-bent' : complete.value ? 'is-complete' : 'is-partial',
)
const resultTitle = computed(() => {
  if (bent.value) return t(`${KEY}.lab.${complete.value ? 'bentWeek' : 'bentPartial'}`)
  return complete.value ? t(`${KEY}.lab.complete`) : t(`${KEY}.lab.partial`)
})
const preflight = computed(() => (Array.isArray(props.meta?.preflight) ? props.meta.preflight : []))

/** The rules that would place what the week left out, the most placed first (Phase 6, step 7). */
const reviewSuggestions = computed(() =>
  // Another rule than the one this run let bend: one run bends one rule.
  suggestedRules(unplaced.value, preflight.value, props.relaxable).filter(
    (item) => item.rule !== props.meta?.relaxed?.rule,
  ),
)
const failureSuggestions = computed(() =>
  suggestedRules([], props.failure?.preflight ?? [], props.relaxable),
)
const trajectory = computed(() =>
  Array.isArray(props.meta?.trajectory) ? props.meta.trajectory : [],
)
const hardSeries = computed(() => trajectory.value.filter((point) => Number.isFinite(point.hard)))
const softSeries = computed(() => trajectory.value.filter((point) => Number.isFinite(point.soft)))
/** A line of violations is worth drawing only when there were some to remove. */
const hardMoved = computed(
  () => hardSeries.value.length > 1 && hardSeries.value.some((point) => Number(point.hard) > 0),
)

const phases = computed(() => {
  const raw = props.meta?.phases
  if (!raw || typeof raw !== 'object') return []
  const out = []
  if (raw.build)
    out.push({
      key: 'build',
      ms: raw.build.ms,
      detail: t(`${KEY}.lab.phaseDetail.build`, { hard: raw.build.hard }),
    })
  if (raw.repair) {
    out.push({
      key: 'repair',
      ms: raw.repair.ms,
      detail: t(`${KEY}.lab.phaseDetail.repair`, {
        steps: raw.repair.steps,
        after: raw.repair.hard_after,
      }),
    })
  }
  if (raw.polish) {
    out.push({
      key: 'polish',
      ms: raw.polish.ms,
      detail: t(`${KEY}.lab.phaseDetail.polish`, {
        moves: raw.polish.moves,
        kept: raw.polish.kept,
      }),
    })
  }
  return out
})

function seconds(ms) {
  return numberFormat(locale.value, {
    style: 'unit',
    unit: 'second',
    unitDisplay: 'short',
    maximumFractionDigits: 1,
  }).format(Math.max(0, Number(ms) || 0) / 1000)
}

function round(value) {
  return Math.round((Number(value) || 0) * 10) / 10
}

/** A series as an SVG polyline in a 200×60 box: time across, value down to zero. */
function points(series, field) {
  const last = Math.max(1, series[series.length - 1].t - series[0].t)
  const top = Math.max(1, ...series.map((point) => Number(point[field]) || 0))
  return series
    .map((point) => {
      const x = ((point.t - series[0].t) / last) * 196 + 2
      const y = 58 - ((Number(point[field]) || 0) / top) * 52
      return `${x.toFixed(1)},${y.toFixed(1)}`
    })
    .join(' ')
}

function end(series, field) {
  const [x, y] = points(series, field).split(' ').pop().split(',').map(Number)
  return { x, y }
}

function teacherName(row) {
  return (
    (locale.value === 'ar' ? row.instructor_name : row.instructor_name_en || row.instructor_name) ||
    '—'
  )
}

/* ---- The run's clock --------------------------------------------------------------------- */

const now = ref(Date.now())
let ticker = null
onMounted(() => {
  ticker = setInterval(() => {
    now.value = Date.now()
  }, 1000)
})
onBeforeUnmount(() => clearInterval(ticker))

const clock = computed(() => {
  const total = Math.max(0, Math.round((now.value - (props.startedAt || now.value)) / 1000))
  return `${String(Math.floor(total / 60)).padStart(2, '0')}:${String(total % 60).padStart(2, '0')}`
})

const statusText = computed(() => {
  if (props.status === 'queued') {
    return props.queuePosition > 1
      ? t(`${KEY}.lab.queuedAt`, { position: props.queuePosition })
      : t(`${KEY}.lab.queued`)
  }
  return t(`${KEY}.lab.running`, { percent: Math.round(props.progress) })
})
</script>

<style scoped>
.lab {
  display: grid;
  gap: 12px;
  padding: 14px;
}

.lab__head {
  display: flex;
  align-items: center;
  gap: 12px;
}

.lab__head h3,
.lab__result h3 {
  margin: 0;
  font-size: var(--ot-t-base);
  font-weight: 700;
}

.lab__head p,
.lab__result p {
  margin: 0;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.lab__icon {
  display: grid;
  flex: none;
  place-items: center;
  width: 42px;
  height: 42px;
  border-radius: 14px;
  background: linear-gradient(135deg, var(--ot-brand-500), var(--ot-violet));
  color: #fff;
  font-size: var(--ot-t-lg);
  box-shadow: var(--ot-shadow-glow-soft);
}

.lab__algos {
  display: grid;
  gap: 10px;
}

.lab__run {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  min-height: 46px;
  border: 0;
  border-radius: var(--ot-r-pill);
  background: linear-gradient(120deg, var(--ot-brand-500), var(--ot-violet));
  font: inherit;
  font-size: var(--ot-t-base);
  font-weight: 700;
  color: #fff;
  cursor: pointer;
  box-shadow: var(--ot-shadow-glow);
  transition: transform var(--ot-d-fast) var(--ot-ease);
}

.lab__run:hover:not(:disabled) {
  transform: translateY(-1px);
}

.lab__run:disabled {
  opacity: 0.55;
  cursor: not-allowed;
  box-shadow: none;
}

.lab__run:focus-visible,
.lab__btn:focus-visible,
.lab__showing button:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.lab__sub {
  display: flex;
  align-items: flex-start;
  gap: 6px;
  margin: 0;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  line-height: var(--ot-lh-snug);
  color: var(--ot-text-muted);
}

.lab__progress {
  display: grid;
  gap: 8px;
  padding: 12px;
  border: 1px solid color-mix(in srgb, var(--ot-brand-500) 30%, var(--ot-border));
  border-radius: var(--ot-r-md);
  background: color-mix(in srgb, var(--ot-brand-500) 5%, var(--ot-surface));
}

.lab__progress-head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px 10px;
  font-size: var(--ot-t-sm);
}

.lab__clock {
  margin-inline-start: auto;
  font-weight: 600;
  font-variant-numeric: tabular-nums;
}

.lab__bar {
  height: 8px;
  overflow: hidden;
  border-radius: 4px;
  background: var(--ot-brand-50);
}

.lab__bar span {
  display: block;
  height: 100%;
  border-radius: 4px;
  background: linear-gradient(90deg, var(--ot-brand-500), var(--ot-violet));
  transition: width var(--ot-d-slow) var(--ot-ease-out);
}

.lab__fail {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  padding: 10px 12px;
  border-radius: 12px;
  background: #fff1f2;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: #9f1239;
}

/* A run stopped on purpose is said, not alarmed about. */
.lab__fail--note {
  border: 1px solid var(--ot-border);
  background: var(--ot-surface-2);
  color: var(--ot-text);
}

.lab__fail--note i {
  color: var(--ot-danger);
}

.lab__stop {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  min-height: 40px;
  padding: 0 16px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text);
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    border-color var(--ot-d-fast) var(--ot-ease);
}

.lab__stop i {
  color: var(--ot-danger);
}

.lab__stop:hover:not(:disabled) {
  border-color: color-mix(in srgb, var(--ot-danger) 55%, var(--ot-border));
  background: color-mix(in srgb, var(--ot-danger) 9%, var(--ot-surface));
}

.lab__stop:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.lab__stop:disabled {
  cursor: progress;
  opacity: 0.75;
}

/* ---- The result ----------------------------------------------------------------------------- */

.lab__result {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 12px;
  border-radius: var(--ot-r-md);
}

.lab__result.is-complete {
  background: linear-gradient(120deg, #ecfdf3, var(--ot-surface));
}

.lab__result.is-bent {
  background: linear-gradient(
    120deg,
    color-mix(in srgb, var(--ot-warning) 16%, var(--ot-surface)),
    var(--ot-surface)
  );
}

.is-bent .lab__result-icon {
  background: color-mix(in srgb, var(--ot-warning) 22%, var(--ot-surface));
  color: var(--ot-warning);
}

.lab__result.is-partial {
  background: linear-gradient(120deg, #fff7e6, var(--ot-surface));
}

.lab__result-icon {
  display: grid;
  flex: none;
  place-items: center;
  width: 42px;
  height: 42px;
  border-radius: 14px;
  font-size: var(--ot-t-lg);
}

.is-complete .lab__result-icon {
  background: #d1fadf;
  color: #0ca30c;
}

.is-partial .lab__result-icon {
  background: #ffe9c2;
  color: #b45309;
}

.lab__note {
  display: flex;
  align-items: flex-start;
  gap: 6px;
  margin: 0;
  padding: 8px 10px;
  border-radius: 10px;
  background: var(--ot-surface-2, #f7f8fd);
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.lab__showing {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 3px;
  padding: 3px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-2, #f7f8fd);
}

.lab__showing button {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  min-height: 32px;
  border: 0;
  border-radius: var(--ot-r-pill);
  background: transparent;
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
  cursor: pointer;
}

.lab__showing button.is-on {
  background: var(--ot-surface);
  color: var(--ot-brand-700, #4a32cf);
  box-shadow: 0 2px 8px -3px rgba(40, 30, 120, 0.3);
}

.lab__metrics {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 6px;
  margin: 0;
}

.lab__metric {
  padding: 8px 10px;
  border: 1px solid var(--ot-border);
  border-radius: 10px;
}

.lab__metric dt {
  display: flex;
  align-items: center;
  gap: 4px;
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.lab__metric dd {
  margin: 0;
  font-size: var(--ot-t-base);
  font-weight: 700;
}

.lab__metric.is-good dt i {
  color: #0ca30c;
}

.lab__metric.is-bad dt i {
  color: #d03b3b;
}

.lab__card {
  display: grid;
  gap: 8px;
  padding: 12px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-md);
}

.lab__card h4 {
  display: flex;
  align-items: center;
  gap: 6px;
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 700;
}

/* ---- Phases: one bar, three movements ---------------------------------------------------------- */

.phases {
  display: flex;
  gap: 2px;
  height: 10px;
}

.phases__seg {
  min-width: 6px;
  border-radius: 4px;
}

.phases__seg.is-build,
.phases__key.is-build {
  background: #2a78d6;
}

.phases__seg.is-repair,
.phases__key.is-repair {
  background: #eb6834;
}

.phases__seg.is-polish,
.phases__key.is-polish {
  background: #1baf7a;
}

.phases__legend {
  display: grid;
  gap: 4px;
  margin: 0;
  padding: 0;
  list-style: none;
  font-size: var(--ot-t-xs);
}

.phases__legend li {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px 8px;
}

.phases__legend small {
  color: var(--ot-text-muted);
}

.phases__key {
  width: 12px;
  height: 8px;
  border-radius: 2px;
}

/* ---- Sparklines ------------------------------------------------------------------------------ */

.spark-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 10px;
}

.spark {
  display: grid;
  gap: 4px;
  margin: 0;
}

.spark figcaption {
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.spark svg {
  width: 100%;
  height: 56px;
  overflow: visible;
}

.spark__base {
  stroke: #e1e0d9;
  stroke-width: 1;
}

.spark__line {
  fill: none;
  stroke: #2a78d6;
  stroke-width: 2;
  stroke-linecap: round;
  stroke-linejoin: round;
  vector-effect: non-scaling-stroke;
}

.spark__end {
  fill: #2a78d6;
  stroke: var(--ot-surface);
  stroke-width: 2;
}

.spark__read {
  margin: 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.spark__read b {
  color: var(--ot-text);
}

/* ---- What was left to place ------------------------------------------------------------------- */

.left {
  display: grid;
  gap: 6px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.left__row {
  display: grid;
  gap: 3px;
  padding: 8px 10px;
  border: 1px solid var(--ot-border);
  border-inline-start: 3px solid #f59e0b;
  border-radius: 10px;
}

.left__course {
  font-size: var(--ot-t-xs);
  font-weight: 600;
}

.left__course bdi {
  margin-inline-end: 4px;
  font-weight: 700;
}

.left__meta {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.left__reasons {
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
}

.left__reason {
  padding: 1px 8px;
  border-radius: var(--ot-r-pill);
  background: #fff7e6;
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: #92400e;
}

.lab__retry {
  display: grid;
  gap: 6px;
  padding: 10px 12px;
  border: 1px dashed color-mix(in srgb, var(--ot-warning) 60%, var(--ot-border));
  border-radius: var(--ot-r-md);
  background: color-mix(in srgb, var(--ot-warning) 6%, var(--ot-surface));
  font-size: var(--ot-t-xs);
  font-weight: 600;
}

.lab__chips {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.lab__chip {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  min-height: 32px;
  padding: 0 12px;
  border: 1px solid color-mix(in srgb, var(--ot-warning) 55%, var(--ot-border));
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text);
  cursor: pointer;
}

.lab__chip small {
  font-weight: 600;
  color: var(--ot-text-muted);
}

.lab__chip:disabled {
  opacity: 0.55;
  cursor: not-allowed;
}

.lab__chip:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.lab__decide {
  display: grid;
  grid-template-columns: 1fr auto;
  gap: 8px;
  position: sticky;
  bottom: -14px;
  padding: 10px 0 2px;
  background: linear-gradient(to top, var(--ot-surface) 70%, transparent);
}

.lab__btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  min-height: 40px;
  padding: 0 14px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text);
  cursor: pointer;
}

.lab__btn--go {
  border: 0;
  background: linear-gradient(120deg, var(--ot-brand-500), var(--ot-violet));
  color: #fff;
  box-shadow: var(--ot-shadow-glow-soft);
}

.lab__btn:disabled {
  opacity: 0.55;
  cursor: not-allowed;
}

.lab__spin {
  animation: ot-spin 0.9s linear infinite;
}

@media (prefers-reduced-motion: reduce) {
  .lab__run,
  .lab__bar span {
    transition: none;
  }

  .lab__spin {
    animation: none;
  }
}
</style>
