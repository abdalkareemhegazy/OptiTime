<template>
  <section class="hm">
    <header class="hm__head">
      <div>
        <h2 class="hm__title">{{ t(`${KEY}.heat.title`) }}</h2>
        <p class="hm__hint">{{ t(`${KEY}.heat.hint`, { count: heat.teachers }) }}</p>
      </div>
      <span class="hm__modes" role="radiogroup" :aria-label="t(`${KEY}.heat.modeLabel`)">
        <button
          v-for="item in MODES"
          :key="item"
          type="button"
          class="hm__mode"
          role="radio"
          :class="{ 'is-on': mode === item }"
          :aria-checked="mode === item ? 'true' : 'false'"
          @click="mode = item"
        >
          <i :class="item === 'free' ? 'bi bi-people' : 'bi bi-star'" aria-hidden="true"></i>
          {{ t(`${KEY}.heat.modes.${item}`) }}
        </button>
      </span>
    </header>

    <div
      v-if="heat.rows.length && heat.days.length"
      class="hm__grid"
      :style="{ '--days': heat.days.length }"
    >
      <span class="hm__corner" aria-hidden="true"></span>
      <span v-for="day in heat.days" :key="day" class="hm__day">{{ dayLabels[day] ?? day }}</span>

      <template v-for="row in heat.rows" :key="row.start">
        <span class="hm__time">
          <b>{{ row.start }}</b>
        </span>
        <span
          v-for="cell in row.cells"
          :key="`${cell.day}-${cell.start}`"
          class="hm__cell"
          :class="{ 'is-scarcest': isScarcest(cell) }"
          role="img"
          :aria-label="label(cell)"
          :title="label(cell)"
          :style="{ background: colour(cell), color: ink(cell) }"
        >
          {{ mode === 'free' ? cell.free : cell.preferred }}
        </span>
      </template>
    </div>
    <p v-else class="hm__none">{{ t(`${KEY}.heat.none`) }}</p>

    <footer class="hm__foot">
      <span class="hm__scale" aria-hidden="true">
        <span>{{ mode === 'free' ? t(`${KEY}.heat.few`) : t(`${KEY}.heat.nobody`) }}</span>
        <i class="hm__bar" :class="`is-${mode}`"></i>
        <span>{{ mode === 'free' ? t(`${KEY}.heat.all`) : t(`${KEY}.heat.many`) }}</span>
      </span>
      <span v-if="heat.scarcest && mode === 'free' && heat.teachers" class="hm__scarcest">
        <i class="bi bi-exclamation-diamond" aria-hidden="true"></i>
        {{
          t(`${KEY}.heat.scarcest`, {
            day: dayLabels[heat.scarcest.day] ?? heat.scarcest.day,
            start: heat.scarcest.start,
            free: heat.scarcest.free,
            count: heat.teachers,
          })
        }}
      </span>
    </footer>
  </section>
</template>

<script setup>
/**
 * When the teachers are free between them, step by step across the week:
 * how many are free (not closed) at each step, or how many prefer it. The
 * scarcest step is ringed: a lecture there has the fewest teachers to go to.
 */
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { KEY } from '@/features/availability-overview/lib/overview'

const MODES = ['free', 'preferred']

// Few free → all free: rose to emerald; nobody prefers → many: white to violet.
const FREE_LOW = [254, 205, 211]
const FREE_HIGH = [110, 231, 183]
const PREF_LOW = [248, 250, 252]
const PREF_HIGH = [167, 139, 250]

const props = defineProps({
  /** From heatGrid(). */
  heat: { type: Object, required: true },
  dayLabels: { type: Object, default: () => ({}) },
})

const { t } = useI18n()
const mode = ref('free')

function mix(low, high, share) {
  const s = Math.max(0, Math.min(1, share))
  const [r, g, b] = low.map((value, i) => Math.round(value + (high[i] - value) * s))
  return `rgb(${r}, ${g}, ${b})`
}

function colour(cell) {
  return mode.value === 'free'
    ? mix(FREE_LOW, FREE_HIGH, cell.freeShare)
    : mix(PREF_LOW, PREF_HIGH, Math.min(1, cell.preferredShare * 2.5))
}

function ink(cell) {
  if (mode.value === 'free') return cell.freeShare < 0.5 ? '#9f1239' : '#065f46'
  return cell.preferredShare > 0.25 ? '#4c1d95' : 'var(--ot-text-muted)'
}

function isScarcest(cell) {
  const low = props.heat.scarcest
  return (
    mode.value === 'free' &&
    low &&
    low.day === cell.day &&
    low.start === cell.start &&
    low.freeShare < 1
  )
}

function label(cell) {
  return t(`${KEY}.heat.cell`, {
    day: props.dayLabels[cell.day] ?? cell.day,
    start: cell.start,
    end: cell.end,
    free: cell.free,
    count: props.heat.teachers,
    preferred: cell.preferred,
  })
}
</script>

<style scoped>
.hm {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 12px;
}

.hm__head {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-start;
  justify-content: space-between;
  gap: 10px 16px;
}

.hm__title {
  margin: 0;
  font-size: var(--ot-t-md);
  font-weight: 600;
  color: var(--ot-text);
}

.hm__hint {
  margin: 3px 0 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
  line-height: var(--ot-lh-snug);
}

.hm__modes {
  display: inline-flex;
  padding: 3px;
  border: 1px solid var(--ot-border);
  border-radius: 11px;
  background: var(--ot-surface-3);
}

.hm__mode {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  height: 30px;
  padding: 0 12px;
  border: none;
  border-radius: 8px;
  background: transparent;
  color: var(--ot-text-muted);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  cursor: pointer;
}

.hm__mode.is-on {
  background: var(--ot-surface);
  color: #6d28d9;
  box-shadow: var(--ot-shadow-xs);
}

.hm__mode:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.hm__grid {
  display: grid;
  grid-template-columns: auto repeat(var(--days), minmax(0, 1fr));
  gap: 4px;
}

.hm__corner {
  min-width: 42px;
}

.hm__day {
  padding: 4px 2px 6px;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text);
  text-align: center;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.hm__time {
  display: grid;
  align-content: center;
  min-width: 42px;
  padding-inline-end: 4px;
  text-align: end;
}

.hm__time b {
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: var(--ot-text-muted);
  font-variant-numeric: tabular-nums;
}

.hm__cell {
  display: grid;
  place-items: center;
  min-width: 0;
  min-height: 30px;
  border-radius: 7px;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  font-variant-numeric: tabular-nums;
  transition: background var(--ot-d-base) var(--ot-ease);
}

.hm__cell.is-scarcest {
  box-shadow: 0 0 0 2px #be123c;
}

.hm__none {
  margin: 0;
  padding: 14px;
  border: 1px dashed var(--ot-border-strong);
  border-radius: 10px;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.hm__foot {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 8px 16px;
}

.hm__scale {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: var(--ot-text-faint);
}

.hm__bar {
  width: 120px;
  height: 8px;
  border-radius: 99px;
}

.hm__bar.is-free {
  background: linear-gradient(90deg, rgb(254, 205, 211), rgb(110, 231, 183));
}

.hm__bar.is-preferred {
  background: linear-gradient(90deg, rgb(248, 250, 252), rgb(167, 139, 250));
}

html[dir='rtl'] .hm__bar.is-free {
  background: linear-gradient(270deg, rgb(254, 205, 211), rgb(110, 231, 183));
}

html[dir='rtl'] .hm__bar.is-preferred {
  background: linear-gradient(270deg, rgb(248, 250, 252), rgb(167, 139, 250));
}

.hm__scarcest {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: #be123c;
}

@media (max-width: 700px) {
  .hm__grid {
    gap: 3px;
  }

  .hm__corner,
  .hm__time {
    min-width: 32px;
  }

  .hm__day {
    font-size: var(--ot-t-2xs);
  }

  .hm__cell {
    min-height: 26px;
    font-size: var(--ot-t-2xs);
  }
}
</style>
