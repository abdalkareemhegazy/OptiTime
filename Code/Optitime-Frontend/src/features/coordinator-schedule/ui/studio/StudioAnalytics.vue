<template>
  <section class="an" :aria-label="t(`${KEY}.analytics.title`)">
    <!-- The score, and what it is made of: the server's eight soft rules (Phase 6, step 8). -->
    <QualityCard v-if="quality" :quality="quality" :names="names" />
    <article v-else class="an__card an__score">
      <header class="an__head">
        <h3>{{ t(`${KEY}.analytics.score`) }}</h3>
        <span class="an__status" :class="`is-${tone}`">
          <i :class="TONE_ICON[tone]" aria-hidden="true"></i>
          {{ t(`${KEY}.analytics.tone.${tone}`) }}
        </span>
      </header>
      <p class="an__hero">{{ score.score }}<small>/100</small></p>
      <ul class="an__factors">
        <li v-for="factor in score.factors" :key="factor.key" class="an__factor">
          <span class="an__factor-label">
            {{ t(`${KEY}.analytics.factors.${factor.key}`) }}
            <small>{{
              t(`${KEY}.analytics.weight`, { weight: Math.round(factor.weight * 100) })
            }}</small>
          </span>
          <span class="an__factor-value">{{ Math.round(factor.value * 100) }}%</span>
          <span class="an__track" aria-hidden="true"
            ><span :style="{ width: `${Math.round(factor.value * 100)}%` }"></span
          ></span>
        </li>
      </ul>
      <p class="an__note">{{ t(`${KEY}.analytics.scoreNote`) }}</p>
    </article>

    <!-- How busy each hour of the week is. -->
    <article class="an__card">
      <header class="an__head">
        <h3>{{ t(`${KEY}.analytics.heat`) }}</h3>
        <button type="button" class="an__view" @click="tables.heat = !tables.heat">
          <i :class="tables.heat ? 'bi bi-grid-3x3' : 'bi bi-table'" aria-hidden="true"></i>
          {{ tables.heat ? t(`${KEY}.analytics.asChart`) : t(`${KEY}.analytics.asTable`) }}
        </button>
      </header>
      <p class="an__sub">{{ t(`${KEY}.analytics.heatSub`) }}</p>

      <div v-if="!tables.heat" class="heat" :style="{ '--cols': heat.hours.length }">
        <span class="heat__corner" aria-hidden="true"></span>
        <span v-for="hour in heat.hours" :key="`h-${hour}`" class="heat__hour" aria-hidden="true">{{
          hourLabel(hour)
        }}</span>
        <template v-for="day in days" :key="day.value">
          <span class="heat__day">{{ day.label }}</span>
          <button
            v-for="hour in heat.hours"
            :key="`${day.value}-${hour}`"
            type="button"
            class="heat__cell"
            :style="{ background: rampOf(valueAt(day.value, hour)) }"
            :aria-label="cellLabel(day, hour)"
            @mouseenter="tip = { day, hour, value: valueAt(day.value, hour) }"
            @mouseleave="tip = null"
            @focus="tip = { day, hour, value: valueAt(day.value, hour) }"
            @blur="tip = null"
          ></button>
        </template>
      </div>
      <table v-else class="an__table">
        <thead>
          <tr>
            <th scope="col">{{ t(`${KEY}.analytics.day`) }}</th>
            <th v-for="hour in heat.hours" :key="`th-${hour}`" scope="col">
              {{ hourLabel(hour) }}
            </th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="day in days" :key="`tr-${day.value}`">
            <th scope="row">{{ day.label }}</th>
            <td v-for="hour in heat.hours" :key="`td-${hour}`">{{ valueAt(day.value, hour) }}</td>
          </tr>
        </tbody>
      </table>

      <p class="an__readout" aria-live="polite">
        <template v-if="tip">
          <b>{{ t(`${KEY}.analytics.heatValue`, { value: tip.value }) }}</b>
          <span
            >{{ tip.day.label }}
            <span dir="ltr">{{ hourLabel(tip.hour) }}–{{ hourLabel(tip.hour + 1) }}</span></span
          >
        </template>
        <template v-else>{{ t(`${KEY}.analytics.heatHint`) }}</template>
      </p>
      <div v-if="!tables.heat" class="ramp" aria-hidden="true">
        <span>0</span>
        <span class="ramp__bar"></span>
        <span>{{ heat.max }}</span>
      </div>
    </article>

    <!-- Each day's share of the week. -->
    <article class="an__card">
      <header class="an__head">
        <h3>{{ t(`${KEY}.analytics.days`) }}</h3>
      </header>
      <div class="cols" role="list">
        <div v-for="day in dayLoads" :key="day.day" class="cols__item" role="listitem">
          <span class="cols__value">{{ day.lectures }}</span>
          <span class="cols__bar" aria-hidden="true"
            ><span :style="{ height: `${Math.round((day.lectures / busiestDay) * 100)}%` }"></span
          ></span>
          <span class="cols__label">{{ day.label }}</span>
          <small class="cols__sub">{{
            t(`${KEY}.analytics.hoursShort`, { count: day.hours })
          }}</small>
        </div>
      </div>
    </article>

    <!-- The teachers' weeks, the fullest first. -->
    <article class="an__card">
      <header class="an__head">
        <h3>{{ t(`${KEY}.analytics.teachers`) }}</h3>
        <button
          v-if="teachers.length > 8"
          type="button"
          class="an__view"
          @click="tables.allTeachers = !tables.allTeachers"
        >
          {{
            tables.allTeachers
              ? t(`${KEY}.analytics.fewer`)
              : t(`${KEY}.analytics.all`, { count: teachers.length })
          }}
        </button>
      </header>
      <ul class="bars">
        <li v-for="teacher in shownTeachers" :key="teacher.id" class="bars__row">
          <span class="bars__label" :title="teacher.name">{{ teacher.name }}</span>
          <span class="bars__track" aria-hidden="true">
            <span
              class="bars__fill"
              :style="{ width: `${Math.round((teacher.hours / teacherScale) * 100)}%` }"
            ></span>
            <span
              v-if="teacher.max"
              class="bars__limit"
              :style="{
                insetInlineStart: `${Math.min(100, Math.round((teacher.max / teacherScale) * 100))}%`,
              }"
            ></span>
          </span>
          <span class="bars__value">
            {{ t(`${KEY}.analytics.hoursShort`, { count: teacher.hours }) }}
            <i
              v-if="teacher.over"
              class="bi bi-exclamation-octagon-fill bars__over"
              :title="t(`${KEY}.analytics.overLimit`)"
              aria-hidden="true"
            ></i>
          </span>
        </li>
      </ul>
      <p v-if="overCount" class="an__alert">
        <i class="bi bi-exclamation-octagon-fill" aria-hidden="true"></i>
        {{ t(countKey(`${KEY}.analytics.overCount`, overCount), { count: overCount }) }}
      </p>
    </article>

    <!-- How full each room is over its open week. -->
    <article class="an__card">
      <header class="an__head">
        <h3>{{ t(`${KEY}.analytics.rooms`) }}</h3>
      </header>
      <ul class="bars">
        <li v-for="room in rooms.slice(0, 8)" :key="room.id" class="bars__row">
          <span class="bars__label" :title="room.name">{{ room.name }}</span>
          <span class="bars__track" aria-hidden="true">
            <span class="bars__fill" :style="{ width: `${Math.round(room.share * 100)}%` }"></span>
          </span>
          <span class="bars__value">{{ Math.round(room.share * 100) }}%</span>
        </li>
      </ul>
      <p class="an__note">
        {{
          t(countKey(`${KEY}.analytics.idleRooms`, idleRooms, { zero: true }), { count: idleRooms })
        }}
      </p>
    </article>
  </section>
</template>

<script setup>
/**
 * The week's figures, drawn: its quality and what makes it up, how busy each
 * hour is, how the days share the week, how loaded each teacher is against
 * their contract, how full the rooms are. Every chart answers on hover and
 * on keyboard focus, and the heat can be read as a table.
 */
import { computed, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { countKey } from '@/lib/countKey'
import { scoreTone } from '@/features/coordinator-schedule/lib/studioMetrics'
import QualityCard from '@/features/coordinator-schedule/ui/studio/QualityCard.vue'

const KEY = 'pages.timetableStudio'
const TONE_ICON = {
  good: 'bi bi-check-circle-fill',
  warning: 'bi bi-exclamation-triangle-fill',
  critical: 'bi bi-x-octagon-fill',
}
// One hue, light to dark: magnitude (the reference sequential blue).
const RAMP = [
  '#f4f8fe',
  '#cde2fb',
  '#9ec5f4',
  '#6da7ec',
  '#3987e5',
  '#256abf',
  '#184f95',
  '#0d366b',
]

const props = defineProps({
  score: { type: Object, default: () => ({ score: 0, factors: [] }) },
  /**
   * The server's quality from the eight soft rules (Phase 6, step 8):
   * { score, minimum, rules: [{ key, enabled, weight, counts, score, units, missed, figures }] };
   * null until the server has measured the week, when the board's estimate is shown.
   */
  quality: { type: Object, default: null },
  /** The names the figures need (`conflictText`'s reader). */
  names: { type: Object, default: null },
  heat: { type: Object, default: () => ({ hours: [], cells: [], max: 0 }) },
  days: { type: Array, default: () => [] },
  dayLoads: { type: Array, default: () => [] },
  teachers: { type: Array, default: () => [] },
  rooms: { type: Array, default: () => [] },
})

const { t } = useI18n()
const tip = ref(null)
const tables = reactive({ heat: false, allTeachers: false })

/** The board's own estimate, shown until the server has measured the week. */
const tone = computed(() => scoreTone(props.score.score))

const heatIndex = computed(
  () => new Map(props.heat.cells.map((cell) => [`${cell.day}|${cell.hour}`, cell.value])),
)

function valueAt(day, hour) {
  return heatIndex.value.get(`${day}|${hour}`) ?? 0
}

function rampOf(value) {
  if (!value || !props.heat.max) return RAMP[0]
  const step = Math.min(
    RAMP.length - 1,
    1 + Math.floor((value / props.heat.max) * (RAMP.length - 2)),
  )
  return RAMP[step]
}

function hourLabel(hour) {
  return `${String(hour).padStart(2, '0')}:00`
}

function cellLabel(day, hour) {
  return `${day.label} ${hourLabel(hour)}: ${t(`${KEY}.analytics.heatValue`, { value: valueAt(day.value, hour) })}`
}

const busiestDay = computed(() => Math.max(1, ...props.dayLoads.map((day) => day.lectures)))

const shownTeachers = computed(() =>
  tables.allTeachers ? props.teachers : props.teachers.slice(0, 8),
)
const teacherScale = computed(() =>
  Math.max(1, ...props.teachers.map((teacher) => Math.max(teacher.hours, teacher.max || 0))),
)
const overCount = computed(() => props.teachers.filter((teacher) => teacher.over).length)
const idleRooms = computed(() => props.rooms.filter((room) => !room.minutes).length)
</script>

<style scoped>
.an {
  display: grid;
  gap: 12px;
  padding: 14px;
}

.an__card {
  display: grid;
  gap: 8px;
  padding: 14px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
}

.an__head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
}

.an__head h3 {
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 700;
}

.an__sub,
.an__note {
  margin: 0;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.an__view {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  min-height: 28px;
  padding: 0 10px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
  cursor: pointer;
}

.an__view:hover {
  color: var(--ot-text);
}

.an__view:focus-visible,
.heat__cell:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

/* ---- The score ----------------------------------------------------------------------------- */

.an__status {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  padding: 2px 10px;
  border-radius: var(--ot-r-pill);
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text);
}

.an__status.is-good {
  background: #ecfdf3;
}

.an__status.is-good i {
  color: #0ca30c;
}

.an__status.is-warning {
  background: #fff7e6;
}

.an__status.is-warning i {
  color: #d97706;
}

.an__status.is-critical {
  background: #fff1f2;
}

.an__status.is-critical i {
  color: #d03b3b;
}

.an__hero {
  margin: 0;
  font-size: 3rem;
  font-weight: 700;
  line-height: 1;
  color: var(--ot-text);
}

.an__hero small {
  margin-inline-start: 4px;
  font-size: var(--ot-t-base);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.an__factors {
  display: grid;
  gap: 8px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.an__factor {
  display: grid;
  grid-template-columns: 1fr auto;
  gap: 3px 8px;
  align-items: center;
}

.an__factor-label {
  font-size: var(--ot-t-xs);
  font-weight: 600;
}

.an__factor-label small {
  margin-inline-start: 6px;
  font-weight: 600;
  color: var(--ot-text-faint);
}

.an__factor-value {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  font-variant-numeric: tabular-nums;
}

.an__track {
  grid-column: 1 / -1;
  height: 6px;
  overflow: hidden;
  border-radius: 3px;
  background: #e6effc;
}

.an__track span {
  display: block;
  height: 100%;
  border-radius: 3px;
  background: #2a78d6;
}

/* ---- The heat ------------------------------------------------------------------------------- */

.heat {
  display: grid;
  grid-template-columns: 56px repeat(var(--cols), minmax(0, 1fr));
  gap: 2px;
  align-items: center;
}

.heat__hour {
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: var(--ot-text-faint);
  text-align: center;
  font-variant-numeric: tabular-nums;
  writing-mode: horizontal-tb;
  overflow: hidden;
}

.heat__day {
  overflow: hidden;
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: var(--ot-text-muted);
  text-overflow: ellipsis;
  white-space: nowrap;
}

.heat__cell {
  height: 22px;
  padding: 0;
  border: 0;
  border-radius: 4px;
  cursor: default;
  transition: transform var(--ot-d-fast) var(--ot-ease);
}

.heat__cell:hover {
  transform: scale(1.12);
  box-shadow:
    0 0 0 2px var(--ot-surface),
    0 0 0 3px #2a78d6;
}

.an__readout {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 10px;
  min-height: 20px;
  margin: 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.an__readout b {
  color: var(--ot-text);
}

.ramp {
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: var(--ot-text-faint);
}

.ramp__bar {
  flex: 1;
  height: 6px;
  border-radius: 3px;
  background: linear-gradient(to right, #f4f8fe, #9ec5f4, #3987e5, #184f95, #0d366b);
}

html[dir='rtl'] .ramp__bar {
  background: linear-gradient(to left, #f4f8fe, #9ec5f4, #3987e5, #184f95, #0d366b);
}

.an__table {
  width: 100%;
  border-collapse: collapse;
  font-size: var(--ot-t-2xs);
  font-variant-numeric: tabular-nums;
}

.an__table th,
.an__table td {
  padding: 3px 2px;
  border-bottom: 1px solid var(--ot-border-soft, #eff1fa);
  text-align: center;
}

.an__table th[scope='row'] {
  text-align: start;
}

/* ---- Columns: the days ---------------------------------------------------------------------- */

.cols {
  display: grid;
  grid-auto-flow: column;
  grid-auto-columns: minmax(0, 1fr);
  gap: 8px;
  align-items: end;
  height: 150px;
}

.cols__item {
  display: grid;
  grid-template-rows: auto 1fr auto auto;
  justify-items: center;
  gap: 3px;
  height: 100%;
  min-width: 0;
}

.cols__value {
  font-size: var(--ot-t-xs);
  font-weight: 600;
}

.cols__bar {
  display: flex;
  align-items: flex-end;
  width: 24px;
  height: 100%;
}

.cols__bar span {
  display: block;
  width: 100%;
  min-height: 2px;
  border-radius: 4px 4px 0 0;
  background: #2a78d6;
}

.cols__label {
  max-width: 100%;
  overflow: hidden;
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.cols__sub {
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: var(--ot-text-faint);
}

/* ---- Bars: teachers and rooms ---------------------------------------------------------------- */

.bars {
  display: grid;
  gap: 6px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.bars__row {
  display: grid;
  grid-template-columns: minmax(0, 7.5rem) minmax(0, 1fr) auto;
  gap: 8px;
  align-items: center;
}

.bars__label {
  overflow: hidden;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.bars__track {
  position: relative;
  height: 10px;
  border-radius: 0 4px 4px 0;
  background: #f1f5fb;
}

html[dir='rtl'] .bars__track {
  border-radius: 4px 0 0 4px;
}

.bars__fill {
  position: absolute;
  inset-block: 0;
  inset-inline-start: 0;
  border-radius: 0 4px 4px 0;
  background: #2a78d6;
}

html[dir='rtl'] .bars__fill {
  border-radius: 4px 0 0 4px;
}

.bars__limit {
  position: absolute;
  top: -3px;
  bottom: -3px;
  width: 2px;
  margin-inline-start: -1px;
  background: var(--ot-text);
}

.bars__value {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  font-variant-numeric: tabular-nums;
}

.bars__over {
  color: #d03b3b;
}

.an__alert {
  display: flex;
  align-items: center;
  gap: 6px;
  margin: 0;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text);
}

.an__alert i {
  color: #d03b3b;
}

@media (prefers-reduced-motion: reduce) {
  .heat__cell {
    transition: none;
  }
}
</style>
