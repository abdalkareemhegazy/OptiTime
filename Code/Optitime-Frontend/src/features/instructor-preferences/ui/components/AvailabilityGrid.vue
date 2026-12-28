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
      :class="{ 'is-painting': painting, 'is-disabled': disabled }"
      :style="{ '--days': days.length }"
      role="group"
      :aria-label="t(`${KEY}.grid.label`)"
      @pointerleave="painting && $emit('stroke-end')"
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
        @click="$emit('day', day)"
      >
        <span class="ag__day-name">{{ dayLabels[day] ?? day }}</span>
        <i
          class="ag__day-icon"
          :class="dayClosed(day) ? 'bi bi-arrow-counterclockwise' : 'bi bi-slash-circle'"
          aria-hidden="true"
        ></i>
      </button>

      <!-- One row per step of the day -->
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
          :class="[
            `ag__cell--${slot.blocked ? 'break' : stateOf(day, slot.start)}`,
            {
              'is-refused': refused.has(`${day}|${slot.start}`),
              'is-unexplained': unexplained(day, slot),
            },
          ]"
          :data-day="day"
          :data-start="slot.start"
          :disabled="disabled || slot.blocked"
          :aria-label="cellLabel(day, slot)"
          :title="cellTitle(day, slot)"
          @click="onClick($event, day, slot)"
          @pointerdown="onPointerDown($event, day, slot)"
          @pointerenter="onPointerEnter(day, slot)"
        >
          <i v-if="slot.blocked" class="bi bi-cup-hot" aria-hidden="true"></i>
          <i v-else :class="ICONS[stateOf(day, slot.start)]" aria-hidden="true"></i>
        </button>
      </template>
    </div>

    <p class="ag__hint">{{ t(`${KEY}.grid.hint`) }}</p>
  </div>
</template>

<script setup>
/**
 * The week, step by step: open, preferred, closed, and the breaks nothing is
 * placed in. With a mouse or a pen a stroke paints every step it passes
 * over; a finger taps one step at a time (so the page still scrolls); the
 * keyboard reaches every step and applies the brush with Enter or Space.
 */
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { KEY } from '@/features/instructor-preferences/lib/availability'

const LEGEND = ['open', 'preferred', 'unavailable', 'break']

const ICONS = {
  open: 'bi bi-dot',
  preferred: 'bi bi-star-fill',
  unavailable: 'bi bi-x-lg',
}

const props = defineProps({
  /** The days that are taught, in week order. */
  days: { type: Array, default: () => [] },
  /** Short day value → the name to show. */
  dayLabels: { type: Object, default: () => ({}) },
  /** The steps of one day, with breaks marked. */
  slots: { type: Array, default: () => [] },
  /** (day, start) → 'open' | 'preferred' | 'unavailable' */
  stateOf: { type: Function, required: true },
  /** (day, start) → the closed cell, with its reason, or null */
  reasonOf: { type: Function, default: () => null },
  /** Reason code → its name. */
  reasonLabels: { type: Object, default: () => ({}) },
  /** Keys (day|start) the server refused. */
  refused: { type: Set, default: () => new Set() },
  disabled: { type: Boolean, default: false },
})

const emit = defineEmits(['stroke-start', 'stroke-enter', 'stroke-end', 'press', 'day'])

const { t } = useI18n()
const painting = ref(false)

function onPointerDown(event, day, slot) {
  if (props.disabled || slot.blocked || event.button > 0) return
  // A finger taps: one step, and the page goes on scrolling under it.
  if (event.pointerType === 'touch') {
    emit('press', day, slot)
    return
  }
  event.preventDefault()
  // A pen holds on to the step it pressed; let go, so the stroke reaches the next ones.
  if (event.currentTarget?.hasPointerCapture?.(event.pointerId)) {
    event.currentTarget.releasePointerCapture(event.pointerId)
  }
  painting.value = true
  emit('stroke-start', day, slot)
}

function onPointerEnter(day, slot) {
  if (painting.value && !slot.blocked) emit('stroke-enter', day, slot)
}

function stop() {
  if (!painting.value) return
  painting.value = false
  emit('stroke-end')
}

/** A click from the keyboard (detail 0) applies the brush; a pointer's was already a stroke. */
function onClick(event, day, slot) {
  if (event.detail === 0) emit('press', day, slot)
}

onMounted(() => window.addEventListener('pointerup', stop))
onBeforeUnmount(() => window.removeEventListener('pointerup', stop))

function dayClosed(day) {
  return props.slots.every(
    (slot) => slot.blocked || props.stateOf(day, slot.start) === 'unavailable',
  )
}

function unexplained(day, slot) {
  const cell = props.reasonOf(day, slot.start)
  return Boolean(cell) && !cell.reason_code && !String(cell.reason ?? '').trim()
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

function cellTitle(day, slot) {
  const cell = slot.blocked ? null : props.reasonOf(day, slot.start)
  if (!cell) return cellLabel(day, slot)
  const why = [cell.reason_code ? props.reasonLabels[cell.reason_code] : '', cell.reason ?? '']
    .filter(Boolean)
    .join(' — ')
  return why ? `${cellLabel(day, slot)} · ${why}` : cellLabel(day, slot)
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
  font-size: var(--ot-t-2xs);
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

.ag__swatch--open {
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
  user-select: none;
}

.ag__grid.is-painting .ag__cell {
  cursor: crosshair;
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
  font-weight: 600;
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
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.ag__time small {
  font-size: var(--ot-t-2xs);
  color: var(--ot-text-faint);
  font-variant-numeric: tabular-nums;
}

.ag__cell {
  position: relative;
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
  /* A finger scrolls the page; a mouse paints. */
  touch-action: pan-y;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    border-color var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-fast) var(--ot-ease-spring);
}

.ag__cell:hover:not(:disabled) {
  transform: translateY(-1px);
  border-color: var(--ot-border-strong);
}

.ag__cell--open i {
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

/* A closed time with no reason yet: a dot asks for one. */
.ag__cell.is-unexplained::after {
  content: '';
  position: absolute;
  inset-block-start: 4px;
  inset-inline-end: 4px;
  width: 6px;
  height: 6px;
  border-radius: 50%;
  background: #f59e0b;
}

.ag__cell.is-refused {
  box-shadow: 0 0 0 2px #e11d48;
}

.ag__cell--break {
  border-color: transparent;
  background: repeating-linear-gradient(135deg, #e2e8f0 0 5px, #f1f5f9 5px 10px);
  color: var(--ot-text-faint);
  cursor: not-allowed;
}

.ag__grid.is-disabled .ag__cell:not(.ag__cell--break) {
  cursor: default;
}

.ag__hint {
  margin: 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
  line-height: var(--ot-lh-snug);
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
    font-size: var(--ot-t-2xs);
  }

  .ag__time small {
    display: none;
  }

  .ag__day {
    padding: 6px 2px;
    font-size: var(--ot-t-2xs);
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
