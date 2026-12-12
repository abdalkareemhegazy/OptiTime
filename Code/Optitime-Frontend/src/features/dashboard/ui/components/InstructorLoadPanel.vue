<template>
  <div class="ld">
    <!-- The week's teaching against what was agreed -->
    <div class="ld__head">
      <span class="ld__hours">
        <b>{{ workload.hours }}</b>
        <small>{{ t(`${KEY}.load.hours`) }}</small>
      </span>

      <span v-if="workload.range" class="ld__verdict" :class="`ld__verdict--${verdict}`">
        <i :class="VERDICT_ICONS[verdict]" aria-hidden="true"></i>
        {{ t(`${KEY}.load.${verdict}`, { min: workload.range.min, max: workload.range.max }) }}
      </span>
      <span v-else class="ld__verdict ld__verdict--none">
        {{ t(`${KEY}.load.noRange`) }}
      </span>
    </div>

    <!-- Where the week sits between the least and the most agreed -->
    <div v-if="workload.range" class="ld__meter">
      <div class="ld__track">
        <span
          class="ld__fill"
          :class="`ld__fill--${verdict}`"
          :style="{ '--pct': `${workload.fill}%` }"
        ></span>
        <span
          class="ld__mark"
          :style="{ '--at': `${minMark}%` }"
          :title="t(`${KEY}.load.least`, { min: workload.range.min })"
        ></span>
      </div>
      <p class="ld__scale">
        <span>{{ t(`${KEY}.load.least`, { min: workload.range.min }) }}</span>
        <span>{{ t(`${KEY}.load.most`, { max: workload.range.max }) }}</span>
      </p>
    </div>

    <!-- What the week is made of -->
    <ul class="ld__facts">
      <li v-for="fact in facts" :key="fact.key">
        <strong>{{ fact.value }}</strong>
        <span>{{ fact.label }}</span>
      </li>
    </ul>

    <!-- How it falls across the days -->
    <ul v-if="perDay.length" class="ld__days">
      <li v-for="row in perDay" :key="row.day" class="dayrow">
        <span class="dayrow__name">{{ dayLabels[row.day] ?? row.day }}</span>
        <span class="dayrow__track">
          <span class="dayrow__fill" :style="{ '--pct': `${percent(row.count)}%` }"></span>
        </span>
        <span class="dayrow__count">{{ row.count }}</span>
      </li>
    </ul>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

const KEY = 'pages.dashboard.instructor'

const VERDICT_ICONS = {
  under: 'bi bi-arrow-down-circle',
  within: 'bi bi-check2-circle',
  over: 'bi bi-exclamation-triangle-fill',
}

const props = defineProps({
  /** Hours, counts, and the range this teacher agreed to. */
  workload: { type: Object, required: true },
  /** Lectures per day, only the days that have any. */
  perDay: { type: Array, default: () => [] },
  /** Short day value → the name to show. */
  dayLabels: { type: Object, default: () => ({}) },
})

const { t } = useI18n()

const verdict = computed(() => {
  if (props.workload.over) return 'over'
  if (props.workload.under) return 'under'
  return 'within'
})

/** Where the agreed minimum sits along the bar, which runs to the maximum. */
const minMark = computed(() => {
  const { range } = props.workload
  if (!range || !range.max) return 0
  return Math.max(0, Math.min(100, Math.round((range.min / range.max) * 100)))
})

const facts = computed(() => [
  { key: 'lectures', value: props.workload.lectures, label: t(`${KEY}.load.lectures`) },
  { key: 'courses', value: props.workload.courses, label: t(`${KEY}.load.courses`) },
  { key: 'students', value: props.workload.students, label: t(`${KEY}.load.students`) },
  { key: 'rooms', value: props.workload.rooms, label: t(`${KEY}.load.rooms`) },
])

const busiest = computed(() => Math.max(1, ...props.perDay.map((row) => row.count)))

function percent(count) {
  return Math.max(6, Math.round((count / busiest.value) * 100))
}
</script>

<style scoped>
.ld {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 14px;
}

.ld__head {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  justify-content: space-between;
  gap: 8px 14px;
}

.ld__hours {
  display: inline-flex;
  align-items: baseline;
  gap: 6px;
}

.ld__hours b {
  font-size: 1.7rem;
  font-weight: 900;
  line-height: 1;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.ld__hours small {
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: var(--ot-text-faint);
}

.ld__verdict {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 3px 11px;
  border-radius: var(--ot-r-pill);
  font-size: var(--ot-t-xs);
  font-weight: 800;
}

.ld__verdict i {
  font-size: 11px;
}

.ld__verdict--within {
  background: color-mix(in srgb, var(--ot-emerald) 15%, transparent);
  color: #047857;
}

.ld__verdict--under {
  background: color-mix(in srgb, var(--ot-cyan) 16%, transparent);
  color: #0e7490;
}

.ld__verdict--over {
  background: color-mix(in srgb, var(--ot-amber) 20%, transparent);
  color: #92400e;
}

.ld__verdict--none {
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
}

/* ---- Between the least and the most ---------------------------------------------- */

.ld__track {
  position: relative;
  height: 10px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  overflow: hidden;
}

.ld__fill {
  display: block;
  height: 100%;
  width: var(--pct);
  border-radius: inherit;
  background: linear-gradient(90deg, var(--ot-emerald), #34d399);
  transform-origin: left center;
  animation: grow 900ms var(--ot-ease-out) both 250ms;
}

html[dir='rtl'] .ld__fill {
  transform-origin: right center;
}

.ld__fill--under {
  background: linear-gradient(90deg, var(--ot-cyan), #67e8f9);
}

.ld__fill--over {
  background: linear-gradient(90deg, #f59e0b, #fbbf24);
}

@keyframes grow {
  from {
    transform: scaleX(0);
  }
}

/* The least that was agreed, marked on the bar. */
.ld__mark {
  position: absolute;
  inset-block: -2px;
  inset-inline-start: var(--at);
  width: 2px;
  background: var(--ot-text-faint);
  opacity: 0.7;
}

.ld__scale {
  display: flex;
  justify-content: space-between;
  gap: 10px;
  margin: 6px 0 0;
  font-size: 0.62rem;
  color: var(--ot-text-faint);
}

/* ---- What the week is made of ------------------------------------------------------ */

.ld__facts {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 1px;
  margin: 0;
  padding: 0;
  list-style: none;
  border-radius: var(--ot-r-md);
  background: var(--ot-border-soft);
  overflow: hidden;
}

.ld__facts li {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 1px;
  padding: 9px 12px;
  background: var(--ot-surface);
}

.ld__facts strong {
  font-size: var(--ot-t-md);
  font-weight: 900;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.ld__facts span {
  font-size: 0.62rem;
  color: var(--ot-text-faint);
}

/* ---- Across the days ---------------------------------------------------------------- */

.ld__days {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 7px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.dayrow {
  display: flex;
  align-items: center;
  gap: 10px;
}

.dayrow__name {
  flex: none;
  min-width: 58px;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: var(--ot-text-muted);
}

.dayrow__track {
  flex: 1;
  height: 8px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  overflow: hidden;
}

.dayrow__fill {
  display: block;
  height: 100%;
  width: var(--pct);
  border-radius: inherit;
  background: linear-gradient(90deg, var(--ot-brand-400), var(--ot-brand-600));
}

.dayrow__count {
  flex: none;
  min-width: 16px;
  font-size: var(--ot-t-xs);
  font-weight: 800;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
  text-align: end;
}

@media (max-width: 560px) {
  .ld__facts {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

@media (prefers-reduced-motion: reduce) {
  .ld__fill {
    animation: none;
  }
}
</style>
