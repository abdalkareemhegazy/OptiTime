<template>
  <div class="td">
    <!-- What is happening right now, or what is next -->
    <div v-if="week.current" class="td__now td__now--live">
      <span class="td__pulse" aria-hidden="true"></span>
      <span class="td__now-text">
        <b>{{ t(`${KEY}.today.now`) }}</b>
        <span>
          {{ courseOf(week.current) }}
          <template v-if="week.current.room_name"> · {{ week.current.room_name }}</template>
        </span>
      </span>
      <span class="td__now-time">{{ t(`${KEY}.today.until`, { time: week.current.end }) }}</span>
    </div>

    <div v-else-if="week.next" class="td__now">
      <span class="td__dot" aria-hidden="true"></span>
      <span class="td__now-text">
        <b>{{ t(`${KEY}.today.next`) }}</b>
        <span>
          {{ courseOf(week.next) }}
          <template v-if="week.next.room_name"> · {{ week.next.room_name }}</template>
        </span>
      </span>
      <span class="td__now-time">
        {{
          week.nextIsToday
            ? t(`${KEY}.today.atTime`, { time: week.next.start })
            : t(`${KEY}.today.onDay`, { day: nextDayLabel, time: week.next.start })
        }}
      </span>
    </div>

    <!-- Today, hour by hour -->
    <ul v-if="week.todaysLectures.length" class="td__list">
      <li
        v-for="(lecture, index) in week.todaysLectures"
        :key="lecture.id"
        class="lec"
        :class="{
          'is-done': isDone(lecture),
          'is-live': week.current && week.current.id === lecture.id,
        }"
        :style="{ '--i': index }"
      >
        <span class="lec__time">
          <b>{{ lecture.start }}</b>
          <small>{{ lecture.end }}</small>
        </span>

        <span class="lec__rail" aria-hidden="true"></span>

        <span class="lec__body">
          <span class="lec__course">{{ courseOf(lecture) }}</span>
          <span class="lec__meta">
            <template v-if="lecture.room_name">
              <i class="bi bi-door-closed" aria-hidden="true"></i>
              {{ lecture.room_name }}
            </template>
            <template v-if="lecture.students?.length">
              <i class="bi bi-people" aria-hidden="true"></i>
              {{ t(`${KEY}.today.students`, { count: lecture.students.length }) }}
            </template>
          </span>
        </span>
      </li>
    </ul>

    <p v-else class="td__empty">
      <i class="bi bi-cup-hot" aria-hidden="true"></i>
      {{ published ? t(`${KEY}.today.nothingToday`) : t(`${KEY}.today.noTimetable`) }}
    </p>
  </div>
</template>

<script setup>
import { useI18n } from 'vue-i18n'

const KEY = 'pages.dashboard.instructor'

const props = defineProps({
  /** The week as the dashboard read it: today, what is on now, what is next. */
  week: { type: Object, required: true },
  /** The next lecture's day, already named, when it is not today. */
  nextDayLabel: { type: String, default: '' },
  published: { type: Boolean, default: false },
})

const { t } = useI18n()

function courseOf(lecture) {
  return [lecture.course_code, lecture.course_name].filter(Boolean).join(' — ')
}

/** A lecture that has already finished, so the list reads as the day passes. */
function isDone(lecture) {
  return !props.week.remainingToday.some((item) => item.id === lecture.id)
}
</script>

<style scoped>
.td {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 14px;
}

/* ---- Now, or next ------------------------------------------------------------- */

.td__now {
  display: flex;
  align-items: center;
  gap: 11px;
  padding: 12px 14px;
  border-radius: var(--ot-r-lg);
  border: 1px solid var(--ot-border);
  background: var(--ot-surface-2);
}

.td__now--live {
  border-color: color-mix(in srgb, var(--ot-emerald) 32%, transparent);
  background: color-mix(in srgb, var(--ot-emerald) 8%, var(--ot-surface));
}

.td__pulse,
.td__dot {
  flex: none;
  width: 10px;
  height: 10px;
  border-radius: 50%;
  background: var(--ot-text-faint);
}

.td__pulse {
  background: var(--ot-emerald);
  box-shadow: 0 0 0 0 color-mix(in srgb, var(--ot-emerald) 60%, transparent);
  animation: pulse 2.2s var(--ot-ease-in-out) infinite;
}

@keyframes pulse {
  70% {
    box-shadow: 0 0 0 9px transparent;
  }
  100% {
    box-shadow: 0 0 0 0 transparent;
  }
}

.td__now-text {
  flex: 1;
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 1px;
  min-width: 0;
}

.td__now-text b {
  font-size: 0.62rem;
  font-weight: 800;
  letter-spacing: 0.04em;
  text-transform: uppercase;
  color: var(--ot-text-faint);
}

.td__now-text span {
  font-size: var(--ot-t-sm);
  font-weight: 700;
  color: var(--ot-text);
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.td__now-time {
  flex: none;
  font-size: var(--ot-t-xs);
  font-weight: 800;
  color: var(--ot-text-muted);
  font-variant-numeric: tabular-nums;
}

/* ---- The day, hour by hour ------------------------------------------------------ */

.td__list {
  margin: 0;
  padding: 0;
  list-style: none;
}

.lec {
  display: flex;
  align-items: stretch;
  gap: 12px;
  padding: 9px 0;
  animation: lec-in 480ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--i) * 60ms + 100ms);
}

@keyframes lec-in {
  from {
    opacity: 0;
    transform: translateY(6px);
  }
}

.lec.is-done {
  opacity: 0.5;
}

.lec__time {
  flex: none;
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 1px;
  min-width: 46px;
  text-align: end;
}

.lec__time b {
  font-size: var(--ot-t-sm);
  font-weight: 900;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.lec__time small {
  font-size: 0.6rem;
  color: var(--ot-text-faint);
  font-variant-numeric: tabular-nums;
}

/* A rail down the day, so the hours read as one column. */
.lec__rail {
  flex: none;
  width: 3px;
  border-radius: 2px;
  background: var(--ot-border);
}

.lec.is-live .lec__rail {
  background: var(--ot-emerald);
}

.lec__body {
  flex: 1;
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 2px;
  min-width: 0;
  padding-block: 1px;
}

.lec__course {
  font-size: var(--ot-t-sm);
  font-weight: 800;
  color: var(--ot-text);
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.lec__meta {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px 12px;
  font-size: 0.64rem;
  color: var(--ot-text-faint);
}

.lec__meta i {
  font-size: 10px;
  margin-inline-end: 3px;
}

.td__empty {
  display: flex;
  align-items: center;
  gap: 9px;
  margin: 0;
  padding: 16px 0;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: var(--ot-text-muted);
}

.td__empty i {
  font-size: 15px;
  color: var(--ot-text-faint);
}

@media (prefers-reduced-motion: reduce) {
  .td__pulse,
  .lec {
    animation: none;
  }
}
</style>
