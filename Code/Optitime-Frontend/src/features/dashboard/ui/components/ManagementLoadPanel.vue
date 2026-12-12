<template>
  <div class="ml">
    <!-- How the teaching staff are spread, as one bar rather than four numbers -->
    <div class="split">
      <span
        v-for="band in bands"
        :key="band.key"
        class="split__band"
        :class="`is-${band.key}`"
        :style="{ '--w': `${band.share}%` }"
        :title="band.label"
      ></span>
    </div>

    <ul class="legend">
      <li v-for="band in bands" :key="band.key" class="legend__item" :class="`is-${band.key}`">
        <span class="legend__dot" aria-hidden="true"></span>
        <span class="legend__label">{{ band.label }}</span>
        <span class="legend__count" dir="ltr">{{ band.count }}</span>
      </li>
    </ul>

    <p class="ml__average">
      {{ t(`${KEY}.load.average`) }}
      <strong dir="ltr">{{ hours(instructors.averageHours) }}</strong>
      <span class="ml__of">{{ t(`${KEY}.load.averageOf`, { count: instructors.teaching }) }}</span>
    </p>

    <ul v-if="instructors.busiest.length" class="who">
      <li
        v-for="(row, index) in instructors.busiest"
        :key="row.id"
        class="who__row"
        :class="`is-${row.state}`"
        :style="{ '--i': index }"
      >
        <span class="who__name">{{ row.name || t(`${KEY}.load.unnamed`) }}</span>
        <span class="who__meter" aria-hidden="true">
          <span class="who__fill" :style="{ '--w': `${share(row)}%` }"></span>
        </span>
        <span class="who__hours" dir="ltr">
          {{ hours(row.hours) }}<small v-if="row.max">/{{ row.max }}</small>
        </span>
      </li>
    </ul>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { hours } from '@/features/management-reports/lib/managementWeek'

const KEY = 'pages.dashboard.management'

const props = defineProps({
  /** The normalized instructor block of the overview. */
  instructors: { type: Object, required: true },
})

const { t } = useI18n()

const bands = computed(() => {
  const source = props.instructors
  const total = Math.max(1, source.total)
  const raw = [
    { key: 'over', count: source.over },
    { key: 'ok', count: source.ok },
    { key: 'under', count: source.under },
    { key: 'idle', count: source.idle },
  ]
  return raw.map((band) => ({
    ...band,
    label: t(`${KEY}.load.bands.${band.key}`),
    share: Math.round((band.count / total) * 100),
  }))
})

/** A bar against the teacher's own ceiling, or against the busiest if none. */
function share(row) {
  const ceiling =
    row.max > 0 ? row.max : Math.max(...props.instructors.busiest.map((r) => r.hours), 1)
  if (!ceiling) return 0
  return Math.max(4, Math.min(100, Math.round((row.hours / ceiling) * 100)))
}
</script>

<style scoped>
.ml {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 12px;
}

.split {
  display: flex;
  height: 12px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  overflow: hidden;
}

.split__band {
  width: var(--w);
  animation: band-in 720ms var(--ot-ease-out) backwards;
}

@keyframes band-in {
  from {
    width: 0;
  }
}

.split__band.is-over {
  background: var(--ot-amber);
}

.split__band.is-ok {
  background: var(--ot-brand-500);
}

.split__band.is-under {
  background: var(--ot-cyan);
}

.split__band.is-idle {
  background: var(--ot-border-strong);
}

.legend {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 16px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.legend__item {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.legend__dot {
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background: var(--ot-border-strong);
}

.legend__item.is-over .legend__dot {
  background: var(--ot-amber);
}

.legend__item.is-ok .legend__dot {
  background: var(--ot-brand-500);
}

.legend__item.is-under .legend__dot {
  background: var(--ot-cyan);
}

.legend__count {
  font-weight: 800;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.ml__average {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 4px 8px;
  margin: 0;
  padding-top: 10px;
  border-top: 1px solid var(--ot-border-soft);
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.ml__average strong {
  font-size: var(--ot-t-sm);
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.ml__of {
  color: var(--ot-text-faint);
}

/* ---- The heaviest weeks -------------------------------------------------- */

.who {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  margin: 0;
  padding: 0;
  list-style: none;
}

.who__row {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 8px 2px;
  border-top: 1px solid var(--ot-border-soft);
  animation: who-in 420ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--i) * 50ms);
}

@keyframes who-in {
  from {
    opacity: 0;
    transform: translateY(5px);
  }
}

.who__name {
  flex: 1 1 42%;
  min-width: 0;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: var(--ot-text);
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.who__meter {
  flex: 1 1 34%;
  height: 5px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  overflow: hidden;
}

.who__fill {
  display: block;
  width: var(--w);
  height: 100%;
  border-radius: var(--ot-r-pill);
  background: var(--ot-brand-500);
}

.who__row.is-over .who__fill {
  background: var(--ot-amber);
}

.who__row.is-under .who__fill {
  background: var(--ot-cyan);
}

.who__hours {
  flex: none;
  font-size: var(--ot-t-xs);
  font-weight: 800;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.who__hours small {
  font-weight: 700;
  color: var(--ot-text-faint);
}

@media (max-width: 560px) {
  .who__meter {
    display: none;
  }
}

@media (prefers-reduced-motion: reduce) {
  .split__band,
  .who__row {
    animation: none;
  }
}
</style>
