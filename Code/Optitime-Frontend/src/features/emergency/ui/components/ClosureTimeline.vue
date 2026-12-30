<template>
  <section class="ctl" :aria-label="t(`${KEY}.timeline.label`)">
    <ul class="ctl__legend" :aria-label="t(`${KEY}.timeline.legend`)">
      <li v-for="outcome in OUTCOMES" :key="outcome" :class="`is-${outcome}`">
        <span aria-hidden="true"></span>{{ t(`${KEY}.outcomes.${outcome}`) }}
      </li>
      <li class="is-closed"><span aria-hidden="true"></span>{{ t(`${KEY}.timeline.closed`) }}</li>
    </ul>

    <p v-if="!rows.length" class="ctl__empty">
      <i class="bi bi-calendar-check" aria-hidden="true"></i>{{ t(`${KEY}.timeline.empty`) }}
    </p>
    <div v-else class="ctl__scroll">
      <div class="ctl__grid" :style="{ '--hours': hours.length - 1 }">
        <!-- The hours, placed in the page's direction like the blocks -->
        <div class="ctl__axis">
          <span class="ctl__corner">{{ t(`${KEY}.timeline.room`) }}</span>
          <div class="ctl__ticks">
            <span
              v-for="(hour, index) in hours"
              :key="hour"
              class="ctl__tick"
              :style="{ insetInlineStart: `${(index / (hours.length - 1)) * 100}%` }"
              ><bdi dir="ltr">{{ hour }}</bdi></span
            >
          </div>
        </div>
        <!-- A lane for each closed room that holds a lecture that day -->
        <div v-for="lane in lanes" :key="lane.room" class="ctl__lane">
          <span class="ctl__room">
            <i class="bi bi-door-closed" aria-hidden="true"></i>{{ lane.room }}
            <small>{{ number(lane.rows.length, locale) }}</small>
          </span>
          <div class="ctl__track">
            <span
              class="ctl__closed"
              :style="span(closed.from, closed.to)"
              aria-hidden="true"
            ></span>
            <button
              v-for="(row, index) in lane.rows"
              :key="row.sitting.id"
              type="button"
              class="cblk"
              :class="`is-${outcomeOf(row, choices[row.sitting.id])}`"
              :style="{ ...span(row.sitting.start, row.sitting.end), '--i': index }"
              :title="blockTitle(row)"
              :aria-label="blockTitle(row)"
              @click="$emit('open', row.sitting.id)"
            >
              <i
                :class="OUTCOME_ICONS[outcomeOf(row, choices[row.sitting.id])]"
                aria-hidden="true"
              ></i>
              <bdi class="cblk__code">{{ row.sitting.course?.code }}</bdi>
              <span v-if="placeOf(row, choices[row.sitting.id])" class="cblk__to"
                ><i :class="rtl ? 'bi bi-arrow-left' : 'bi bi-arrow-right'" aria-hidden="true"></i
                >{{ placeOf(row, choices[row.sitting.id]).room?.code }}</span
              >
            </button>
          </div>
        </div>
      </div>
    </div>
  </section>
</template>

<script setup>
/**
 * A day of a closure as a timeline: a lane for each closed room holding a
 * lecture that day (the room's name stays in view when the hours scroll),
 * the closed hours shaded, each lecture a block coloured by what becomes of
 * it and naming the room it goes to; a block opens its places.
 */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  KEY,
  OUTCOMES,
  OUTCOME_ICONS,
  hoursText,
  number,
  outcomeOf,
  placeOf,
  placeText,
} from '@/features/emergency/lib/emergency'
import { toMinutes } from '@/lib/clock'

const props = defineProps({
  rows: { type: Array, default: () => [] },
  choices: { type: Object, default: () => ({}) },
  /** The hours closed each day, `{ from, to }`, or null for the whole day. */
  window: { type: Object, default: null },
})

defineEmits(['open'])
const { t, locale } = useI18n()
const rtl = computed(() => locale.value === 'ar')

/** Whole hours from the earliest lecture (or closed hour) to the latest. */
const bounds = computed(() => {
  let first = 24 * 60
  let last = 0
  for (const row of props.rows) {
    first = Math.min(first, toMinutes(row.sitting.start))
    last = Math.max(last, toMinutes(row.sitting.end))
  }
  if (props.window) {
    first = Math.min(first, toMinutes(props.window.from))
    last = Math.max(last, toMinutes(props.window.to))
  }
  if (first >= last) return [8 * 60, 18 * 60]
  return [Math.floor(first / 60) * 60, Math.ceil(last / 60) * 60]
})

const hours = computed(() => {
  const out = []
  for (let at = bounds.value[0]; at <= bounds.value[1]; at += 60) {
    out.push(`${String(Math.floor(at / 60)).padStart(2, '0')}:00`)
  }
  return out
})

const closed = computed(() => {
  if (!props.window) return { from: hours.value[0], to: hours.value[hours.value.length - 1] }
  return props.window
})

const lanes = computed(() => {
  const byRoom = new Map()
  for (const row of props.rows) {
    const room = row.sitting.room?.code ?? '—'
    if (!byRoom.has(room)) byRoom.set(room, [])
    byRoom.get(room).push(row)
  }
  return [...byRoom.entries()]
    .sort(([a], [b]) => a.localeCompare(b))
    .map(([room, rows]) => ({ room, rows }))
})

function span(from, to) {
  const [first, last] = bounds.value
  const total = Math.max(1, last - first)
  const start = Math.max(first, Math.min(last, toMinutes(from)))
  const end = Math.max(start, Math.min(last, toMinutes(to)))
  return {
    insetInlineStart: `${((start - first) / total) * 100}%`,
    width: `${((end - start) / total) * 100}%`,
  }
}

function blockTitle(row) {
  const choice = props.choices[row.sitting.id]
  const outcome = outcomeOf(row, choice)
  const place = placeOf(row, choice)
  const what = place ? placeText(place, t, locale.value) : t(`${KEY}.outcomes.${outcome}`)
  return `${row.sitting.course?.code ?? ''} ${hoursText(row.sitting.start, row.sitting.end)} → ${what}`
}
</script>

<style scoped>
.ctl {
  display: grid;
  gap: 10px;
}

.ctl__empty {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  padding: 16px;
  border: 1px dashed var(--ot-border);
  border-radius: var(--ot-r-lg);
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
}

.ctl__scroll {
  overflow-x: auto;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface);
}

.ctl__grid {
  display: grid;
  min-width: 760px;
  padding: 6px 0 10px;
}

.ctl__axis,
.ctl__lane {
  display: grid;
  grid-template-columns: 112px minmax(0, 1fr);
  align-items: center;
  column-gap: 14px;
  padding-inline-end: 22px;
}

.ctl__axis {
  height: 30px;
}

.ctl__corner,
.ctl__room {
  position: sticky;
  inset-inline-start: 0;
  z-index: 2;
  align-self: stretch;
  display: flex;
  align-items: center;
  gap: 6px;
  padding-inline: 14px 6px;
  background: var(--ot-surface);
}

.ctl__corner {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.ctl__ticks {
  position: relative;
  height: 100%;
}

.ctl__tick {
  position: absolute;
  inset-block-start: 8px;
  transform: translateX(-50%);
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: var(--ot-text-muted);
  font-variant-numeric: tabular-nums;
}

html[dir='rtl'] .ctl__tick {
  transform: translateX(50%);
}

.ctl__lane {
  min-height: 50px;
  border-top: 1px dashed var(--ot-border-soft);
}

.ctl__room {
  overflow: hidden;
  font-size: var(--ot-t-sm);
  font-weight: 700;
  white-space: nowrap;
}

.ctl__room i {
  color: #e11d48;
}

.ctl__room small {
  margin-inline-start: auto;
  padding: 0 7px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-2);
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.ctl__track {
  position: relative;
  height: 40px;
  background-image: repeating-linear-gradient(
    90deg,
    transparent 0,
    transparent calc(100% / var(--hours) - 1px),
    color-mix(in srgb, var(--ot-border) 70%, transparent) calc(100% / var(--hours) - 1px),
    color-mix(in srgb, var(--ot-border) 70%, transparent) calc(100% / var(--hours))
  );
}

.ctl__closed {
  position: absolute;
  inset-block: 0;
  border-radius: 6px;
  background: repeating-linear-gradient(
    135deg,
    color-mix(in srgb, #e11d48 10%, transparent) 0 6px,
    color-mix(in srgb, #e11d48 4%, transparent) 6px 12px
  );
}

.cblk {
  --tone: #10b981;
  position: absolute;
  inset-block: 4px;
  display: inline-flex;
  align-items: center;
  gap: 5px;
  min-width: 28px;
  padding: 0 8px;
  overflow: hidden;
  border: none;
  border-radius: 8px;
  background: linear-gradient(135deg, var(--tone), color-mix(in srgb, var(--tone) 72%, #0f172a));
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: #fff;
  white-space: nowrap;
  cursor: pointer;
  animation: cblk-in 0.3s var(--ot-ease) both;
  animation-delay: calc(min(var(--i), 10) * 30ms);
  box-shadow:
    0 0 0 2px var(--ot-surface),
    0 6px 14px -10px rgba(15, 23, 42, 0.7);
  transition: transform var(--ot-d-fast) var(--ot-ease);
}

@keyframes cblk-in {
  from {
    opacity: 0;
    transform: scaleY(0.6);
  }
}

.cblk:hover {
  transform: translateY(-1px);
  z-index: 1;
}

.cblk:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.cblk.is-move {
  --tone: #8b5cf6;
}

.cblk.is-off {
  --tone: #f43f5e;
}

.cblk.is-skip {
  --tone: #94a3b8;
}

.cblk__to {
  display: inline-flex;
  align-items: center;
  gap: 3px;
  overflow: hidden;
  font-weight: 600;
  opacity: 0.92;
  text-overflow: ellipsis;
}

/* A short lecture keeps its code whole; where it goes is in its title and side panel. */
.cblk {
  container-type: inline-size;
}

@container (max-width: 150px) {
  .cblk__to {
    display: none;
  }
}

.ctl__legend {
  display: flex;
  flex-wrap: wrap;
  gap: 6px 14px;
  margin: 0;
  padding: 0;
  list-style: none;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.ctl__legend li {
  display: inline-flex;
  align-items: center;
  gap: 6px;
}

.ctl__legend span {
  width: 12px;
  height: 12px;
  border-radius: 4px;
  background: var(--tone, #94a3b8);
}

.ctl__legend .is-room {
  --tone: #10b981;
}

.ctl__legend .is-move {
  --tone: #8b5cf6;
}

.ctl__legend .is-off {
  --tone: #f43f5e;
}

.ctl__legend .is-closed span {
  background: repeating-linear-gradient(135deg, #fecdd3 0 3px, #fff1f2 3px 6px);
  border: 1px solid #fda4af;
}

@media (prefers-reduced-motion: reduce) {
  .cblk {
    animation: none;
    transition: none;
  }
}
</style>
