<template>
  <div class="wa">
    <div class="wa__strip" role="tablist" :aria-label="t(`${KEY}.agenda.days`)">
      <button
        v-for="item in days"
        :key="item.key"
        type="button"
        role="tab"
        class="wa__pill"
        :class="{
          'is-on': item.key === chosen,
          'is-today': item.isToday,
          'is-empty': !item.held,
          'is-paused': item.pause?.stops,
        }"
        :aria-selected="item.key === chosen ? 'true' : 'false'"
        @click="chosen = item.key"
      >
        <span class="wa__wd">{{ t(`common.days.${item.day}`) }}</span>
        <b class="wa__num" dir="ltr">{{ Number(item.key.slice(8, 10)) }}</b>
        <span class="wa__dots" aria-hidden="true">
          <span
            v-for="sitting in item.sittings.slice(0, 4)"
            :key="sitting.id"
            :style="{ '--hue': sitting.hue }"
            :class="{ 'is-off': !sitting.held }"
          ></span>
        </span>
      </button>
    </div>

    <section v-if="day" class="wa__day" role="tabpanel">
      <header class="wa__head">
        <h3>{{ sayDate(day.key) }}</h3>
        <span v-if="day.held" class="wa__sum">{{
          t(`${KEY}.daySum`, { count: day.held, hours: hoursOf(day.minutes) })
        }}</span>
      </header>

      <p
        v-if="day.pause"
        class="wa__pause"
        :style="{ '--tone': day.pause.look?.tone || '#ea580c' }"
      >
        <i :class="day.pause.look?.icon || 'bi bi-sun'" aria-hidden="true"></i>{{ day.pause.name }}
      </p>

      <ol v-if="day.sittings.length" class="wa__list">
        <li v-for="sitting in day.sittings" :key="sitting.id" class="wa__item">
          <span class="wa__time" dir="ltr">
            <b>{{ sitting.start }}</b>
            <small>{{ sitting.end }}</small>
          </span>
          <SittingCard
            :sitting="sitting"
            :role="role"
            :current="sitting.id === currentId"
            :past="day.isPast || (day.isToday && toMinutes(sitting.end) <= nowMinutes)"
            :dim="Boolean(highlight) && !highlight.has(sitting.sessionId)"
            @open="emit('open', $event)"
          />
        </li>
      </ol>
      <div v-else class="wa__none">
        <i class="bi bi-cup-hot" aria-hidden="true"></i>
        <span>{{ t(`${KEY}.agenda.none`) }}</span>
        <button v-if="nextBusy" type="button" class="wa__jump" @click="chosen = nextBusy.key">
          {{ t(`${KEY}.agenda.jump`, { day: t(`common.days.${nextBusy.day}`) }) }}
        </button>
      </div>
    </section>
  </div>
</template>

<script setup>
/**
 * A person's week on a phone: the week's days in a strip, each with a dot
 * for every lecture, and the day chosen as a timeline. It opens on today, or
 * on the next day that has lectures, rather than on an empty day.
 */
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import SittingCard from '@/features/coordinator-schedule/ui/components/myweek/SittingCard.vue'
import { hoursOf, toMinutes } from '@/lib/clock'
import { sayDate } from '@/lib/formats'

const KEY = 'pages.myWeek'

const props = defineProps({
  days: { type: Array, default: () => [] },
  role: { type: String, default: 'student' },
  now: { type: Date, default: () => new Date() },
  currentId: { type: String, default: '' },
  highlight: { type: Set, default: null },
})
const emit = defineEmits(['open'])

const { t } = useI18n()

const chosen = ref('')
const nowMinutes = computed(() => props.now.getHours() * 60 + props.now.getMinutes())
const day = computed(
  () => props.days.find((item) => item.key === chosen.value) ?? props.days[0] ?? null,
)

/** The next day of the week with lectures, after the one chosen. */
const nextBusy = computed(
  () => props.days.find((item) => item.key > (day.value?.key ?? '') && item.held > 0) ?? null,
)

function pick() {
  const days = props.days
  if (!days.length) return
  if (days.some((item) => item.key === chosen.value)) return
  const today = days.find((item) => item.isToday)
  const ahead = days.find((item) => !item.isPast && item.held > 0)
  chosen.value = (
    today && today.held > 0
      ? today
      : (ahead ?? today ?? days.find((item) => item.held > 0) ?? days[0])
  ).key
}

watch(() => props.days.map((item) => `${item.key}:${item.held}`).join(','), pick, {
  immediate: true,
})
</script>

<style scoped>
.wa {
  display: flex;
  flex-direction: column;
  gap: 12px;
  min-width: 0;
}

.wa__strip {
  display: flex;
  gap: 6px;
  padding: 2px 2px 6px;
  overflow-x: auto;
  scrollbar-width: none;
  scroll-snap-type: x mandatory;
}

.wa__strip::-webkit-scrollbar {
  display: none;
}

.wa__pill {
  display: flex;
  flex: 1 0 58px;
  flex-direction: column;
  align-items: center;
  gap: 2px;
  min-height: 74px;
  padding: 8px 4px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface);
  font: inherit;
  color: var(--ot-text);
  cursor: pointer;
  scroll-snap-align: start;
  transition:
    transform var(--ot-d-fast) var(--ot-ease),
    background var(--ot-d-fast) var(--ot-ease);
}

.wa__pill:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.wa__pill.is-today {
  border-color: var(--ot-brand-400);
}

.wa__pill.is-on {
  border-color: transparent;
  background: linear-gradient(160deg, var(--ot-brand-600), #0f766e);
  color: #fff;
  transform: translateY(-2px);
  box-shadow: 0 12px 24px -14px rgba(49, 46, 129, 0.8);
}

.wa__pill.is-empty:not(.is-on) {
  opacity: 0.6;
}

.wa__pill.is-paused:not(.is-on) {
  background: #fff7ed;
}

.wa__wd {
  font-size: var(--ot-t-2xs);
  font-weight: 600;
}

.wa__num {
  font-family: var(--ot-font-en);
  font-size: var(--ot-t-lg);
  font-weight: 700;
  line-height: 1.1;
}

.wa__dots {
  display: flex;
  gap: 3px;
  min-height: 6px;
}

.wa__dots span {
  width: 6px;
  height: 6px;
  border-radius: 50%;
  background: hsl(var(--hue) 65% 50%);
}

.wa__dots span.is-off {
  background: #e11d48;
}

.wa__pill.is-on .wa__dots span {
  box-shadow: 0 0 0 1px #fff;
}

.wa__day {
  display: flex;
  flex-direction: column;
  gap: 10px;
}

.wa__head {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  justify-content: space-between;
  gap: 4px 10px;
}

.wa__head h3 {
  margin: 0;
  font-size: var(--ot-t-base);
  font-weight: 700;
}

.wa__sum {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-brand-700);
}

.wa__pause {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  padding: 8px 12px;
  border-radius: var(--ot-r-md);
  background: color-mix(in srgb, var(--tone) 14%, var(--ot-surface));
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--tone);
}

.wa__list {
  display: flex;
  flex-direction: column;
  gap: 10px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.wa__item {
  display: grid;
  grid-template-columns: 50px minmax(0, 1fr);
  align-items: stretch;
  gap: 10px;
}

.wa__time {
  position: relative;
  display: flex;
  flex-direction: column;
  align-items: center;
  padding-top: 6px;
  font-family: var(--ot-font-en);
}

.wa__time::after {
  content: '';
  flex: 1;
  width: 2px;
  margin-top: 6px;
  border-radius: 2px;
  background: linear-gradient(180deg, var(--ot-border), transparent);
}

.wa__time b {
  font-size: var(--ot-t-sm);
  font-weight: 700;
}

.wa__time small {
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.wa__item :deep(.sc) {
  min-height: 92px;
}

.wa__none {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: center;
  gap: 8px;
  padding: 26px 12px;
  border: 1px dashed var(--ot-border);
  border-radius: var(--ot-r-lg);
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.wa__jump {
  min-height: 34px;
  padding: 0 14px;
  border: 0;
  border-radius: var(--ot-r-pill);
  background: var(--ot-brand-600);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: #fff;
  cursor: pointer;
}
</style>
