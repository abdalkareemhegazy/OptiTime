<template>
  <header class="mw-hero">
    <div class="mw-hero__top">
      <div class="mw-hero__text">
        <span class="mw-eyebrow">
          <i class="bi bi-calendar3-week" aria-hidden="true"></i>{{ eyebrow }}
          <template v-if="weekNumber">
            <span aria-hidden="true">·</span
            >{{ t(`${KEY}.hero.weekOf`, { week: weekNumber, of: weekCount || '—' }) }}
          </template>
        </span>
        <h1 class="mw-title">{{ title }}</h1>
        <p class="mw-subtitle">{{ subtitle }}</p>

        <div class="mw-nav">
          <!-- The week switcher: one capsule, the way back and on at its ends -->
          <div
            class="mw-switch"
            :class="{ 'is-busy': loading }"
            role="group"
            :aria-label="t(`${KEY}.hero.navigate`)"
          >
            <button
              type="button"
              class="mw-switch__step"
              :disabled="!canBack || loading"
              :aria-label="t(`${KEY}.hero.previous`)"
              @click="step('back')"
            >
              <i class="bi bi-chevron-left" aria-hidden="true"></i>
            </button>
            <div class="mw-switch__label" aria-live="polite">
              <transition :name="`mw-slide-${direction}`" mode="out-in">
                <span :key="week.start" class="mw-switch__text">
                  <b>{{ range }}</b>
                  <small :class="{ 'is-now': isThisWeek }">{{
                    isThisWeek ? t(`${KEY}.hero.thisWeek`) : relative
                  }}</small>
                </span>
              </transition>
              <span class="mw-switch__load" aria-hidden="true"></span>
            </div>
            <button
              type="button"
              class="mw-switch__step"
              :disabled="!canForward || loading"
              :aria-label="t(`${KEY}.hero.next`)"
              @click="step('forward')"
            >
              <i class="bi bi-chevron-right" aria-hidden="true"></i>
            </button>
          </div>
          <div class="mw-nav__more">
            <transition name="mw-pop">
              <button v-if="!isThisWeek" type="button" class="mw-nav__today" @click="step('today')">
                <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>
                {{ t(`${KEY}.hero.backToThisWeek`) }}
              </button>
            </transition>
            <slot name="actions" />
          </div>
        </div>
      </div>

      <div class="mw-hero__side">
        <div class="mw-skyline" aria-hidden="true">
          <div class="mw-skyline__row">
            <span
              v-for="(tower, index) in towers"
              :key="tower.key"
              class="mw-bar"
              :class="{ 'is-today': tower.isToday, 'is-empty': !tower.minutes }"
              :style="{ '--h': `${tower.height}px`, '--hue': tower.hue, '--i': index }"
            >
              <span class="mw-bar__front"></span>
              <span class="mw-bar__side"></span>
              <span class="mw-bar__top"></span>
            </span>
          </div>
          <span class="mw-skyline__floor"></span>
        </div>
        <button
          v-if="isThisWeek && (live.current || live.next)"
          type="button"
          class="mw-live"
          :class="{ 'is-now': Boolean(live.current) }"
          @click="emit('open', live.current ?? live.next)"
        >
          <span class="mw-live__ring" :style="{ '--p': live.current ? live.progress : 0 }">
            <b v-if="live.current" dir="ltr">{{ live.progress }}%</b>
            <i v-else class="bi bi-hourglass-split" aria-hidden="true"></i>
          </span>
          <span class="mw-live__text">
            <span class="mw-live__flag">
              <i
                :class="live.current ? 'bi bi-broadcast' : 'bi bi-arrow-left-circle'"
                aria-hidden="true"
              ></i>
              {{ live.current ? t(`${KEY}.live.now`) : t(`${KEY}.live.next`) }}
            </span>
            <span class="mw-live__name"
              >{{ (live.current ?? live.next).code }} · {{ (live.current ?? live.next).name }}</span
            >
            <span class="mw-live__meta">
              <span v-if="live.current" dir="ltr">{{
                t(`${KEY}.live.until`, { time: live.current.end })
              }}</span>
              <template v-else>
                <span>{{ whenNext }}</span>
                <span v-if="live.wait !== null && live.wait < 720">{{
                  t(`${KEY}.live.in`, { time: durationLabel(live.wait, t) })
                }}</span>
              </template>
              <span v-if="(live.current ?? live.next).room"
                ><i class="bi bi-geo-alt" aria-hidden="true"></i>
                {{ (live.current ?? live.next).room }}</span
              >
            </span>
          </span>
        </button>
        <p v-else-if="isThisWeek" class="mw-live mw-live--quiet">
          <span class="mw-live__ring" style="--p: 100"
            ><i class="bi bi-check2-all" aria-hidden="true"></i
          ></span>
          <span class="mw-live__text">
            <span class="mw-live__flag">{{ t(`${KEY}.live.doneTitle`) }}</span>
            <span class="mw-live__meta">{{ t(`${KEY}.live.done`) }}</span>
          </span>
        </p>
      </div>
    </div>

    <div v-if="notices.length" class="mw-notices">
      <span
        v-for="notice in notices"
        :key="notice.key"
        class="mw-notice"
        :class="`is-${notice.tone || 'plain'}`"
      >
        <i :class="notice.icon" aria-hidden="true"></i>{{ notice.text }}
      </span>
    </div>

    <div class="mw-stats">
      <div
        v-for="(stat, index) in stats"
        :key="stat.key"
        class="mw-stat"
        :class="{ 'is-warn': stat.tone === 'warn' }"
        :style="{ '--s': index }"
      >
        <span class="mw-stat__label"
          ><i :class="stat.icon" aria-hidden="true"></i>{{ stat.label }}</span
        >
        <span class="mw-stat__value" dir="ltr">
          <AppCountUp v-if="Number.isInteger(stat.value)" :delay="index * 60" :value="stat.value" />
          <template v-else>{{ stat.value ?? '—' }}</template>
          <small v-if="stat.unit">{{ stat.unit }}</small>
        </span>
        <span v-if="stat.note" class="mw-stat__note">{{ stat.note }}</span>
      </div>
    </div>
  </header>
</template>

<script setup>
/**
 * The head of a person's week: which week it is and the way to the ones
 * around it, the week standing up (each day as tall as its hours), what is
 * on now or next, what is different this week, and its figures.
 */
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AppCountUp from '@/components/common/AppCountUp.vue'
import { durationLabel } from '@/features/coordinator-schedule/lib/scheduleBoard'
import { weekStartOf } from '@/lib/clock'
import { countKey } from '@/lib/countKey'
import '@/features/coordinator-schedule/ui/styles/my-week.css'
import { dateFormat, sayDate } from '@/lib/formats'

const KEY = 'pages.myWeek'

const props = defineProps({
  title: { type: String, default: '' },
  subtitle: { type: String, default: '' },
  eyebrow: { type: String, default: '' },
  weekNumber: { type: Number, default: 0 },
  weekCount: { type: Number, default: 0 },
  week: { type: Object, required: true },
  days: { type: Array, default: () => [] },
  isThisWeek: { type: Boolean, default: true },
  canBack: { type: Boolean, default: true },
  canForward: { type: Boolean, default: true },
  loading: { type: Boolean, default: false },
  live: { type: Object, default: () => ({ current: null, next: null, progress: 0, wait: null }) },
  stats: { type: Array, default: () => [] },
  notices: { type: Array, default: () => [] },
  today: { type: String, default: '' },
})
const emit = defineEmits(['back', 'forward', 'today', 'open'])

const { t, locale } = useI18n()

/**
 * The week's dates, said once: "24–30 October", or "31 October – 6 November"
 * across two months, as the reader's language collapses a range.
 */
const range = computed(() => {
  const from = new Date(`${props.week.start}T00:00:00`)
  const to = new Date(`${props.week.end}T00:00:00`)
  const format = dateFormat(locale.value, {
    day: 'numeric',
    month: 'long',
  })
  try {
    if (typeof format.formatRange === 'function') return format.formatRange(from, to)
  } catch {
    // An older browser: the two dates in full.
  }
  return `${sayDate(props.week.start, locale.value, { weekday: false })} – ${sayDate(props.week.end, locale.value, { weekday: false })}`
})

/** Which way the week last moved, so its dates slide the same way. */
const direction = ref('next')

function step(kind) {
  if (kind === 'back') direction.value = 'prev'
  else if (kind === 'forward') direction.value = 'next'
  else direction.value = props.week.start > weekStartOf(props.today) ? 'prev' : 'next'
  emit(kind)
}

/** Where the week shown sits from this one: next week, three weeks ago. */
const relative = computed(() => {
  const start = new Date(`${props.week.start}T00:00:00`)
  const here = new Date(`${weekStartOf(props.today)}T00:00:00`)
  const weeks = Math.round((start - here) / (7 * 86400000))
  if (weeks === 1) return t(`${KEY}.hero.nextWeek`)
  if (weeks === -1) return t(`${KEY}.hero.lastWeek`)
  const count = Math.abs(weeks)
  const key = weeks > 0 ? `${KEY}.hero.weeksAhead` : `${KEY}.hero.weeksBack`
  return t(countKey(key, count, { hundred: true }), { count })
})

const whenNext = computed(() => {
  const next = props.live.next
  if (!next) return ''
  return next.date === props.today
    ? t(`${KEY}.live.todayAt`, { time: next.start })
    : t(`${KEY}.live.dayAt`, { day: t(`common.days.${next.day}`), time: next.start })
})

/** One tower a day, as tall as its hours. */
const towers = computed(() => {
  const most = Math.max(60, ...props.days.map((day) => day.minutes))
  return props.days.map((day, index) => ({
    key: day.key,
    isToday: day.isToday,
    minutes: day.minutes,
    height: Math.round(6 + (day.minutes / most) * 84),
    hue: day.isToday ? 172 : 230 + index * 14,
  }))
})
</script>

<style scoped>
.mw-hero__side {
  display: flex;
  flex-direction: column;
  align-items: stretch;
  gap: 10px;
  width: min(100%, 330px);
}

.mw-hero__side .mw-skyline {
  align-self: center;
}

.mw-live--quiet {
  margin: 0;
  cursor: default;
}

.mw-live--quiet:hover {
  transform: none;
}

.mw-live__text {
  display: flex;
  flex-direction: column;
  gap: 2px;
  min-width: 0;
}

@media (max-width: 900px) {
  .mw-hero__side {
    width: 100%;
  }
}
</style>
