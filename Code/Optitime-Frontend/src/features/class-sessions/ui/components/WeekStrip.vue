<template>
  <nav class="wk" :aria-label="t(`${KEY}.week.label`)">
    <header class="wk__head">
      <div class="wk__nav">
        <button
          type="button"
          class="wk__step"
          :disabled="atStart"
          :aria-label="t(`${KEY}.week.previous`)"
          @click="$emit('step', -1)"
        >
          <i :class="rtl ? 'bi bi-chevron-right' : 'bi bi-chevron-left'" aria-hidden="true"></i>
        </button>
        <div class="wk__title">
          <strong>{{ t(`${KEY}.week.title`, { no: weekNo ?? '—' }) }}</strong>
          <span>{{ range }}</span>
        </div>
        <button
          type="button"
          class="wk__step"
          :disabled="atEnd"
          :aria-label="t(`${KEY}.week.next`)"
          @click="$emit('step', 1)"
        >
          <i :class="rtl ? 'bi bi-chevron-left' : 'bi bi-chevron-right'" aria-hidden="true"></i>
        </button>
        <button v-if="showToday" type="button" class="wk__today" @click="$emit('today')">
          <i class="bi bi-calendar-check" aria-hidden="true"></i>
          {{ t(`${KEY}.week.today`) }}
        </button>
      </div>
      <div class="wk__aside">
        <slot name="aside"></slot>
      </div>
    </header>

    <!-- Where the week stands in the term -->
    <div v-if="weeks && weekNo" class="wk__term">
      <span class="wk__term-text">{{
        t(`${KEY}.week.ofTerm`, { no: number(weekNo), of: number(weeks) })
      }}</span>
      <span class="wk__term-track" aria-hidden="true">
        <span
          class="wk__term-bar"
          :style="{ inlineSize: `${Math.min(100, (weekNo / weeks) * 100)}%` }"
        ></span>
      </span>
    </div>

    <ol class="wk__days">
      <li v-for="(item, index) in days" :key="item.date" :style="{ '--i': index }">
        <button
          type="button"
          class="wk__day"
          :class="{
            'is-on': item.date === selected,
            'is-today': item.date === today,
            'is-off': Boolean(item.off),
            'is-rest': !item.study_day,
            'is-past': item.date < today,
          }"
          :aria-pressed="item.date === selected ? 'true' : 'false'"
          :aria-label="dayLabel(item)"
          @click="$emit('pick', item.date)"
        >
          <span class="wk__top">
            <span class="wk__name">{{ weekday(item.date) }}</span>
            <span v-if="item.date === today" class="wk__now">{{ t(`${KEY}.week.today`) }}</span>
          </span>
          <span class="wk__num">{{ dayNumber(item.date) }}</span>
          <span v-if="item.off" class="wk__off" :title="localName(item.off)">
            <i
              :class="item.off.kind === 'exam' ? 'bi bi-pencil-square' : 'bi bi-sun'"
              aria-hidden="true"
            ></i>
            {{ t(`${KEY}.week.offKinds.${item.off.kind === 'exam' ? 'exam' : 'holiday'}`) }}
          </span>
          <template v-else>
            <span class="wk__count">
              <i v-if="item.sittings" class="bi bi-easel" aria-hidden="true"></i>
              {{ item.sittings ? number(item.sittings) : '—' }}
            </span>
            <span class="wk__load" aria-hidden="true">
              <span
                class="wk__load-bar"
                :style="{ inlineSize: `${max ? (item.sittings / max) * 100 : 0}%` }"
              ></span>
            </span>
          </template>
          <span
            v-if="item.cancelled || item.makeups || item.moved || item.rescheduled"
            class="wk__marks"
          >
            <span
              v-if="item.cancelled"
              class="wk__mark is-bad"
              :title="t(`${KEY}.day.cancelled`, { count: number(item.cancelled) })"
              >{{ number(item.cancelled) }}</span
            >
            <span
              v-if="item.makeups"
              class="wk__mark is-makeup"
              :title="t(`${KEY}.day.makeups`, { count: number(item.makeups) })"
              >{{ number(item.makeups) }}</span
            >
            <!-- Moved to another room, here from another date, or away to one. -->
            <span
              v-if="item.moved || item.rescheduled"
              class="wk__mark is-moved"
              :title="
                t(`${KEY}.day.moved`, {
                  count: number((item.moved || 0) + (item.rescheduled || 0)),
                })
              "
              >{{ number((item.moved || 0) + (item.rescheduled || 0)) }}</span
            >
          </span>
        </button>
      </li>
    </ol>
  </nav>
</template>

<script setup>
/**
 * A teaching week of the term, day by day (Phase 6, step 9): where the week
 * stands in the term, how many lectures each day holds (a bar against the
 * busiest day), a day off for a holiday or an exam period, and counts of the
 * lectures called off, made up or moved; the week before and after, back to
 * today, and the term's own picker beside it.
 */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { KEY } from '@/features/class-sessions/lib/sittings'
import { dateFormat, number } from '@/lib/formats'
import { localName } from '@/lib/names'
import { fromYmd } from '@/lib/clock'

const props = defineProps({
  days: { type: Array, default: () => [] },
  selected: { type: String, default: '' },
  today: { type: String, default: '' },
  weekNo: { type: Number, default: null },
  /** The term's teaching weeks. */
  weeks: { type: Number, default: 0 },
  atStart: { type: Boolean, default: false },
  atEnd: { type: Boolean, default: false },
  /** Today is in the term but not in this week. */
  showToday: { type: Boolean, default: false },
})

defineEmits(['pick', 'step', 'today'])

const { t, locale } = useI18n()
const rtl = computed(() => locale.value === 'ar')
const max = computed(() => Math.max(0, ...props.days.map((item) => Number(item.sittings) || 0)))

function weekday(value) {
  const date = fromYmd(value)
  return date
    ? dateFormat(locale.value, { weekday: rtl.value ? 'long' : 'short' }).format(date)
    : ''
}

function dayNumber(value) {
  const date = fromYmd(value)
  return date ? dateFormat(locale.value, { day: 'numeric' }).format(date) : ''
}

const range = computed(() => {
  const first = fromYmd(props.days[0]?.date)
  const last = fromYmd(props.days.at(-1)?.date)
  if (!first || !last) return ''
  const format = dateFormat(locale.value, { day: 'numeric', month: 'long' })
  return format.formatRange
    ? format.formatRange(first, last)
    : `${format.format(first)} – ${format.format(last)}`
})

function dayLabel(item) {
  const date = fromYmd(item.date)
  const long = date
    ? dateFormat(locale.value, { weekday: 'long', day: 'numeric', month: 'long' }).format(date)
    : item.date
  if (item.off) return `${long}: ${localName(item.off)}`
  return t(`${KEY}.week.dayLabel`, { day: long, count: number(item.sittings) })
}
</script>

<style scoped>
.wk {
  display: grid;
  gap: 14px;
  padding: 16px 18px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-sm);
}

.wk__head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 10px 16px;
}

.wk__nav {
  display: flex;
  align-items: center;
  gap: 10px;
  min-width: 0;
}

.wk__title {
  display: grid;
  min-width: 0;
  text-align: center;
}

.wk__title strong {
  font-size: var(--ot-t-base);
  font-weight: 700;
  color: var(--ot-text);
}

.wk__title span {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
  white-space: nowrap;
}

.wk__aside {
  display: flex;
  flex: 0 1 300px;
  min-width: 0;
}

.wk__step,
.wk__today {
  display: inline-flex;
  flex: none;
  align-items: center;
  justify-content: center;
  gap: 6px;
  height: 36px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
  cursor: pointer;
  transition:
    background-color var(--ot-d-fast) var(--ot-ease),
    border-color var(--ot-d-fast) var(--ot-ease);
}

.wk__step {
  width: 36px;
}

.wk__today {
  padding: 0 14px;
  border-color: color-mix(in srgb, #4f46e5 30%, var(--ot-border));
  color: #4338ca;
}

.wk__step:hover:not(:disabled),
.wk__today:hover {
  border-color: #6366f1;
  background: color-mix(in srgb, #6366f1 6%, var(--ot-surface));
}

.wk__step:disabled {
  opacity: 0.4;
  cursor: default;
}

.wk__step:focus-visible,
.wk__today:focus-visible,
.wk__day:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

/* ---- The week in the term ---- */

.wk__term {
  display: flex;
  align-items: center;
  gap: 12px;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.wk__term-text {
  flex: none;
}

.wk__term-track {
  flex: 1;
  height: 6px;
  overflow: hidden;
  border-radius: 3px;
  background: var(--ot-surface-2);
}

.wk__term-bar {
  display: block;
  height: 100%;
  border-radius: 3px;
  background: linear-gradient(90deg, #818cf8, #4f46e5);
  transition: inline-size var(--ot-d-slow, 0.4s) var(--ot-ease);
}

/* ---- The days ---- */

.wk__days {
  display: grid;
  grid-template-columns: repeat(7, minmax(0, 1fr));
  gap: 8px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.wk__day {
  position: relative;
  display: grid;
  align-content: start;
  gap: 4px;
  width: 100%;
  min-height: 112px;
  padding: 10px 12px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface);
  font: inherit;
  color: var(--ot-text);
  text-align: start;
  cursor: pointer;
  animation: ot-settle 0.3s var(--ot-ease) both;
  animation-delay: calc(var(--i) * 30ms);
  transition:
    border-color var(--ot-d-fast) var(--ot-ease),
    box-shadow var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-fast) var(--ot-ease);
}

.wk__day:hover {
  border-color: color-mix(in srgb, #6366f1 40%, var(--ot-border));
  transform: translateY(-1px);
}

.wk__day.is-past:not(.is-on) {
  background: var(--ot-surface-2);
}

.wk__day.is-rest:not(.is-on),
.wk__day.is-off:not(.is-on) {
  opacity: 0.7;
}

.wk__day.is-today:not(.is-on) {
  border-color: #6366f1;
  box-shadow: inset 0 0 0 1px #6366f1;
}

.wk__day.is-on {
  border-color: transparent;
  background: linear-gradient(150deg, #4f46e5, #3730a3);
  color: #fff;
  box-shadow: 0 16px 30px -18px rgba(55, 48, 163, 0.9);
}

.wk__top {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 4px;
}

.wk__name {
  overflow: hidden;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
  text-overflow: ellipsis;
  white-space: nowrap;
}

.wk__now {
  padding: 0 7px;
  border-radius: var(--ot-r-pill);
  background: #6366f1;
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: #fff;
}

.wk__num {
  font-size: var(--ot-t-xl);
  font-weight: 700;
  line-height: 1.1;
  font-variant-numeric: tabular-nums;
}

.wk__count {
  display: flex;
  align-items: center;
  gap: 5px;
  font-size: var(--ot-t-sm);
  font-weight: 700;
  font-variant-numeric: tabular-nums;
}

.wk__count i {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
}

.wk__load {
  height: 4px;
  overflow: hidden;
  border-radius: 2px;
  background: var(--ot-surface-3, var(--ot-surface-2));
}

.wk__load-bar {
  display: block;
  height: 100%;
  border-radius: 2px;
  background: #818cf8;
}

.wk__off {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: #b45309;
}

.wk__marks {
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
}

.wk__mark {
  min-width: 18px;
  padding: 0 6px;
  border-radius: var(--ot-r-pill);
  font-size: var(--ot-t-2xs);
  font-weight: 700;
  text-align: center;
  font-variant-numeric: tabular-nums;
}

.wk__mark.is-bad {
  background: color-mix(in srgb, #e11d48 14%, transparent);
  color: #be123c;
}

.wk__mark.is-makeup {
  background: color-mix(in srgb, #7c3aed 14%, transparent);
  color: #6d28d9;
}

.wk__mark.is-moved {
  background: color-mix(in srgb, #0891b2 14%, transparent);
  color: #0e7490;
}

/* Light text on the chosen day. */
.wk__day.is-on .wk__name,
.wk__day.is-on .wk__count i {
  color: rgba(255, 255, 255, 0.78);
}

.wk__day.is-on .wk__now {
  background: rgba(255, 255, 255, 0.24);
}

.wk__day.is-on .wk__load {
  background: rgba(255, 255, 255, 0.22);
}

.wk__day.is-on .wk__load-bar {
  background: #fff;
}

.wk__day.is-on .wk__off {
  color: #fde68a;
}

.wk__day.is-on .wk__mark {
  background: rgba(255, 255, 255, 0.92);
}

@media (max-width: 900px) {
  .wk__days {
    display: flex;
    gap: 6px;
    overflow-x: auto;
    padding-bottom: 4px;
    scrollbar-width: thin;
  }

  .wk__days li {
    flex: 0 0 104px;
  }

  .wk__aside {
    flex: 1 1 100%;
  }
}

@media (max-width: 560px) {
  .wk {
    padding: 14px;
  }

  .wk__nav {
    flex: 1 1 100%;
    justify-content: space-between;
  }

  .wk__days li {
    flex-basis: 92px;
  }

  .wk__day {
    min-height: 100px;
    padding: 8px 10px;
  }

  .wk__num {
    font-size: var(--ot-t-lg);
  }
}

@media (prefers-reduced-motion: reduce) {
  .wk__day,
  .wk__step,
  .wk__today,
  .wk__term-bar {
    animation: none;
    transition: none;
  }
}
</style>
