<template>
  <div class="cm" :class="{ 'cm--phone': phone }" role="grid" :aria-label="label">
    <div class="cm__head" role="row">
      <span v-for="name in weekdays" :key="name" class="cm__wd" role="columnheader">{{
        name
      }}</span>
    </div>

    <div class="cm__weeks">
      <div
        v-for="(week, w) in weeks"
        :key="week.days[0].key"
        class="cm__week"
        role="row"
        :style="{ '--w': w }"
      >
        <button
          v-for="(day, d) in week.days"
          :key="day.key"
          type="button"
          class="cm__day"
          :class="dayClass(day)"
          :style="{ gridColumn: d + 1 }"
          role="gridcell"
          :aria-label="dayLabel(day, week, d)"
          :aria-current="day.isToday ? 'date' : undefined"
          @click="$emit('day', day.key)"
        >
          <span class="cm__num">{{ day.day }}</span>
          <span v-if="phone && dotsOf(day).length" class="cm__dots" aria-hidden="true">
            <i v-for="(tone, i) in dotsOf(day)" :key="i" :style="{ background: tone }"></i>
          </span>
          <span class="cm__foot">
            <span
              v-if="week.lectures[d]"
              class="cm__lec"
              :title="t(`${KEY}.lecturesCount`, { count: week.lectures[d] })"
            >
              <i class="bi bi-easel" aria-hidden="true"></i>{{ week.lectures[d] }}
            </span>
            <span v-if="!phone && week.more[d]" class="cm__more">
              {{ t(`${KEY}.more`, { count: week.more[d] }) }}
            </span>
          </span>
        </button>

        <template v-if="!phone">
          <button
            v-for="bar in week.bars"
            :key="`${bar.event.id}-${week.days[0].key}`"
            type="button"
            class="cm__bar"
            :class="[
              `cm__bar--${bar.event.kind}`,
              {
                'is-cut-start': bar.cutStart,
                'is-cut-end': bar.cutEnd,
                'is-point': bar.event.first === bar.event.last,
                'is-muted':
                  bar.event.details.state === 'closed' || bar.event.details.state === 'suspended',
              },
            ]"
            :style="{
              gridColumn: `${bar.from + 1} / ${bar.to + 2}`,
              gridRow: bar.lane + 2,
              '--tone': bar.event.look.tone,
            }"
            :title="`${localText(bar.event, 'title')} · ${sayWhen(bar.event, locale)}`"
            @click.stop="$emit('event', bar.event)"
          >
            <i :class="bar.event.look.icon" aria-hidden="true"></i>
            <span class="cm__bar-text">{{ localText(bar.event, 'title') }}</span>
          </button>
        </template>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  dayShade,
  eventsOn,
  sayDay,
  sayWhen,
  weekdayNames,
} from '@/features/academic-calendar/lib/calendarEvents'
import { localText } from '@/lib/names'

const KEY = 'pages.academicCalendar.month'

const props = defineProps({
  weeks: { type: Array, required: true },
  events: { type: Array, default: () => [] },
  terms: { type: Array, default: () => [] },
  phone: { type: Boolean, default: false },
  label: { type: String, default: '' },
})

defineEmits(['day', 'event'])

const { t, locale } = useI18n()

const weekdays = computed(() => weekdayNames(locale.value, props.phone ? 'narrow' : 'short'))

function dayClass(day) {
  const shade = dayShade(day.key, props.terms, props.events)
  return {
    'is-out': !day.inMonth,
    'is-today': day.isToday,
    'is-teaching': shade.teaching,
    'is-term': shade.inTerm && !shade.teaching,
    'is-off': shade.off,
    'is-exams': shade.exams,
  }
}

/** On a phone: one dot per event, in its colour, four at most. */
function dotsOf(day) {
  return eventsOn(day.key, props.events)
    .filter((event) => event.kind !== 'lecture')
    .slice(0, 4)
    .map((event) => event.look.tone)
}

function dayLabel(day, week, d) {
  const count = eventsOn(day.key, props.events).length
  const parts = [sayDay(day.key, locale.value)]
  if (count) parts.push(t(`${KEY}.eventsCount`, { count }))
  if (week.lectures[d]) parts.push(t(`${KEY}.lecturesCount`, { count: week.lectures[d] }))
  return parts.join(' · ')
}
</script>

<style scoped>
.cm {
  display: grid;
  gap: 6px;
}

.cm__head {
  display: grid;
  grid-template-columns: repeat(7, minmax(0, 1fr));
  gap: 4px;
}

.cm__wd {
  padding: 4px 8px;
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  letter-spacing: var(--ot-track-wide);
  color: var(--ot-text-muted);
  text-align: start;
}

.cm__weeks {
  display: grid;
  gap: 4px;
}

.cm__week {
  position: relative;
  display: grid;
  grid-template-columns: repeat(7, minmax(0, 1fr));
  /* The day's number, three lanes of bars, and its foot. */
  grid-template-rows: 28px repeat(3, 21px) 22px;
  row-gap: 2px;
  column-gap: 4px;
  animation: ot-settle 420ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--w) * 40ms);
}

.cm__day {
  position: relative;
  grid-row: 1 / -1;
  display: flex;
  flex-direction: column;
  justify-content: space-between;
  align-items: stretch;
  min-width: 0;
  padding: 5px 7px 4px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-md);
  background: color-mix(in srgb, var(--ot-surface) 86%, transparent);
  color: var(--ot-text);
  font: inherit;
  text-align: start;
  cursor: pointer;
  transition:
    border-color var(--ot-d-fast) var(--ot-ease),
    background var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-fast) var(--ot-ease-spring);
}

.cm__day:hover {
  border-color: color-mix(in srgb, #0d9488 45%, var(--ot-border));
  transform: translateY(-1px);
}

.cm__day:focus-visible,
.cm__bar:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

/* The term's days, lighter outside its teaching weeks. */
.cm__day.is-term {
  background: color-mix(in srgb, #0d9488 4%, var(--ot-surface));
}

.cm__day.is-teaching {
  background: color-mix(in srgb, #0d9488 8%, var(--ot-surface));
}

.cm__day.is-exams {
  background:
    linear-gradient(
      color-mix(in srgb, #d97706 7%, transparent),
      color-mix(in srgb, #d97706 7%, transparent)
    ),
    var(--ot-surface);
}

/* No classes: a holiday that stops them. */
.cm__day.is-off {
  background:
    repeating-linear-gradient(
      135deg,
      color-mix(in srgb, #ea580c 9%, transparent) 0 6px,
      transparent 6px 12px
    ),
    var(--ot-surface);
}

.cm__day.is-out {
  opacity: 0.45;
}

.cm__num {
  align-self: flex-start;
  display: grid;
  place-items: center;
  min-width: 22px;
  height: 22px;
  padding: 0 5px;
  border-radius: var(--ot-r-pill);
  font-size: var(--ot-t-xs);
  font-weight: 600;
  font-variant-numeric: tabular-nums;
}

.cm__day.is-today {
  border-color: #e11d48;
  box-shadow: 0 0 0 1px #e11d48 inset;
}

.cm__day.is-today .cm__num {
  background: #e11d48;
  color: #fff;
  box-shadow: 0 4px 10px rgba(225, 29, 72, 0.3);
}

.cm__foot {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 4px;
  min-height: 16px;
}

.cm__lec {
  display: inline-flex;
  align-items: center;
  gap: 3px;
  padding: 0 6px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, #475569 12%, transparent);
  color: #334155;
  font-size: var(--ot-t-2xs);
  font-weight: 600;
}

.cm__more {
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

/* ---- Bars ---------------------------------------------------------------------------- */

.cm__bar {
  position: relative;
  z-index: 1;
  display: flex;
  align-items: center;
  gap: 4px;
  min-width: 0;
  margin-inline: 3px;
  padding: 0 7px;
  border: none;
  border-radius: 7px;
  border-inline-start: 3px solid var(--tone);
  background: color-mix(in srgb, var(--tone) 16%, var(--ot-surface));
  color: color-mix(in srgb, var(--tone) 78%, #000);
  font: inherit;
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  text-align: start;
  cursor: pointer;
  animation: bar-in 460ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--w) * 40ms + 120ms);
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-fast) var(--ot-ease-spring);
}

@keyframes bar-in {
  from {
    opacity: 0;
    transform: scaleX(0.6);
  }
}

.cm__bar:hover {
  background: color-mix(in srgb, var(--tone) 26%, var(--ot-surface));
  transform: translateY(-1px);
}

.cm__bar i {
  flex: none;
  font-size: 10px;
}

.cm__bar-text {
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

/* A bar that carries on from last week, or into next, runs to the edge. */
.cm__bar.is-cut-start {
  margin-inline-start: 0;
  border-inline-start-width: 0;
  border-start-start-radius: 0;
  border-end-start-radius: 0;
}

.cm__bar.is-cut-end {
  margin-inline-end: 0;
  border-start-end-radius: 0;
  border-end-end-radius: 0;
}

.cm__bar--exam_period,
.cm__bar--holiday {
  background: color-mix(in srgb, var(--tone) 22%, var(--ot-surface));
}

.cm__bar--registration_turn.is-point,
.cm__bar--milestone {
  background: var(--ot-surface);
  box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--tone) 35%, transparent);
}

.cm__bar.is-muted {
  opacity: 0.55;
}

/* ---- A phone: numbers and dots; the day opens its list -------------------------------- */

.cm--phone .cm__week {
  grid-template-rows: 46px;
  column-gap: 3px;
}

.cm--phone .cm__head {
  gap: 3px;
}

.cm--phone .cm__wd {
  padding: 2px 0;
  text-align: center;
}

.cm--phone .cm__day {
  align-items: center;
  padding: 4px 2px 3px;
  border-radius: 10px;
}

.cm--phone .cm__num {
  align-self: center;
  min-width: 24px;
  height: 22px;
}

.cm__dots {
  display: flex;
  justify-content: center;
  gap: 2px;
}

.cm__dots i {
  width: 5px;
  height: 5px;
  border-radius: 50%;
}

.cm--phone .cm__foot {
  justify-content: center;
  min-height: 0;
}

.cm--phone .cm__lec {
  padding: 0 4px;
  font-size: var(--ot-t-2xs);
}

.cm--phone .cm__lec i {
  display: none;
}

@media (prefers-reduced-motion: reduce) {
  .cm__week,
  .cm__bar {
    animation: none;
  }
}
</style>
