<template>
  <div class="mw">
    <ol class="mw__chart">
      <li
        v-for="(row, index) in week"
        :key="row.day"
        class="bar"
        :class="{ 'is-top': row.day === busiest, 'is-closed': !row.scheduled }"
        :style="{ '--i': index }"
      >
        <span class="bar__value" :class="{ 'is-zero': !row.hours }" dir="ltr">
          {{ hours(row.hours) }}
        </span>
        <span class="bar__track">
          <span class="bar__fill" :style="{ '--h': `${barHeight(row.hours, peak)}%` }"></span>
        </span>
        <span class="bar__day">{{ t(`common.days.${dayKey(row.day)}`) }}</span>
        <span class="bar__count">{{ t(`${KEY}.week.sessions`, { count: row.sessions }) }}</span>
      </li>
    </ol>

    <p class="mw__scale">{{ t(`${KEY}.week.scale`) }}</p>

    <!-- The tightest moment of the week, which nothing anywhere used to say. -->
    <div v-if="peakWindow" class="pk">
      <span class="pk__icon"><i class="bi bi-activity" aria-hidden="true"></i></span>
      <span class="pk__body">
        <span class="pk__title">{{ t(`${KEY}.week.peakTitle`) }}</span>
        <span class="pk__line">
          {{ t(`common.days.${dayKey(peakWindow.day)}`) }}
          <!-- Isolated, or the two clock runs read end-first in Arabic. -->
          <span dir="ltr">{{ peakWindow.start }}–{{ peakWindow.end }}</span>
        </span>
      </span>
      <span class="pk__figure">
        <span class="pk__count" dir="ltr">{{ peakWindow.concurrent }}</span>
        <span class="pk__hint">
          <!-- Isolated: a fraction inside Arabic text is reordered by the bidi
               algorithm and would read bottom-first. -->
          <span dir="ltr">{{ peakWindow.roomsUsed }}/{{ peakWindow.roomsTotal }}</span>
          {{ t(`${KEY}.week.peakRooms`) }}
        </span>
      </span>
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { barHeight, dayKey, hours } from '@/features/management-reports/lib/managementWeek'

const KEY = 'pages.dashboard.management'

const props = defineProps({
  /** Every open day, in week order, even the ones with nothing on them. */
  week: { type: Array, default: () => [] },
  /** The tallest reading, so one busy day does not flatten the rest. */
  peak: { type: Number, default: 0 },
  /** The busiest window of the week, already measured by the server. */
  peakWindow: { type: Object, default: null },
})

const { t } = useI18n()

const busiest = computed(() => {
  let top = null
  for (const row of props.week) {
    if (!top || row.hours > top.hours) top = row
  }
  return top && top.hours > 0 ? top.day : ''
})
</script>

<style scoped>
.mw {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 12px;
}

.mw__chart {
  display: grid;
  grid-auto-flow: column;
  grid-auto-columns: minmax(0, 1fr);
  gap: 6px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.bar {
  display: grid;
  grid-template-rows: auto 1fr auto auto;
  gap: 5px;
  justify-items: center;
  min-width: 0;
  animation: bar-in 520ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--i) * 60ms);
}

@keyframes bar-in {
  from {
    opacity: 0;
    transform: translateY(8px);
  }
}

.bar__value {
  font-size: 0.66rem;
  font-weight: 800;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.bar__value.is-zero {
  color: var(--ot-text-faint);
}

.bar__track {
  position: relative;
  display: block;
  width: 100%;
  max-width: 46px;
  height: 108px;
  border-radius: var(--ot-r-sm);
  background: var(--ot-surface-3);
  overflow: hidden;
}

.bar__fill {
  position: absolute;
  inset-inline: 0;
  bottom: 0;
  height: var(--h);
  border-radius: var(--ot-r-sm);
  background: linear-gradient(180deg, var(--ot-brand-400), var(--ot-brand-600));
  box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.4);
  animation: bar-grow 700ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--i) * 60ms + 120ms);
}

@keyframes bar-grow {
  from {
    height: 0;
  }
}

.bar.is-top .bar__fill {
  background: linear-gradient(180deg, var(--ot-violet), var(--ot-brand-600));
}

.bar.is-closed .bar__track {
  background: repeating-linear-gradient(
    135deg,
    var(--ot-surface-3) 0 6px,
    var(--ot-surface-2) 6px 12px
  );
}

.bar__day {
  font-size: 0.64rem;
  font-weight: 800;
  color: var(--ot-text);
  text-align: center;
}

.bar.is-top .bar__day {
  color: var(--ot-brand-700);
}

.bar__count {
  font-size: 0.6rem;
  font-weight: 700;
  color: var(--ot-text-faint);
  text-align: center;
}

.mw__scale {
  margin: 0;
  font-size: 0.62rem;
  color: var(--ot-text-faint);
}

/* ---- The peak ------------------------------------------------------------ */

.pk {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 11px 14px;
  border: 1px solid color-mix(in srgb, var(--ot-violet) 24%, transparent);
  border-radius: var(--ot-r-md);
  background: color-mix(in srgb, var(--ot-violet) 6%, var(--ot-surface));
}

.pk__icon {
  flex: none;
  display: grid;
  place-items: center;
  width: 32px;
  height: 32px;
  border-radius: var(--ot-r-sm);
  background: color-mix(in srgb, var(--ot-violet) 16%, transparent);
  color: #7e22ce;
  font-size: 14px;
}

.pk__body {
  flex: 1 1 auto;
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 1px;
  min-width: 0;
}

.pk__title {
  font-size: 0.62rem;
  font-weight: 700;
  color: var(--ot-text-faint);
}

.pk__line {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 3px 8px;
  font-size: var(--ot-t-sm);
  font-weight: 800;
  color: var(--ot-text);
}

.pk__figure {
  flex: none;
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  justify-items: end;
  gap: 1px;
  text-align: end;
}

.pk__count {
  font-size: var(--ot-t-md);
  font-weight: 800;
  line-height: 1;
  color: #7e22ce;
  font-variant-numeric: tabular-nums;
}

.pk__hint {
  font-size: 0.6rem;
  font-weight: 700;
  color: var(--ot-text-muted);
}

@media (max-width: 560px) {
  .mw__chart {
    gap: 4px;
  }

  .bar__track {
    height: 88px;
  }

  .bar__count {
    display: none;
  }
}

@media (prefers-reduced-motion: reduce) {
  .bar,
  .bar__fill {
    animation: none;
  }
}
</style>
