<template>
  <div class="ws">
    <ReportTotals :items="totalItems" />

    <!-- Hours by day -->
    <section class="block">
      <h3 class="block__title">{{ t(`${KEY}.week.byDayTitle`) }}</h3>
      <p class="block__hint">{{ t(`${KEY}.week.byDayHint`) }}</p>

      <ol class="days">
        <li
          v-for="(row, index) in week"
          :key="row.day"
          class="day"
          :class="{ 'is-top': row.day === busiest, 'is-closed': !row.scheduled }"
          :style="{ '--i': index }"
        >
          <span class="day__name">{{ t(`common.days.${dayKey(row.day)}`) }}</span>
          <span class="day__track">
            <span class="day__fill" :style="{ '--w': `${barHeight(row.hours, top)}%` }"></span>
          </span>
          <span class="day__hours" dir="ltr">{{ hours(row.hours) }}</span>
          <span class="day__meta">
            {{ t(`${KEY}.week.dayMeta`, { sessions: row.sessions, rooms: row.rooms }) }}
          </span>
        </li>
      </ol>
    </section>

    <!-- What is live in each hour of the teaching day -->
    <section class="block">
      <h3 class="block__title">{{ t(`${KEY}.week.byHourTitle`) }}</h3>
      <p class="block__hint">{{ t(`${KEY}.week.byHourHint`) }}</p>

      <ol class="hours">
        <li
          v-for="(slot, index) in hourProfile"
          :key="slot.start"
          class="hour"
          :style="{ '--i': index }"
        >
          <span class="hour__bar" :style="{ '--h': `${barHeight(slot.sessions, hourTop)}%` }">
            <span class="hour__count" :class="{ 'is-zero': !slot.sessions }">
              {{ slot.sessions }}
            </span>
          </span>
          <!-- Isolated: an hour label inside Arabic reads end-first otherwise. -->
          <span class="hour__label" dir="ltr">{{ slot.start }}</span>
        </li>
      </ol>
    </section>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import ReportTotals from '@/features/management-reports/ui/components/ReportTotals.vue'
import { barHeight, dayKey, hours, peakOf } from '@/features/management-reports/lib/managementWeek'

const KEY = 'pages.managementReports'

const props = defineProps({
  week: { type: Array, default: () => [] },
  hourProfile: { type: Array, default: () => [] },
  totals: { type: Object, default: null },
})

const { t } = useI18n()

const top = computed(() => peakOf(props.week, 'hours'))
const hourTop = computed(() => peakOf(props.hourProfile, 'sessions'))

const busiest = computed(() => {
  let best = null
  for (const row of props.week) {
    if (!best || row.hours > best.hours) best = row
  }
  return best && best.hours > 0 ? best.day : ''
})

const totalItems = computed(() => {
  const totals = props.totals ?? {}
  const busiestDay = `${totals.busiest_day ?? ''}`
  return [
    {
      key: 'hours',
      label: t(`${KEY}.week.totals.hours`),
      value: hours(totals.hours),
    },
    {
      key: 'sessions',
      label: t(`${KEY}.week.totals.sessions`),
      value: `${totals.sessions ?? 0}`,
    },
    {
      key: 'busiest',
      label: t(`${KEY}.week.totals.busiest`),
      value: busiestDay ? t(`common.days.${dayKey(busiestDay)}`) : '—',
      text: true,
    },
    {
      key: 'days',
      label: t(`${KEY}.week.totals.days`),
      value: `${props.week.filter((row) => row.scheduled).length}`,
    },
  ]
})
</script>

<style scoped>
.ws {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 14px;
}

.block {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 4px;
  padding: 15px 17px 18px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
}

.block__title {
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 800;
  color: var(--ot-text);
}

.block__hint {
  margin: 0 0 8px;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

/* ---- Hours by day -------------------------------------------------------- */

.days {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  margin: 0;
  padding: 0;
  list-style: none;
}

.day {
  display: grid;
  grid-template-columns: minmax(74px, auto) minmax(0, 1fr) auto;
  grid-template-areas: 'name track hours' '. meta meta';
  align-items: center;
  gap: 3px 12px;
  padding: 9px 0;
  border-top: 1px solid var(--ot-border-soft);
  animation: row-in 460ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--i) * 55ms);
}

.day:first-child {
  border-top: none;
}

@keyframes row-in {
  from {
    opacity: 0;
    transform: translateY(6px);
  }
}

.day__name {
  grid-area: name;
  font-size: var(--ot-t-xs);
  font-weight: 800;
  color: var(--ot-text);
}

.day.is-top .day__name {
  color: var(--ot-brand-700);
}

.day__track {
  grid-area: track;
  height: 12px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  overflow: hidden;
}

.day.is-closed .day__track {
  background: repeating-linear-gradient(
    135deg,
    var(--ot-surface-3) 0 6px,
    var(--ot-surface-2) 6px 12px
  );
}

.day__fill {
  display: block;
  width: var(--w);
  height: 100%;
  border-radius: var(--ot-r-pill);
  background: linear-gradient(90deg, var(--ot-brand-400), var(--ot-brand-600));
  animation: fill-in 780ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--i) * 55ms);
}

.day.is-top .day__fill {
  background: linear-gradient(90deg, var(--ot-violet), var(--ot-brand-600));
}

@keyframes fill-in {
  from {
    width: 0;
  }
}

.day__hours {
  grid-area: hours;
  min-width: 38px;
  font-size: var(--ot-t-sm);
  font-weight: 800;
  text-align: end;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.day__meta {
  grid-area: meta;
  font-size: 0.64rem;
  color: var(--ot-text-faint);
}

/* ---- Hour of day --------------------------------------------------------- */

.hours {
  display: grid;
  grid-auto-flow: column;
  grid-auto-columns: minmax(0, 1fr);
  align-items: end;
  gap: 5px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.hour {
  display: grid;
  grid-template-rows: 96px auto;
  justify-items: center;
  gap: 6px;
  min-width: 0;
}

.hour__bar {
  position: relative;
  display: flex;
  align-items: flex-start;
  justify-content: center;
  align-self: end;
  width: 100%;
  max-width: 40px;
  height: var(--h);
  min-height: 3px;
  border-radius: var(--ot-r-xs) var(--ot-r-xs) 0 0;
  background: linear-gradient(180deg, var(--ot-cyan-soft), var(--ot-cyan));
  animation: hour-grow 640ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--i) * 45ms);
}

@keyframes hour-grow {
  from {
    height: 0;
  }
}

.hour__count {
  position: absolute;
  bottom: calc(100% + 3px);
  font-size: 0.6rem;
  font-weight: 800;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.hour__count.is-zero {
  color: var(--ot-text-faint);
}

.hour__label {
  font-size: 0.58rem;
  font-weight: 700;
  color: var(--ot-text-faint);
  font-variant-numeric: tabular-nums;
}

@media (max-width: 640px) {
  .day {
    grid-template-columns: minmax(62px, auto) minmax(0, 1fr) auto;
  }

  .hour {
    grid-template-rows: 72px auto;
  }

  .hour__label {
    font-size: 0.5rem;
  }
}

@media (prefers-reduced-motion: reduce) {
  .day,
  .day__fill,
  .hour__bar {
    animation: none;
  }
}
</style>
