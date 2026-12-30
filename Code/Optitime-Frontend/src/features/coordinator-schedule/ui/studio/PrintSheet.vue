<template>
  <article class="ps" :dir="dir">
    <header class="ps__head">
      <div class="ps__brand">
        <span class="ps__logo" aria-hidden="true">O</span>
        <span>OptiTime</span>
      </div>
      <div class="ps__titles">
        <h1>{{ title }}</h1>
        <p>{{ subtitle }}</p>
      </div>
      <div class="ps__stamp">
        <b>{{ sessions.length }}</b>
        <span>{{ t(`${KEY}.print.lectures`) }}</span>
      </div>
    </header>

    <div class="ps__grid" :style="{ '--hours': hours.length }">
      <div class="ps__corner"></div>
      <div v-for="hour in hours" :key="hour" class="ps__hour">{{ hourLabel(hour) }}</div>

      <template v-for="day in days" :key="day.value">
        <div class="ps__day" :style="{ height: `${rowHeight(day.value)}px` }">{{ day.label }}</div>
        <div
          class="ps__track"
          :style="{ gridColumn: `span ${hours.length}`, height: `${rowHeight(day.value)}px` }"
        >
          <span
            v-for="band in breaks"
            :key="`b-${band.start}`"
            class="ps__break"
            :style="bandStyle(band)"
          ></span>
          <div
            v-for="item in barsOf(day.value)"
            :key="item.session.id"
            class="ps__card"
            :style="cardStyle(day.value, item)"
          >
            <span class="ps__top">
              <b>{{ item.session.course_code }}</b>
              <span class="ps__time" dir="ltr"
                >{{ item.session.start }}–{{ item.session.end }}</span
              >
            </span>
            <span class="ps__name">{{ item.session.course_name }}</span>
            <span class="ps__line">{{
              [item.session.section_name, item.session.room_name].filter(Boolean).join(' · ')
            }}</span>
            <span v-if="showTeacher" class="ps__line ps__teacher">{{
              item.session.instructor_name
            }}</span>
          </div>
        </div>
      </template>
    </div>

    <footer class="ps__foot">
      <span>{{ t(`${KEY}.print.generated`, { date: today }) }}</span>
      <span>{{ t(`${KEY}.print.footer`) }}</span>
    </footer>
  </article>
</template>

<script setup>
/**
 * One timetable as it is printed and pinned up: a page for one cohort, one
 * teacher, one room or the whole week — days down the side, hours across,
 * each lecture a card with its course, time, group, room and teacher.
 * Drawn for A4 landscape; the print dialog and the PDF export both use it.
 */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { axisOf, breaksOf } from '@/features/coordinator-schedule/lib/boardLayout'
import {
  courseHue,
  laneLayout,
  sessionSpan,
} from '@/features/coordinator-schedule/lib/scheduleBoard'
import { dateFormat } from '@/lib/formats'

const KEY = 'pages.timetableStudio'
/** The sheet's drawing width for the hours, in pixels (an A4 page at 96 dpi, less the day column). */
const TRACK = 948

const props = defineProps({
  title: { type: String, default: '' },
  subtitle: { type: String, default: '' },
  days: { type: Array, default: () => [] },
  sessions: { type: Array, default: () => [] },
  slots: { type: Array, default: () => [] },
  showTeacher: { type: Boolean, default: true },
  /** A lecture's height: thinner on a page whose days would not fit otherwise (see paginateDays). */
  lane: { type: Number, default: 52 },
})

const { t, locale } = useI18n()
const dir = computed(() => (locale.value === 'ar' ? 'rtl' : 'ltr'))
const today = computed(() =>
  dateFormat(locale.value, {
    dateStyle: 'long',
  }).format(new Date()),
)

const axis = computed(() => axisOf(props.slots, props.sessions))
const hours = computed(() => {
  const out = []
  for (let minute = axis.value.start; minute < axis.value.end; minute += 60) out.push(minute / 60)
  return out
})
const ppx = computed(() => TRACK / Math.max(60, axis.value.end - axis.value.start))
const breaks = computed(() => breaksOf(props.slots))

const byDay = computed(() => {
  const map = new Map()
  for (const day of props.days) map.set(day.value, [])
  for (const session of props.sessions) map.get(session.day)?.push(session)
  return map
})

const lanes = computed(() => {
  const out = new Map()
  for (const [day, list] of byDay.value) {
    const layout = laneLayout(list)
    out.set(day, {
      layout,
      count: Math.max(1, ...[...layout.values()].map((entry) => entry.lanes)),
    })
  }
  return out
})

function rowHeight(day) {
  return Math.max(props.lane + 12, (lanes.value.get(day)?.count ?? 1) * props.lane + 8)
}

function barsOf(day) {
  const layout = lanes.value.get(day)?.layout ?? new Map()
  return (byDay.value.get(day) ?? []).map((session) => ({
    session,
    span: sessionSpan(session),
    lane: layout.get(session.id)?.lane ?? 0,
  }))
}

function hourLabel(hour) {
  return `${String(hour).padStart(2, '0')}:00`
}

function bandStyle(band) {
  return {
    insetInlineStart: `${(band.start - axis.value.start) * ppx.value}px`,
    width: `${(band.end - band.start) * ppx.value}px`,
  }
}

function cardStyle(day, item) {
  const count = lanes.value.get(day)?.count ?? 1
  const top = (rowHeight(day) - count * props.lane) / 2
  const hue = courseHue(item.session.course_code || item.session.course_id || item.session.id)
  return {
    '--h': hue,
    insetInlineStart: `${(item.span.start - axis.value.start) * ppx.value + 1}px`,
    width: `${Math.max(30, (item.span.end - item.span.start) * ppx.value - 2)}px`,
    top: `${top + item.lane * props.lane + 2}px`,
    height: `${props.lane - 4}px`,
  }
}
</script>

<style scoped>
.ps {
  width: 1120px;
  padding: 26px 30px 20px;
  background: #ffffff;
  color: #14162e;
  font-family: var(--ot-font-ui);
}

.ps__head {
  display: flex;
  align-items: center;
  gap: 18px;
  padding-bottom: 14px;
  border-bottom: 3px solid #6d5efc;
}

.ps__brand {
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: 15px;
  font-weight: 700;
  color: #4a32cf;
}

.ps__logo {
  display: grid;
  place-items: center;
  width: 30px;
  height: 30px;
  border-radius: 9px;
  background: linear-gradient(135deg, #6d5efc, #a855f7);
  color: #fff;
}

.ps__titles {
  flex: 1;
}

.ps__titles h1 {
  margin: 0;
  font-size: 22px;
  font-weight: 700;
}

.ps__titles p {
  margin: 2px 0 0;
  font-size: 12px;
  font-weight: 600;
  color: #5b6081;
}

.ps__stamp {
  display: grid;
  justify-items: center;
  padding: 6px 14px;
  border: 1px solid #e7e9f6;
  border-radius: 12px;
}

.ps__stamp b {
  font-size: 18px;
}

.ps__stamp span {
  font-size: 10px;
  color: #5b6081;
}

.ps__grid {
  display: grid;
  grid-template-columns: 110px repeat(var(--hours), 1fr);
  width: 1060px;
  margin-top: 14px;
  border: 1px solid #d5d9ee;
  border-radius: 12px;
  overflow: hidden;
}

.ps__corner,
.ps__hour {
  height: 28px;
  background: #eef0ff;
  border-bottom: 1px solid #d5d9ee;
}

.ps__hour {
  display: grid;
  place-items: center;
  border-inline-start: 1px solid #e7e9f6;
  font-size: 11px;
  font-weight: 600;
  color: #4a32cf;
}

.ps__day {
  display: grid;
  align-items: center;
  padding-inline: 12px;
  border-bottom: 1px solid #e7e9f6;
  background: #fafbff;
  font-size: 13px;
  font-weight: 700;
}

.ps__track {
  position: relative;
  border-bottom: 1px solid #e7e9f6;
  background-image: repeating-linear-gradient(
    to right,
    #eef0f8 0,
    #eef0f8 1px,
    transparent 1px,
    transparent calc(948px / var(--hours))
  );
}

[dir='rtl'] .ps__track {
  background-image: repeating-linear-gradient(
    to left,
    #eef0f8 0,
    #eef0f8 1px,
    transparent 1px,
    transparent calc(948px / var(--hours))
  );
}

.ps__break {
  position: absolute;
  inset-block: 0;
  background: repeating-linear-gradient(-45deg, #f1f2f8 0 5px, transparent 5px 10px);
}

.ps__card {
  position: absolute;
  container-type: size;
  display: flex;
  flex-direction: column;
  padding: 2px 6px 2px 8px;
  overflow: hidden;
  border: 1px solid hsl(var(--h) 60% 80%);
  border-inline-start: 4px solid hsl(var(--h) 70% 50%);
  border-radius: 7px;
  background: hsl(var(--h) 90% 96%);
  color: hsl(var(--h) 55% 20%);
  /* Cairo stands tall: lines get the height its letters need, or they are cut. */
  line-height: 1.45;
}

.ps__top {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  gap: 6px;
  min-width: 0;
}

.ps__top b {
  font-size: 10px;
  font-weight: 700;
  white-space: nowrap;
}

.ps__time {
  font-size: 8.5px;
  font-weight: 600;
  opacity: 0.85;
  white-space: nowrap;
}

/* Cut across, never up and down: an ellipsis without clipping a letter's top. */
.ps__name,
.ps__line {
  min-width: 0;
  overflow-x: clip;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.ps__name {
  font-size: 9.5px;
  font-weight: 600;
}

.ps__line {
  font-size: 8.5px;
  font-weight: 600;
  opacity: 0.85;
}

/* Fewer lines as a page's lanes get thinner (the heights are the card's inside). */
@container (max-height: 53px) {
  .ps__teacher {
    display: none;
  }
}

@container (max-height: 40px) {
  .ps__line {
    display: none;
  }
}

@container (max-height: 27px) {
  .ps__name,
  .ps__time {
    display: none;
  }
}

.ps__foot {
  display: flex;
  justify-content: space-between;
  margin-top: 12px;
  font-size: 10px;
  color: #9298b8;
}
</style>
