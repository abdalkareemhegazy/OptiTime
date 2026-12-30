<template>
  <div class="dst" role="tablist" :aria-label="t(`${KEY}.days.label`)">
    <button
      v-if="showAll"
      type="button"
      role="tab"
      class="dst__day is-all"
      :class="{ 'is-on': !selected }"
      :aria-selected="!selected ? 'true' : 'false'"
      @click="$emit('pick', '')"
    >
      <span class="dst__top">
        <span class="dst__name">{{ t(`${KEY}.days.all`) }}</span>
        <span class="dst__count">{{ number(total, locale) }}</span>
      </span>
      <span class="dst__date">{{ t(`${KEY}.days.span`, { n: number(days.length, locale) }) }}</span>
      <span class="dst__bar" aria-hidden="true">
        <span
          v-for="outcome in OUTCOMES"
          :key="outcome"
          :class="`is-${outcome}`"
          :style="{ flexGrow: totals[outcome] }"
        ></span>
      </span>
    </button>

    <button
      v-for="(entry, index) in days"
      :key="entry.date"
      type="button"
      role="tab"
      class="dst__day"
      :class="{ 'is-on': selected === entry.date, 'is-empty': !entry.lectures }"
      :style="{ '--i': index }"
      :aria-selected="selected === entry.date ? 'true' : 'false'"
      :aria-label="
        t(`${KEY}.days.dayLabel`, {
          date: sayDate(entry.date),
          n: number(entry.lectures, locale),
        })
      "
      :disabled="!entry.lectures"
      @click="$emit('pick', entry.date)"
    >
      <span class="dst__top">
        <span class="dst__name">{{ weekday(entry.date) }}</span>
        <span class="dst__count">{{ number(entry.lectures, locale) }}</span>
      </span>
      <span class="dst__date">
        <b>{{ dayOf(entry.date) }}</b> {{ monthOf(entry.date) }}
        <span v-if="entry.holiday" class="dst__holiday">{{ t(`${KEY}.days.holiday`) }}</span>
        <span
          v-else-if="entry.attention"
          class="dst__flag"
          :title="t(`${KEY}.days.attention`, { n: number(entry.attention, locale) })"
          ><i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i
          >{{ number(entry.attention, locale) }}</span
        >
      </span>
      <span class="dst__bar" aria-hidden="true">
        <span
          v-for="outcome in OUTCOMES"
          :key="outcome"
          :class="`is-${outcome}`"
          :style="{ flexGrow: entry.counts?.[outcome] || 0 }"
        ></span>
      </span>
    </button>
  </div>
</template>

<script setup>
/**
 * The days a plan closes, as a strip to move between: each day's lectures,
 * what becomes of them (a bar in the outcome colours), and how many ask for a
 * second look; "every day" first when the table can show them all.
 */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { KEY, OUTCOMES, number } from '@/features/emergency/lib/emergency'
import { dateFormat, sayDate } from '@/lib/formats'
import { fromYmd } from '@/lib/clock'

const props = defineProps({
  days: { type: Array, default: () => [] },
  /** The day picked, or empty for every day. */
  selected: { type: String, default: '' },
  showAll: { type: Boolean, default: true },
})

defineEmits(['pick'])
const { t, locale } = useI18n()

const total = computed(() => props.days.reduce((sum, entry) => sum + (entry.lectures || 0), 0))
const totals = computed(() => {
  const out = { room: 0, move: 0, off: 0, skip: 0 }
  for (const entry of props.days) {
    for (const outcome of OUTCOMES) out[outcome] += entry.counts?.[outcome] || 0
  }
  return out
})

function format(value, options) {
  const date = fromYmd(value)
  if (!date) return ''
  return dateFormat(locale.value, options).format(date)
}

const weekday = (value) => format(value, { weekday: 'long' })
const dayOf = (value) => format(value, { day: 'numeric' })
const monthOf = (value) => format(value, { month: 'long' })
</script>

<style scoped>
.dst {
  display: flex;
  gap: 8px;
  padding: 2px 2px 6px;
  overflow-x: auto;
  scrollbar-width: thin;
}

.dst__day {
  flex: 0 0 auto;
  display: grid;
  gap: 4px;
  min-width: 138px;
  padding: 10px 12px 9px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface);
  font: inherit;
  color: var(--ot-text);
  text-align: start;
  cursor: pointer;
  animation: ot-settle 0.3s var(--ot-ease) both;
  animation-delay: calc(min(var(--i, 0), 10) * 30ms);
  transition:
    border-color var(--ot-d-fast) var(--ot-ease),
    box-shadow var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-fast) var(--ot-ease);
}

.dst__day:hover:not(:disabled) {
  border-color: color-mix(in srgb, #e11d48 35%, var(--ot-border));
  transform: translateY(-1px);
}

.dst__day:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.dst__day.is-on {
  border-color: #e11d48;
  background: linear-gradient(
    160deg,
    color-mix(in srgb, #e11d48 9%, var(--ot-surface)),
    var(--ot-surface) 70%
  );
  box-shadow: 0 10px 24px -18px rgba(190, 18, 60, 0.9);
}

.dst__day.is-all {
  border-style: dashed;
}

.dst__day.is-all.is-on {
  border-style: solid;
}

.dst__day.is-empty {
  opacity: 0.55;
  cursor: default;
}

.dst__top {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
}

.dst__name {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.dst__day.is-on .dst__name {
  color: #be123c;
}

.dst__count {
  min-width: 24px;
  padding: 0 7px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-2);
  font-size: var(--ot-t-xs);
  font-weight: 700;
  text-align: center;
  font-variant-numeric: tabular-nums;
}

.dst__day.is-on .dst__count {
  background: #e11d48;
  color: #fff;
}

.dst__date {
  display: flex;
  align-items: baseline;
  gap: 5px;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
  white-space: nowrap;
}

.dst__date b {
  font-size: var(--ot-t-lg);
  font-weight: 700;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.dst__day.is-all .dst__date {
  min-height: 1.4rem;
  align-items: center;
}

.dst__holiday,
.dst__flag {
  display: inline-flex;
  align-items: center;
  gap: 3px;
  margin-inline-start: auto;
  font-size: var(--ot-t-2xs);
  font-weight: 600;
}

.dst__holiday {
  color: var(--ot-text-faint);
}

.dst__flag {
  color: #b45309;
}

.dst__bar {
  display: flex;
  gap: 2px;
  height: 5px;
  overflow: hidden;
  border-radius: 3px;
  background: var(--ot-surface-2);
}

.dst__bar span {
  flex-basis: 0;
  border-radius: 3px;
  transition: flex-grow var(--ot-d-base) var(--ot-ease);
}

.dst__bar .is-room {
  background: #10b981;
}

.dst__bar .is-move {
  background: #8b5cf6;
}

.dst__bar .is-off {
  background: #f43f5e;
}

.dst__bar .is-skip {
  background: #94a3b8;
}

@media (max-width: 560px) {
  .dst__day {
    min-width: 118px;
    padding: 8px 10px;
  }
}

@media (prefers-reduced-motion: reduce) {
  .dst__day {
    animation: none;
    transition: none;
  }

  .dst__bar span {
    transition: none;
  }
}
</style>
