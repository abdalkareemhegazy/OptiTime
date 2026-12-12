<template>
  <div class="pw">
    <ReportTotals :items="totalItems" />

    <p class="pw__hint">{{ t(`${KEY}.peaks.hint`) }}</p>

    <ul class="rows">
      <li
        v-for="(row, index) in windows"
        :key="`${row.day}-${row.start}-${row.end}`"
        class="row"
        :class="{ 'is-top': index === 0 }"
        :style="{ '--i': index }"
      >
        <span class="row__when">
          <span class="row__day">{{ t(`common.days.${dayKey(row.day)}`) }}</span>
          <!-- Isolated, or the two clock runs read end-first in Arabic. -->
          <span class="row__time" dir="ltr">{{ row.start }}–{{ row.end }}</span>
        </span>

        <span class="row__meter">
          <span class="row__fill" :style="{ '--w': `${barHeight(row.concurrent, top)}%` }"></span>
        </span>

        <span class="row__count" dir="ltr">{{ row.concurrent }}</span>

        <span class="row__facts">
          <span class="row__fact">
            <span dir="ltr">{{ row.roomsUsed }}/{{ row.roomsTotal }}</span>
            {{ t(`${KEY}.peaks.rooms`) }}
          </span>
          <span class="row__fact">
            <span dir="ltr">{{ row.instructors }}</span>
            {{ t(`${KEY}.peaks.instructors`) }}
          </span>
          <span class="row__fact">
            <span dir="ltr">{{ row.seats }}</span>
            {{ t(`${KEY}.peaks.seats`) }}
          </span>
        </span>
      </li>
    </ul>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import ReportTotals from '@/features/management-reports/ui/components/ReportTotals.vue'
import {
  barHeight,
  dayKey,
  peakOf,
  percent,
} from '@/features/management-reports/lib/managementWeek'

const KEY = 'pages.managementReports'

const props = defineProps({
  windows: { type: Array, default: () => [] },
  totals: { type: Object, default: null },
})

const { t } = useI18n()

const top = computed(() => peakOf(props.windows, 'concurrent'))

const totalItems = computed(() => {
  const busiest = props.totals?.busiest ?? null
  const day = `${busiest?.day ?? ''}`
  return [
    {
      key: 'peak',
      label: t(`${KEY}.peaks.totals.peak`),
      value: `${busiest?.concurrent ?? 0}`,
      hint: day ? t(`common.days.${dayKey(day)}`) : '',
    },
    {
      key: 'when',
      label: t(`${KEY}.peaks.totals.when`),
      value: busiest ? `${busiest.start}–${busiest.end}` : '—',
    },
    {
      key: 'rooms',
      label: t(`${KEY}.peaks.totals.rooms`),
      value: busiest ? `${busiest.rooms_used}/${busiest.rooms_total}` : '—',
    },
    {
      key: 'load',
      label: t(`${KEY}.peaks.totals.load`),
      value: `${percent(busiest?.load_rate)}%`,
      warn: percent(busiest?.load_rate) >= 85,
    },
  ]
})
</script>

<style scoped>
.pw {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 14px;
}

.pw__hint {
  margin: 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
}

.rows {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  margin: 0;
  padding: 0;
  list-style: none;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
  overflow: hidden;
}

.row {
  display: grid;
  grid-template-columns: minmax(0, 1.1fr) minmax(90px, 1fr) auto;
  grid-template-areas: 'when meter count' 'facts facts facts';
  align-items: center;
  gap: 6px 14px;
  padding: 12px 16px;
  border-top: 1px solid var(--ot-border-soft);
  animation: row-in 460ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--i) * 45ms);
}

.row:first-child {
  border-top: none;
}

.row.is-top {
  background: color-mix(in srgb, var(--ot-violet) 5%, transparent);
}

@keyframes row-in {
  from {
    opacity: 0;
    transform: translateY(6px);
  }
}

.row__when {
  grid-area: when;
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 3px 10px;
  min-width: 0;
}

.row__day {
  font-size: var(--ot-t-sm);
  font-weight: 800;
  color: var(--ot-text);
}

.row__time {
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: var(--ot-text-muted);
  font-variant-numeric: tabular-nums;
}

.row__meter {
  grid-area: meter;
  height: 8px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  overflow: hidden;
}

.row__fill {
  display: block;
  width: var(--w);
  height: 100%;
  border-radius: var(--ot-r-pill);
  background: linear-gradient(90deg, var(--ot-brand-400), var(--ot-violet));
  animation: fill-in 760ms var(--ot-ease-out) backwards;
}

@keyframes fill-in {
  from {
    width: 0;
  }
}

.row__count {
  grid-area: count;
  min-width: 34px;
  font-size: var(--ot-t-md);
  font-weight: 800;
  text-align: end;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.row.is-top .row__count {
  color: #7e22ce;
}

.row__facts {
  grid-area: facts;
  display: flex;
  flex-wrap: wrap;
  gap: 3px 16px;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.row__fact span {
  font-weight: 800;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

@media (max-width: 640px) {
  .row {
    grid-template-columns: minmax(0, 1fr) auto;
    grid-template-areas: 'when count' 'meter meter' 'facts facts';
  }
}

@media (prefers-reduced-motion: reduce) {
  .row,
  .row__fill {
    animation: none;
  }
}
</style>
