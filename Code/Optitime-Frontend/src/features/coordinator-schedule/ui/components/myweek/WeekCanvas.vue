<template>
  <div class="wc" :style="{ '--cols': days.length, '--hour': `${HOUR}px` }">
    <div class="wc__head">
      <span class="wc__corner" aria-hidden="true"><i class="bi bi-clock"></i></span>
      <div
        v-for="day in days"
        :key="day.key"
        class="wc__day"
        :class="{ 'is-today': day.isToday, 'is-past': day.isPast, 'is-paused': day.pause?.stops }"
      >
        <span class="wc__dname">
          {{ t(`common.days.${day.day}`) }}
          <span v-if="day.isToday" class="wc__todaytag">{{ t(`${KEY}.today`) }}</span>
        </span>
        <span class="wc__date">{{ sayDate(day.key, locale, { weekday: false }) }}</span>
        <span class="wc__sum">
          <template v-if="day.held">
            {{ t(`${KEY}.daySum`, { count: day.held, hours: hoursOf(day.minutes) }) }}
          </template>
          <template v-else>{{ t(`${KEY}.dayFree`) }}</template>
        </span>
        <!-- A holiday or an exam period on the day: said with its name, never over a lecture. -->
        <span
          v-if="day.pause"
          class="wc__pause"
          :class="{ 'is-soft': !day.pause.stops }"
          :style="{ '--tone': day.pause.look?.tone || '#ea580c' }"
          :title="day.pause.name"
        >
          <i :class="day.pause.look?.icon || 'bi bi-sun'" aria-hidden="true"></i>
          <span>{{ day.pause.name }}</span>
        </span>
      </div>
    </div>

    <div class="wc__body" :style="{ height: `${height}px` }">
      <div class="wc__axis" aria-hidden="true">
        <span
          v-for="hour in hours"
          :key="hour"
          class="wc__hour"
          :style="{ top: `${((hour - span.from) / 60) * HOUR}px` }"
          dir="ltr"
        >
          {{ toTime(hour) }}
        </span>
      </div>
      <div
        v-for="day in days"
        :key="day.key"
        class="wc__col"
        :class="{ 'is-today': day.isToday, 'is-paused': day.pause?.stops }"
        role="list"
        :aria-label="`${t(`common.days.${day.day}`)} ${sayDate(day.key, locale, { weekday: false })}`"
      >
        <div
          v-for="sitting in day.sittings"
          :key="sitting.id"
          class="wc__slot"
          role="listitem"
          :style="placeOf(sitting, day)"
        >
          <SittingCard
            :sitting="sitting"
            :role="role"
            :current="sitting.id === currentId"
            :past="isPast(sitting, day)"
            :dim="Boolean(highlight) && !highlight.has(sitting.sessionId)"
            :compact="sitting.minutes < 75"
            @open="emit('open', $event)"
          />
        </div>
        <div
          v-if="day.isToday && nowTop !== null"
          class="wc__now"
          :style="{ top: `${nowTop}px` }"
          aria-hidden="true"
        >
          <span dir="ltr">{{ toTime(nowMinutes) }}</span>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
/**
 * A person's week on its dates as a grid: the days across, with their dates
 * and what they hold; the hours down; each lecture where it runs and as long
 * as it runs, side by side when two meet at once; the time now on today; a
 * holiday or an exam pause over its day.
 */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { lanesOf, spanOf } from '@/features/coordinator-schedule/lib/myWeek'
import SittingCard from '@/features/coordinator-schedule/ui/components/myweek/SittingCard.vue'
import { hoursOf, toMinutes, toTime } from '@/lib/clock'
import { sayDate } from '@/lib/formats'

const KEY = 'pages.myWeek'
/** One hour of the day, in pixels. */
const HOUR = 68

const props = defineProps({
  days: { type: Array, default: () => [] },
  role: { type: String, default: 'student' },
  now: { type: Date, default: () => new Date() },
  currentId: { type: String, default: '' },
  /** The lectures of one subject to bring forward (their timetable ids), or null. */
  highlight: { type: Set, default: null },
})
const emit = defineEmits(['open'])

const { t, locale } = useI18n()

const span = computed(() => spanOf(props.days.flatMap((day) => day.sittings)))
const height = computed(() => ((span.value.to - span.value.from) / 60) * HOUR)
const hours = computed(() => {
  const out = []
  for (let minute = span.value.from; minute <= span.value.to; minute += 60) out.push(minute)
  return out
})

const nowMinutes = computed(() => props.now.getHours() * 60 + props.now.getMinutes())
const nowTop = computed(() =>
  nowMinutes.value >= span.value.from && nowMinutes.value <= span.value.to
    ? ((nowMinutes.value - span.value.from) / 60) * HOUR
    : null,
)

const lanesByDay = computed(
  () => new Map(props.days.map((day) => [day.key, lanesOf(day.sittings)])),
)

function placeOf(sitting, day) {
  const start = toMinutes(sitting.start)
  const end = toMinutes(sitting.end)
  const top = ((start - span.value.from) / 60) * HOUR
  const tall = Math.max(36, ((end - start) / 60) * HOUR - 4)
  const lane = lanesByDay.value.get(day.key)?.get(sitting.id) ?? { lane: 0, of: 1 }
  const width = 100 / Math.max(1, lane.of)
  return {
    top: `${top + 2}px`,
    height: `${tall}px`,
    insetInlineStart: `calc(${lane.lane * width}% + 4px)`,
    width: `calc(${width}% - 8px)`,
  }
}

function isPast(sitting, day) {
  if (day.isPast) return true
  return day.isToday && toMinutes(sitting.end) <= nowMinutes.value
}
</script>

<style scoped>
.wc {
  --line: color-mix(in srgb, var(--ot-border-soft) 80%, transparent);
  min-width: 0;
  overflow: hidden;
  border: 1px solid color-mix(in srgb, var(--ot-border-soft) 80%, transparent);
  border-radius: var(--ot-r-xl);
  background: color-mix(in srgb, var(--ot-surface) 92%, transparent);
  box-shadow: var(--ot-shadow-sm);
}

.wc__head,
.wc__body {
  display: grid;
  grid-template-columns: 58px repeat(var(--cols), minmax(0, 1fr));
}

.wc__head {
  position: sticky;
  top: 0;
  z-index: 3;
  border-bottom: 1px solid var(--line);
  background: color-mix(in srgb, var(--ot-surface-2, #f8fafc) 94%, var(--ot-brand-100));
}

.wc__corner {
  display: grid;
  place-items: center;
  color: var(--ot-text-muted);
}

.wc__day {
  display: flex;
  flex-direction: column;
  gap: 1px;
  min-width: 0;
  padding: 10px 10px 9px;
  border-inline-start: 1px solid var(--line);
}

.wc__day.is-today {
  background: linear-gradient(
    180deg,
    color-mix(in srgb, var(--ot-brand-100) 85%, transparent),
    transparent
  );
}

.wc__day.is-past {
  opacity: 0.72;
}

.wc__dname {
  display: flex;
  align-items: center;
  gap: 6px;
  font-size: var(--ot-t-sm);
  font-weight: 700;
  color: var(--ot-text);
}

.wc__todaytag {
  padding: 0 8px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-brand-600);
  font-size: var(--ot-t-2xs);
  font-weight: 700;
  color: #fff;
}

.wc__date {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.wc__sum {
  overflow: hidden;
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: var(--ot-brand-700);
  text-overflow: ellipsis;
  white-space: nowrap;
}

.wc__day.is-paused .wc__sum {
  color: #c2410c;
}

.wc__body {
  position: relative;
}

.wc__axis {
  position: relative;
}

.wc__hour {
  position: absolute;
  inset-inline: 0;
  transform: translateY(-50%);
  font-family: var(--ot-font-en);
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: var(--ot-text-muted);
  text-align: center;
}

.wc__hour:first-child {
  transform: translateY(2px);
}

.wc__col {
  position: relative;
  min-width: 0;
  border-inline-start: 1px solid var(--line);
  background-image: repeating-linear-gradient(
    to bottom,
    var(--line) 0 1px,
    transparent 1px calc(var(--hour) / 2),
    color-mix(in srgb, var(--line) 45%, transparent) calc(var(--hour) / 2)
      calc(var(--hour) / 2 + 1px),
    transparent calc(var(--hour) / 2 + 1px) var(--hour)
  );
}

.wc__col.is-today {
  background-color: color-mix(in srgb, var(--ot-brand-100) 22%, transparent);
}

.wc__col.is-paused {
  background-color: color-mix(in srgb, #ffedd5 55%, transparent);
}

.wc__pause {
  display: flex;
  align-items: center;
  gap: 5px;
  max-width: 100%;
  margin-top: 4px;
  padding: 2px 8px;
  overflow: hidden;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, var(--tone) 16%, var(--ot-surface));
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: var(--tone);
  white-space: nowrap;
}

.wc__pause span {
  overflow: hidden;
  text-overflow: ellipsis;
}

.wc__pause.is-soft {
  background: color-mix(in srgb, var(--tone) 10%, var(--ot-surface));
}

.wc__slot {
  position: absolute;
  z-index: 2;
  display: flex;
  animation: wc-in 0.45s var(--ot-ease-out) both;
}

.wc__slot:hover,
.wc__slot:focus-within {
  z-index: 4;
}

@keyframes wc-in {
  from {
    opacity: 0;
    transform: translateY(8px) scale(0.98);
  }
}

.wc__now {
  position: absolute;
  inset-inline: 0;
  z-index: 5;
  height: 0;
  border-top: 2px solid #e11d48;
  pointer-events: none;
}

.wc__now::before {
  content: '';
  position: absolute;
  inset-inline-start: -6px;
  top: -6px;
  width: 10px;
  height: 10px;
  border-radius: 50%;
  background: #e11d48;
  box-shadow: 0 0 0 4px rgba(225, 29, 72, 0.18);
}

.wc__now span {
  position: absolute;
  inset-inline-end: 6px;
  top: -18px;
  padding: 0 6px;
  border-radius: var(--ot-r-pill);
  background: #e11d48;
  font-family: var(--ot-font-en);
  font-size: var(--ot-t-2xs);
  font-weight: 700;
  color: #fff;
}

@media (prefers-reduced-motion: reduce) {
  .wc__slot {
    animation: none;
  }
}
</style>
