<template>
  <div class="acp">
    <!-- Hero: today, on a leaf of a desk calendar -->
    <header class="ah">
      <div class="ah__cover" aria-hidden="true">
        <span class="ah__orb ah__orb--a"></span>
        <span class="ah__orb ah__orb--b"></span>
        <span class="ah__mesh"></span>
      </div>

      <div class="ah__body">
        <div class="ah__leaf" aria-hidden="true">
          <div class="ah__leaf-inner">
            <span class="ah__sheet ah__sheet--back"></span>
            <span class="ah__sheet ah__sheet--front">
              <span class="ah__sheet-band">{{ sayDay(cal.today, locale, { month: 'long' }) }}</span>
              <span class="ah__sheet-day">{{ Number(cal.today.slice(8, 10)) }}</span>
              <span class="ah__sheet-wd">{{ sayDay(cal.today, locale, { weekday: 'long' }) }}</span>
            </span>
          </div>
        </div>

        <div class="ah__text">
          <h1 class="ah__title">{{ t(`${KEY}.title`) }}</h1>
          <p class="ah__subtitle">{{ t(`${KEY}.subtitle`) }}</p>
          <ul class="ah__today">
            <li v-if="cal.now.term" class="ah__pill">
              <i class="bi bi-calendar-range" aria-hidden="true"></i>
              {{ localName(cal.now.term) }}
              <template v-if="cal.now.week">
                · {{ t(`${KEY}.hero.week`, { week: cal.now.week }) }}</template
              >
            </li>
            <li v-else-if="cal.data" class="ah__pill ah__pill--muted">
              <i class="bi bi-moon-stars" aria-hidden="true"></i>
              {{ t(`${KEY}.hero.noTerm`) }}
            </li>
            <li v-if="cal.now.holiday" class="ah__pill ah__pill--warn">
              <i class="bi bi-sun" aria-hidden="true"></i>
              {{ localText(cal.now.holiday, 'title') }}
            </li>
            <li
              v-for="exam in cal.now.exams"
              :key="exam.id"
              class="ah__pill"
              :style="{ '--tone': exam.look.tone }"
            >
              <i :class="exam.look.icon" aria-hidden="true"></i>
              {{ localText(exam, 'title') }}
            </li>
            <li v-if="cal.now.open.length" class="ah__pill ah__pill--ok">
              <i class="bi bi-unlock" aria-hidden="true"></i>
              {{ t(`${KEY}.hero.open`, { count: cal.now.open.length }) }}
            </li>
            <li v-if="cal.now.next" class="ah__pill ah__pill--next">
              <i class="bi bi-hourglass-split" aria-hidden="true"></i>
              {{
                t(
                  cal.daysUntil(cal.now.next.first) === 1
                    ? `${KEY}.hero.nextTomorrow`
                    : dayCountKey(`${KEY}.hero.next`, cal.daysUntil(cal.now.next.first)),
                  {
                    what: localText(cal.now.next, 'title'),
                    count: cal.daysUntil(cal.now.next.first),
                  },
                )
              }}
            </li>
          </ul>
        </div>

        <div class="ah__actions">
          <AppButton icon="bi bi-calendar2-plus" variant="primary" @click="feed.show()">
            {{ t(`${KEY}.actions.subscribe`) }}
          </AppButton>
        </div>
      </div>
    </header>

    <!-- The month, its filters, and the view -->
    <section class="cal-bar" :aria-label="t(`${KEY}.toolbar`)">
      <div class="cal-bar__nav">
        <button
          type="button"
          class="cal-bar__arrow cal-bar__arrow--prev"
          :aria-label="t(`${KEY}.prev`)"
          @click="go(-1)"
        >
          <i class="bi bi-chevron-right" aria-hidden="true"></i>
        </button>
        <transition :name="`month-${direction}`" mode="out-in">
          <h2 :key="cal.cursor" class="cal-bar__month">{{ sayMonth(cal.cursor, locale) }}</h2>
        </transition>
        <button
          type="button"
          class="cal-bar__arrow cal-bar__arrow--next"
          :aria-label="t(`${KEY}.next`)"
          @click="go(1)"
        >
          <i class="bi bi-chevron-left" aria-hidden="true"></i>
        </button>
        <button
          type="button"
          class="cal-bar__today"
          :disabled="cal.cursor === monthOfToday"
          @click="goToday()"
        >
          {{ t(`${KEY}.today`) }}
        </button>
        <span v-if="cal.loading && cal.data" class="cal-bar__spin" aria-hidden="true"></span>
      </div>

      <div class="cal-bar__view">
        <SettingsSegmented
          :label="t(`${KEY}.view`)"
          :model-value="cal.view"
          :options="viewOptions"
          @update:model-value="cal.setView($event)"
        />
      </div>

      <div class="cal-bar__filters" role="group" :aria-label="t(`${KEY}.filtersLabel`)">
        <button
          v-for="filter in cal.offered"
          :key="filter"
          type="button"
          class="chip"
          :class="{ 'is-on': isOn(filter) }"
          :aria-pressed="isOn(filter)"
          :style="{ '--tone': FILTER_LOOK[filter].tone }"
          @click="cal.toggleFilter(filter)"
        >
          <i :class="FILTER_LOOK[filter].icon" aria-hidden="true"></i>
          {{ t(`${KEY}.filters.${filter}`) }}
          <span v-if="filter !== 'lectures' && cal.counts[filter]" class="chip__count">{{
            cal.counts[filter]
          }}</span>
        </button>
      </div>
    </section>

    <div class="acp__grid">
      <section class="acp__main" :aria-busy="cal.loading">
        <div v-if="!cal.data && cal.loading" class="acp__skel" aria-hidden="true">
          <span v-for="n in 6" :key="n" :style="{ '--i': n }"></span>
        </div>
        <div v-else-if="cal.failed && !cal.data" class="acp__failed">
          <i class="bi bi-wifi-off" aria-hidden="true"></i>
          <p>{{ t(`${KEY}.failed`) }}</p>
          <AppButton icon="bi bi-arrow-clockwise" @click="cal.reload()">
            {{ t(`${KEY}.retry`) }}
          </AppButton>
        </div>
        <transition v-else :name="`month-${direction}`" mode="out-in">
          <CalendarMonth
            v-if="cal.view === 'month'"
            :key="`m-${cal.cursor}`"
            :events="cal.events"
            :label="sayMonth(cal.cursor, locale)"
            :phone="cal.phone"
            :terms="cal.terms"
            :weeks="cal.weeks"
            @day="cal.openDay($event)"
            @event="cal.openEvent($event)"
          />
          <CalendarAgenda
            v-else
            :key="`a-${cal.cursor}`"
            :days="cal.agenda"
            :today="cal.today"
            @event="cal.openEvent($event)"
          />
        </transition>
      </section>

      <aside class="acp__side">
        <section class="side">
          <h3 class="side__title">
            <i class="bi bi-hourglass-split" aria-hidden="true"></i>
            {{ t(`${KEY}.upcoming.title`) }}
          </h3>
          <ol v-if="cal.upcoming.length" class="up">
            <li v-for="(event, index) in cal.upcoming" :key="event.id" :style="{ '--i': index }">
              <button
                type="button"
                class="up__item"
                :style="{ '--tone': event.look.tone }"
                @click="openFromSide(event)"
              >
                <span class="up__when">
                  <strong>{{ upcomingWhen(event) }}</strong>
                  <small>{{
                    sayDay(event.first, locale, { day: 'numeric', month: 'short' })
                  }}</small>
                </span>
                <span class="up__text">
                  <strong>{{ localText(event, 'title') }}</strong>
                  <small
                    ><i :class="event.look.icon" aria-hidden="true"></i>
                    {{ kindLabel(event, t, locale) }}</small
                  >
                </span>
              </button>
            </li>
          </ol>
          <p v-else class="side__empty">{{ t(`${KEY}.upcoming.empty`) }}</p>
        </section>

        <section class="side">
          <h3 class="side__title">
            <i class="bi bi-palette2" aria-hidden="true"></i>
            {{ t(`${KEY}.legend.title`) }}
          </h3>
          <ul class="legend">
            <li>
              <span class="legend__day legend__day--teaching"></span
              >{{ t(`${KEY}.legend.teaching`) }}
            </li>
            <li>
              <span class="legend__day legend__day--exams"></span>{{ t(`${KEY}.legend.exams`) }}
            </li>
            <li><span class="legend__day legend__day--off"></span>{{ t(`${KEY}.legend.off`) }}</li>
            <li>
              <span class="legend__day legend__day--today"></span>{{ t(`${KEY}.legend.today`) }}
            </li>
          </ul>
        </section>
      </aside>
    </div>
  </div>

  <CalendarDetails
    :day="cal.selectedDay"
    :day-events="cal.dayEvents"
    :event="cal.selected"
    :terms="cal.terms"
    :viewer="cal.viewer"
    @close="cal.closeDetails()"
    @open="cal.openEvent($event)"
  />

  <CalendarSubscribe :feed="feed" :has-lectures="cal.viewer.hasLectures" />
</template>

<script setup>
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import SettingsSegmented from '@/features/user-settings/ui/components/SettingsSegmented.vue'
import {
  FILTER_LOOK,
  dayCountKey,
  kindLabel,
  monthKey,
  sayDay,
  sayMonth,
} from '@/features/academic-calendar/lib/calendarEvents'
import { useAcademicCalendar } from '@/features/academic-calendar/model/composables/useAcademicCalendar'
import { useCalendarFeed } from '@/features/academic-calendar/model/composables/useCalendarFeed'
import CalendarAgenda from '@/features/academic-calendar/ui/components/CalendarAgenda.vue'
import CalendarDetails from '@/features/academic-calendar/ui/components/CalendarDetails.vue'
import CalendarMonth from '@/features/academic-calendar/ui/components/CalendarMonth.vue'
import CalendarSubscribe from '@/features/academic-calendar/ui/components/CalendarSubscribe.vue'
import { localName, localText } from '@/lib/names'

const KEY = 'pages.academicCalendar'

const { t, locale } = useI18n()
const cal = useAcademicCalendar()
const feed = useCalendarFeed()

/** Which way the month slides: forwards or back. */
const direction = ref('next')

const monthOfToday = computed(() => monthKey(cal.today))

const viewOptions = computed(() => [
  { value: 'month', label: t(`${KEY}.views.month`), icon: 'bi bi-calendar3' },
  { value: 'agenda', label: t(`${KEY}.views.agenda`), icon: 'bi bi-list-ul' },
])

function go(step) {
  direction.value = step > 0 ? 'next' : 'prev'
  step > 0 ? cal.next() : cal.prev()
}

function goToday() {
  direction.value = cal.cursor > monthOfToday.value ? 'prev' : 'next'
  cal.goToday()
}

function isOn(filter) {
  return filter === 'lectures' ? cal.lectures : cal.filters.has(filter)
}

/** "Today", "Tomorrow", "In 5 days", or "Now" for what is already running. */
function upcomingWhen(event) {
  const days = cal.daysUntil(event.first)
  if (days < 0) return t(`${KEY}.upcoming.now`)
  if (days === 0) return t(`${KEY}.upcoming.today`)
  if (days === 1) return t(`${KEY}.upcoming.tomorrow`)
  return t(dayCountKey(`${KEY}.upcoming.inDays`, days), { count: days })
}

function openFromSide(event) {
  const target = monthKey(event.first < cal.today ? cal.today : event.first)
  if (target !== cal.cursor) {
    direction.value = target > cal.cursor ? 'next' : 'prev'
    cal.goTo(target)
  }
  cal.openEvent(event)
}
</script>

<style scoped>
.acp {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 16px;
}

/* ---- Hero ------------------------------------------------------------------------------ */

.ah {
  position: relative;
  overflow: hidden;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: linear-gradient(135deg, #f0fdfa, #e0f2fe 55%, #ede9fe);
  box-shadow: var(--ot-shadow-sm);
}

.ah__cover {
  position: absolute;
  inset: 0;
  pointer-events: none;
}

.ah__orb {
  position: absolute;
  border-radius: 50%;
  filter: blur(8px);
}

.ah__orb--a {
  inset-block-start: -120px;
  inset-inline-end: -70px;
  width: 320px;
  height: 320px;
  background: radial-gradient(circle at 35% 35%, rgba(13, 148, 136, 0.24), transparent 70%);
  animation: ot-drift 14s var(--ot-ease-in-out) infinite;
}

.ah__orb--b {
  inset-block-end: -150px;
  inset-inline-start: 18%;
  width: 280px;
  height: 280px;
  background: radial-gradient(circle at 60% 40%, rgba(124, 58, 237, 0.14), transparent 70%);
  animation: ot-drift 18s var(--ot-ease-in-out) infinite reverse;
}

.ah__mesh {
  position: absolute;
  inset: 0;
  background-image:
    linear-gradient(color-mix(in srgb, #0f766e 8%, transparent) 1px, transparent 1px),
    linear-gradient(90deg, color-mix(in srgb, #0f766e 8%, transparent) 1px, transparent 1px);
  background-size: 30px 30px;
  mask-image: radial-gradient(circle at 85% 6%, #000, transparent 70%);
}

.ah__body {
  position: relative;
  display: flex;
  align-items: center;
  gap: 22px;
  padding: 22px 26px;
}

/* Today's leaf, tilted in three dimensions, turning gently. */
.ah__leaf {
  flex: none;
  width: 108px;
  height: 116px;
  perspective: 700px;
}

.ah__leaf-inner {
  position: relative;
  width: 100%;
  height: 100%;
  transform-style: preserve-3d;
  transform: rotateX(14deg) rotateY(-20deg);
  animation: leaf-in 900ms var(--ot-ease-out) backwards;
}

@keyframes leaf-in {
  from {
    opacity: 0;
    transform: rotateX(14deg) rotateY(-20deg) translateZ(-50px);
  }
}

.ah__sheet {
  position: absolute;
  inset: 0;
  margin: auto;
  width: 88px;
  height: 100px;
  border-radius: 14px;
  background: #fff;
  box-shadow: 0 16px 30px rgba(15, 118, 110, 0.24);
}

.ah__sheet--back {
  transform: translateZ(-16px) rotate(-7deg);
  background: #ccfbf1;
}

.ah__sheet--front {
  display: grid;
  grid-template-rows: 24px 1fr auto;
  justify-items: center;
  overflow: hidden;
  transform: translateZ(4px);
  transform-origin: top center;
  animation: leaf-turn 8s var(--ot-ease-in-out) infinite;
}

@keyframes leaf-turn {
  50% {
    transform: translateZ(12px) rotateX(-8deg);
  }
}

.ah__sheet-band {
  display: grid;
  place-items: center;
  width: 100%;
  background: linear-gradient(135deg, #f43f5e, #be123c);
  color: #fff;
  font-size: var(--ot-t-2xs);
  font-weight: 600;
}

.ah__sheet-day {
  align-self: center;
  font-size: var(--ot-t-2xl);
  font-weight: 700;
  line-height: 1;
  color: #0f172a;
  font-variant-numeric: tabular-nums;
}

.ah__sheet-wd {
  padding-bottom: 8px;
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.ah__text {
  flex: 1;
  min-width: 0;
}

.ah__title {
  margin: 0;
  font-size: var(--ot-t-xl);
  font-weight: 700;
  color: #042f2e;
  letter-spacing: var(--ot-track-tight);
}

.ah__subtitle {
  margin: 5px 0 0;
  max-width: 66ch;
  font-size: var(--ot-t-sm);
  color: #115e59;
  line-height: var(--ot-lh-base);
}

.ah__today {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin: 10px 0 0;
  padding: 0;
  list-style: none;
}

.ah__pill {
  --tone: #0f766e;
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 4px 11px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, var(--tone) 12%, #fff);
  color: color-mix(in srgb, var(--tone) 80%, #000);
  font-size: var(--ot-t-xs);
  font-weight: 600;
  animation: ot-settle 480ms var(--ot-ease-out) backwards;
}

.ah__pill--muted {
  --tone: #64748b;
}

.ah__pill--warn {
  --tone: #ea580c;
}

.ah__pill--ok {
  --tone: #059669;
}

.ah__pill--next {
  --tone: #4338ca;
}

.ah__actions {
  flex: none;
  display: flex;
  gap: 8px;
}

/* ---- Toolbar ---------------------------------------------------------------------------- */

.cal-bar {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 10px 16px;
  padding: 12px 14px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-lg);
  background: color-mix(in srgb, var(--ot-surface) 82%, transparent);
  backdrop-filter: blur(10px);
  box-shadow: var(--ot-shadow-xs, 0 1px 2px rgba(15, 23, 42, 0.05));
}

.cal-bar__nav {
  display: flex;
  align-items: center;
  gap: 6px;
}

.cal-bar__arrow,
.cal-bar__today {
  display: grid;
  place-items: center;
  height: 34px;
  border: 1px solid var(--ot-border-soft);
  border-radius: 10px;
  background: var(--ot-surface);
  color: var(--ot-text);
  font: inherit;
  cursor: pointer;
  transition:
    border-color var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-fast) var(--ot-ease-spring);
}

.cal-bar__arrow {
  width: 34px;
}

.cal-bar__arrow:hover,
.cal-bar__today:hover:not(:disabled) {
  border-color: #0d9488;
  transform: translateY(-1px);
}

html[dir='ltr'] .cal-bar__arrow i {
  transform: scaleX(-1);
}

.cal-bar__today {
  padding: 0 12px;
  font-size: var(--ot-t-xs);
  font-weight: 600;
}

.cal-bar__today:disabled {
  opacity: 0.5;
  cursor: default;
}

.cal-bar__arrow:focus-visible,
.cal-bar__today:focus-visible,
.chip:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.cal-bar__month {
  min-width: 150px;
  margin: 0 4px;
  font-size: var(--ot-t-lg);
  font-weight: 700;
  color: var(--ot-text);
  text-align: center;
}

.cal-bar__spin {
  width: 16px;
  height: 16px;
  border: 2px solid color-mix(in srgb, #0d9488 25%, transparent);
  border-top-color: #0d9488;
  border-radius: 50%;
  animation: ot-spin 800ms linear infinite;
}

.cal-bar__view {
  min-width: 220px;
}

.cal-bar__filters {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin-inline-start: auto;
}

.chip {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  height: 32px;
  padding: 0 12px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  color: var(--ot-text-muted);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease),
    border-color var(--ot-d-fast) var(--ot-ease);
}

.chip i {
  color: var(--tone);
}

.chip.is-on {
  border-color: color-mix(in srgb, var(--tone) 45%, transparent);
  background: color-mix(in srgb, var(--tone) 12%, var(--ot-surface));
  color: color-mix(in srgb, var(--tone) 78%, #000);
}

.chip:not(.is-on) {
  opacity: 0.75;
}

.chip__count {
  min-width: 18px;
  padding: 0 5px;
  border-radius: var(--ot-r-pill);
  background: var(--tone);
  color: #fff;
  font-size: var(--ot-t-2xs);
  text-align: center;
}

/* ---- The calendar and its side ---------------------------------------------------------- */

.acp__grid {
  display: grid;
  grid-template-columns: minmax(0, 1fr) 300px;
  gap: 16px;
  align-items: start;
}

.acp__main {
  min-width: 0;
  padding: 14px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: color-mix(in srgb, var(--ot-surface) 70%, transparent);
  backdrop-filter: blur(12px);
  box-shadow: var(--ot-shadow-sm);
}

.acp__skel {
  display: grid;
  gap: 6px;
}

.acp__skel span {
  height: 110px;
  border-radius: var(--ot-r-md);
  background: var(--ot-surface-3);
  animation: fade 1.2s var(--ot-ease-in-out) infinite alternate;
  animation-delay: calc(var(--i) * 90ms);
}

@keyframes fade {
  to {
    opacity: 0.45;
  }
}

.acp__failed {
  display: grid;
  justify-items: center;
  gap: 10px;
  padding: 40px 16px;
  text-align: center;
  color: var(--ot-text-muted);
}

.acp__failed i {
  font-size: 26px;
}

.acp__failed p {
  margin: 0;
  font-size: var(--ot-t-sm);
}

.acp__side {
  display: grid;
  gap: 16px;
  position: sticky;
  top: 16px;
}

.side {
  padding: 14px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-lg);
  background: color-mix(in srgb, var(--ot-surface) 76%, transparent);
  backdrop-filter: blur(12px);
}

.side__title {
  display: flex;
  align-items: center;
  gap: 7px;
  margin: 0 0 10px;
  font-size: var(--ot-t-sm);
  font-weight: 700;
  color: var(--ot-text);
}

.side__title i {
  color: #0d9488;
}

.side__empty {
  margin: 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.up {
  display: grid;
  gap: 6px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.up li {
  animation: ot-settle 420ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--i) * 45ms);
}

.up__item {
  display: flex;
  align-items: center;
  gap: 10px;
  width: 100%;
  padding: 8px;
  border: none;
  border-radius: var(--ot-r-md);
  background: transparent;
  color: var(--ot-text);
  font: inherit;
  text-align: start;
  cursor: pointer;
  transition: background var(--ot-d-fast) var(--ot-ease);
}

.up__item:hover {
  background: color-mix(in srgb, var(--tone) 8%, transparent);
}

.up__item:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.up__when {
  flex: none;
  display: grid;
  justify-items: center;
  width: 64px;
  padding: 5px 4px;
  border-radius: 10px;
  background: color-mix(in srgb, var(--tone) 12%, transparent);
  color: color-mix(in srgb, var(--tone) 80%, #000);
  text-align: center;
}

.up__when strong {
  font-size: var(--ot-t-2xs);
  font-weight: 700;
  line-height: var(--ot-lh-tight);
}

.up__when small {
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  opacity: 0.8;
}

.up__text {
  flex: 1;
  display: grid;
  gap: 1px;
  min-width: 0;
}

.up__text strong {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.up__text small {
  font-size: var(--ot-t-2xs);
  color: var(--ot-text-muted);
}

.up__text small i {
  color: var(--tone);
}

.legend {
  display: grid;
  gap: 7px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.legend li {
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.legend__day {
  flex: none;
  width: 22px;
  height: 16px;
  border: 1px solid var(--ot-border-soft);
  border-radius: 5px;
}

.legend__day--teaching {
  background: color-mix(in srgb, #0d9488 14%, var(--ot-surface));
}

.legend__day--exams {
  background: color-mix(in srgb, #d97706 14%, var(--ot-surface));
}

.legend__day--off {
  background: repeating-linear-gradient(
    135deg,
    color-mix(in srgb, #ea580c 22%, transparent) 0 4px,
    transparent 4px 8px
  );
}

.legend__day--today {
  border: 2px solid #e11d48;
}

/* ---- Months sliding in the direction of travel ----------------------------------------- */

.month-next-enter-active,
.month-next-leave-active,
.month-prev-enter-active,
.month-prev-leave-active {
  transition:
    opacity 220ms var(--ot-ease),
    transform 260ms var(--ot-ease-out);
}

.month-next-enter-from,
.month-prev-leave-to {
  opacity: 0;
  transform: translateX(-18px);
}

.month-next-leave-to,
.month-prev-enter-from {
  opacity: 0;
  transform: translateX(18px);
}

html[dir='ltr'] .month-next-enter-from,
html[dir='ltr'] .month-prev-leave-to {
  transform: translateX(18px);
}

html[dir='ltr'] .month-next-leave-to,
html[dir='ltr'] .month-prev-enter-from {
  transform: translateX(-18px);
}

/* ---- Narrower screens ------------------------------------------------------------------- */

@media (max-width: 1100px) {
  .acp__grid {
    grid-template-columns: minmax(0, 1fr);
  }

  .acp__side {
    position: static;
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

@media (max-width: 760px) {
  .ah__body {
    flex-wrap: wrap;
    padding: 18px;
    gap: 14px;
  }

  .ah__leaf {
    width: 84px;
    height: 92px;
  }

  .ah__sheet {
    width: 72px;
    height: 82px;
  }

  .ah__sheet-day {
    font-size: var(--ot-t-xl);
  }

  .ah__text {
    flex-basis: calc(100% - 100px);
  }

  .ah__actions {
    flex-basis: 100%;
  }

  .cal-bar__filters {
    margin-inline-start: 0;
  }
}

@media (max-width: 640px) {
  .acp__main {
    padding: 10px;
  }

  .acp__side {
    grid-template-columns: minmax(0, 1fr);
  }

  .cal-bar {
    padding: 10px;
  }

  .cal-bar__nav {
    flex-basis: 100%;
    justify-content: space-between;
  }

  .cal-bar__month {
    flex: 1;
    min-width: 0;
    font-size: var(--ot-t-md, 1rem);
  }

  .cal-bar__view {
    flex-basis: 100%;
    min-width: 0;
  }

  .cal-bar__filters {
    flex-wrap: nowrap;
    overflow-x: auto;
    padding-bottom: 2px;
    scrollbar-width: none;
  }

  .chip {
    flex: none;
  }
}

@media (prefers-reduced-motion: reduce) {
  .ah__orb,
  .ah__sheet--front,
  .ah__leaf-inner,
  .ah__pill,
  .up li,
  .cal-bar__spin,
  .acp__skel span {
    animation: none;
  }
}
</style>
