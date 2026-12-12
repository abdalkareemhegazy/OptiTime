<template>
  <div class="st">
    <!-- What is happening right now, or what is next -->
    <div v-if="week.current" class="st__now st__now--live">
      <span class="st__pulse" aria-hidden="true"></span>
      <span class="st__now-text">
        <b>{{ t(`${KEY}.today.now`) }}</b>
        <span>
          {{ courseOf(week.current) }}
          <template v-if="week.current.room_name"> · {{ week.current.room_name }}</template>
        </span>
      </span>
      <span class="st__now-time">{{ t(`${KEY}.today.until`, { time: week.current.end }) }}</span>
    </div>

    <div v-else-if="week.next" class="st__now">
      <span class="st__dot" aria-hidden="true"></span>
      <span class="st__now-text">
        <b>{{ t(`${KEY}.today.next`) }}</b>
        <span>
          {{ courseOf(week.next) }}
          <template v-if="week.next.room_name"> · {{ week.next.room_name }}</template>
        </span>
      </span>
      <span class="st__now-time">
        {{
          week.nextIsToday
            ? t(`${KEY}.today.atTime`, { time: week.next.start })
            : t(`${KEY}.today.onDay`, { day: nextDayLabel, time: week.next.start })
        }}
      </span>
    </div>

    <!-- Today, hour by hour -->
    <ul v-if="week.todaysLectures.length" class="st__list">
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
            <!-- Who is teaching it, which is a student's business rather than
                 how many people are in the room. -->
            <template v-if="lecture.instructor_name">
              <i class="bi bi-person" aria-hidden="true"></i>
              {{ lecture.instructor_name }}
            </template>
          </span>
        </span>
      </li>
    </ul>

    <p v-else class="st__empty">
      <i class="bi bi-cup-hot" aria-hidden="true"></i>
      {{ published ? t(`${KEY}.today.nothingToday`) : t(`${KEY}.today.noTimetable`) }}
    </p>
  </div>
</template>

<script setup>
import { useI18n } from 'vue-i18n'

const KEY = 'pages.dashboard.student'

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
.st {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 14px;
}

/* ---- Now, or next -------------------------------------------------------- */

.st__now {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 10px;
  padding: 11px 14px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface-2);
}

.st__now--live {
  border-color: color-mix(in srgb, var(--ot-danger) 35%, transparent);
  background: color-mix(in srgb, var(--ot-danger) 5%, var(--ot-surface));
}

.st__pulse,
.st__dot {
  flex: none;
  width: 9px;
  height: 9px;
  border-radius: 50%;
  background: var(--ot-text-faint);
}

.st__pulse {
  background: var(--ot-danger);
  animation: st-pulse 1.6s var(--ot-ease) infinite;
}

@keyframes st-pulse {
  50% {
    opacity: 0.3;
    transform: scale(0.8);
  }
}

.st__now-text {
  flex: 1;
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 1px;
  min-width: 0;
}

.st__now-text b {
  font-size: 0.64rem;
  font-weight: 800;
  letter-spacing: 0.06em;
  text-transform: uppercase;
  color: var(--ot-text-faint);
}

.st__now-text span {
  font-size: var(--ot-t-sm);
  font-weight: 700;
  color: var(--ot-text);
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.st__now-time {
  flex: none;
  font-size: var(--ot-t-xs);
  font-weight: 800;
  color: var(--ot-brand-700);
}

/* ---- The day ------------------------------------------------------------- */

.st__list {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 2px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.lec {
  display: flex;
  align-items: stretch;
  gap: 11px;
  padding: 8px 0;
  animation: lec-in 420ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--i) * 60ms);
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
  min-width: 42px;
  text-align: center;
}

.lec__time b {
  font-size: var(--ot-t-sm);
  font-weight: 800;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.lec__time small {
  font-size: 0.6rem;
  color: var(--ot-text-faint);
  font-variant-numeric: tabular-nums;
}

.lec__rail {
  flex: none;
  width: 3px;
  border-radius: 3px;
  background: var(--ot-border);
}

.lec.is-live .lec__rail {
  background: var(--ot-danger);
}

.lec__body {
  flex: 1;
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 2px;
  min-width: 0;
  align-content: center;
}

.lec__course {
  font-size: var(--ot-t-sm);
  font-weight: 700;
  color: var(--ot-text);
}

.lec__meta {
  display: flex;
  flex-wrap: wrap;
  gap: 3px 12px;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.lec__meta i {
  margin-inline-end: 3px;
  color: var(--ot-text-faint);
}

.st__empty {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  padding: 18px 0;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
}

@media (prefers-reduced-motion: reduce) {
  .st__pulse,
  .lec {
    animation: none;
  }
}
</style>
