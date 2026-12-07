<template>
  <div class="ag">
    <!-- What the colours mean -->
    <p class="ag__legend">
      <span v-for="state in LEGEND" :key="state" class="ag__key">
        <i class="ag__swatch" :class="`ag__swatch--${state}`"></i>
        {{ t(`${KEY}.states.${state}`) }}
      </span>
    </p>

    <div
      class="ag__grid"
      :style="{ '--days': days.length }"
      role="group"
      :aria-label="t(`${KEY}.grid.label`)"
    >
      <!-- Corner, then a heading per day -->
      <span class="ag__corner" aria-hidden="true"></span>
      <button
        v-for="day in days"
        :key="day"
        type="button"
        class="ag__day"
        :disabled="disabled"
        :title="t(`${KEY}.grid.dayAction`, { day: dayLabels[day] ?? day })"
        @click="$emit('day', day, dayIsClear(day) ? 'unavailable' : 'free')"
      >
        <span class="ag__day-name">{{ dayLabels[day] ?? day }}</span>
        <i
          class="ag__day-icon"
          :class="dayIsClear(day) ? 'bi bi-slash-circle' : 'bi bi-arrow-counterclockwise'"
          aria-hidden="true"
        ></i>
      </button>

      <!-- One row per slot of the day -->
      <template v-for="slot in slots" :key="slot.start">
        <span class="ag__time">
          <b>{{ slot.start }}</b>
          <small>{{ slot.end }}</small>
        </span>

        <button
          v-for="day in days"
          :key="`${day}-${slot.start}`"
          type="button"
          class="ag__cell"
          :class="`ag__cell--${slot.blocked ? 'break' : stateOf(day, slot.start)}`"
          :disabled="disabled || slot.blocked"
          :aria-label="cellLabel(day, slot)"
          @click="$emit('toggle', day, slot)"
        >
          <i v-if="!slot.blocked" :class="ICONS[stateOf(day, slot.start)]" aria-hidden="true"></i>
          <i v-else class="bi bi-cup-hot" aria-hidden="true"></i>
        </button>
      </template>
    </div>

    <p class="ag__hint">{{ t(`${KEY}.grid.hint`) }}</p>
  </div>
</template>

<script setup>
import { useI18n } from 'vue-i18n'

const KEY = 'pages.instructorSelfAvailability'

const LEGEND = ['free', 'preferred', 'unavailable', 'break']

const ICONS = {
  free: 'bi bi-dot',
  preferred: 'bi bi-star-fill',
  unavailable: 'bi bi-x-lg',
}

const props = defineProps({
  /** The days that are taught, in week order. */
  days: { type: Array, default: () => [] },
  /** Short day value → the name to show. */
  dayLabels: { type: Object, default: () => ({}) },
  /** The slots of one day, with breaks marked. */
  slots: { type: Array, default: () => [] },
  /** (day, start) → 'free' | 'preferred' | 'unavailable' */
  stateOf: { type: Function, required: true },
  disabled: { type: Boolean, default: false },
})

defineEmits(['toggle', 'day'])

const { t } = useI18n()

/** A day nobody has spoken about yet, which the header button acts on. */
function dayIsClear(day) {
  return props.slots.every((slot) => slot.blocked || props.stateOf(day, slot.start) === 'free')
}

function cellLabel(day, slot) {
  const state = slot.blocked ? 'break' : props.stateOf(day, slot.start)
  return t(`${KEY}.grid.cell`, {
    day: props.dayLabels[day] ?? day,
    start: slot.start,
    end: slot.end,
    state: t(`${KEY}.states.${state}`),
  })
}
</script>

<style scoped>
.ag {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 12px;
}

/* ---- Legend -------------------------------------------------------------------- */

.ag__legend {
  display: flex;
  flex-wrap: wrap;
  gap: 7px 16px;
  margin: 0;
  font-size: 0.66rem;
  color: var(--ot-text-muted);
}

.ag__key {
  display: inline-flex;
  align-items: center;
  gap: 6px;
}

.ag__swatch {
  width: 13px;
  height: 13px;
  border-radius: 4px;
  border: 1px solid transparent;
}

.ag__swatch--free {
  background: var(--ot-surface);
  border-color: var(--ot-border-strong);
}

.ag__swatch--preferred {
  background: linear-gradient(140deg, #d1fae5, #6ee7b7);
}

.ag__swatch--unavailable {
  background: linear-gradient(140deg, #fecaca, #fca5a5);
}

.ag__swatch--break {
  background: repeating-linear-gradient(135deg, #e2e8f0 0 4px, #f1f5f9 4px 8px);
}

/* ---- The week ------------------------------------------------------------------- */

/*
 * A real grid rather than a table: the old one set a 760px minimum width and
 * scrolled sideways on every phone.
 */
.ag__grid {
  display: grid;
  grid-template-columns: auto repeat(var(--days), minmax(0, 1fr));
  gap: 5px;
  align-items: stretch;
}

.ag__corner {
  min-width: 42px;
}

.ag__day {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 5px;
  min-width: 0;
  padding: 7px 4px;
  border: 1px solid var(--ot-border);
  border-radius: 9px;
  background: var(--ot-surface-2);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 800;
  color: var(--ot-text);
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    border-color var(--ot-d-fast) var(--ot-ease);
}

.ag__day:hover:not(:disabled) {
  background: var(--ot-surface);
  border-color: var(--ot-border-strong);
}

.ag__day:disabled {
  cursor: not-allowed;
  opacity: 0.6;
}

.ag__day:focus-visible,
.ag__cell:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.ag__day-name {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.ag__day-icon {
  flex: none;
  font-size: 10px;
  color: var(--ot-text-faint);
}

.ag__time {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  align-content: center;
  gap: 0;
  min-width: 42px;
  text-align: end;
  padding-inline-end: 3px;
}

.ag__time b {
  font-size: 0.68rem;
  font-weight: 800;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.ag__time small {
  font-size: 0.56rem;
  color: var(--ot-text-faint);
  font-variant-numeric: tabular-nums;
}

.ag__cell {
  display: grid;
  place-items: center;
  min-width: 0;
  min-height: 38px;
  border: 1px solid var(--ot-border);
  border-radius: 9px;
  background: var(--ot-surface);
  font-size: 11px;
  color: var(--ot-text-faint);
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    border-color var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-fast) var(--ot-ease-spring);
}

.ag__cell:hover:not(:disabled) {
  transform: translateY(-1px);
  border-color: var(--ot-border-strong);
}

.ag__cell--free i {
  opacity: 0.35;
}

.ag__cell--preferred {
  border-color: transparent;
  background: linear-gradient(140deg, #d1fae5, #6ee7b7);
  color: #047857;
}

.ag__cell--unavailable {
  border-color: transparent;
  background: linear-gradient(140deg, #fecaca, #fca5a5);
  color: #b91c1c;
}

.ag__cell--break {
  border-color: transparent;
  background: repeating-linear-gradient(135deg, #e2e8f0 0 5px, #f1f5f9 5px 10px);
  color: var(--ot-text-faint);
  cursor: not-allowed;
}

.ag__hint {
  margin: 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
  line-height: 1.55;
}

@media (max-width: 700px) {
  .ag__grid {
    gap: 4px;
  }

  .ag__corner,
  .ag__time {
    min-width: 34px;
  }

  .ag__time b {
    font-size: 0.6rem;
  }

  .ag__time small {
    display: none;
  }

  .ag__day {
    padding: 6px 2px;
    font-size: 0.6rem;
  }

  .ag__day-icon {
    display: none;
  }

  .ag__cell {
    min-height: 32px;
  }
}

@media (prefers-reduced-motion: reduce) {
  .ag__cell:hover:not(:disabled) {
    transform: none;
  }
}
</style>
