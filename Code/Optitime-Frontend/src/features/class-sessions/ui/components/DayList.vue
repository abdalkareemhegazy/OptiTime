<template>
  <section class="dl" :aria-busy="loading ? 'true' : 'false'">
    <header class="dl__head">
      <div class="dl__titles">
        <h2 class="dl__title">
          {{ title }}
          <span v-if="isToday" class="dl__today">{{ t(`${KEY}.week.today`) }}</span>
        </h2>
        <p class="dl__chips">
          <span v-if="weekNo"
            ><i class="bi bi-calendar-week" aria-hidden="true"></i
            >{{ t(`${KEY}.day.week`, { no: weekNo }) }}</span
          >
          <span v-if="summary.sittings"
            ><i class="bi bi-easel" aria-hidden="true"></i
            >{{ t(`${KEY}.day.sittings`, { count: number(summary.sittings) }) }}</span
          >
          <span v-if="nowCount" class="is-now"
            ><i class="bi bi-broadcast" aria-hidden="true"></i
            >{{ t(`${KEY}.day.underWay`, { count: number(nowCount) }) }}</span
          >
          <span v-if="summary.cancelled" class="is-bad">{{
            t(`${KEY}.day.cancelled`, { count: number(summary.cancelled) })
          }}</span>
          <span v-if="summary.makeups" class="is-makeup">{{
            t(`${KEY}.day.makeups`, { count: number(summary.makeups) })
          }}</span>
          <span v-if="summary.moved" class="is-moved">{{
            t(`${KEY}.day.moved`, { count: number(summary.moved) })
          }}</span>
          <span v-if="summary.rescheduled" class="is-moved">{{
            t(`${KEY}.day.rescheduled`, { count: number(summary.rescheduled) })
          }}</span>
        </p>
      </div>
    </header>

    <!-- Finding a lecture -->
    <div class="dl__toolbar">
      <label class="dl__search">
        <i class="bi bi-search" aria-hidden="true"></i>
        <input
          v-model="search"
          type="search"
          :aria-label="t(`${KEY}.day.search`)"
          :placeholder="t(`${KEY}.day.search`)"
        />
      </label>
      <button
        type="button"
        class="dl__more-filters"
        :aria-expanded="filtersOpen ? 'true' : 'false'"
        @click="filtersOpen = !filtersOpen"
      >
        <i class="bi bi-sliders" aria-hidden="true"></i>{{ t(`${KEY}.filters.more`) }}
        <span v-if="filtersActive" class="dl__more-n">{{ number(filtersActive) }}</span>
      </button>
    </div>
    <div class="dl__filters" :class="{ 'is-open': filtersOpen }">
      <slot name="filters"></slot>
    </div>

    <div class="dl__statuses" role="group" :aria-label="t(`${KEY}.filters.status`)">
      <button
        v-for="option in STATUS_FILTERS"
        :key="option"
        type="button"
        class="dl__status"
        :class="[
          `is-${option}`,
          { 'is-on': status === option, 'is-zero': status !== option && statusCount(option) === 0 },
        ]"
        :aria-pressed="status === option ? 'true' : 'false'"
        @click="$emit('status', option)"
      >
        <i v-if="option !== 'all'" :class="STATUS_ICONS[option]" aria-hidden="true"></i>
        {{ t(`${KEY}.filters.statuses.${option}`) }}
        <span v-if="statusCount(option) !== null" class="dl__status-n">{{
          number(statusCount(option))
        }}</span>
      </button>
    </div>

    <div v-if="loading && !sittings.length" class="dl__wait">
      <span v-for="n in 5" :key="n" class="dl__block" :style="{ '--i': n }"></span>
    </div>

    <div v-else-if="error" class="qempty" role="alert">
      <span class="qempty__icon"><i class="bi bi-wifi-off" aria-hidden="true"></i></span>
      <p class="qempty__text">{{ error }}</p>
      <AppButton icon="bi bi-arrow-clockwise" @click="$emit('retry')">{{
        t(`${KEY}.retry`)
      }}</AppButton>
    </div>

    <div v-else-if="off" class="dl__off">
      <span class="dl__off-art" aria-hidden="true">
        <i :class="off.kind === 'exam' ? 'bi bi-pencil-square' : 'bi bi-sun'"></i>
      </span>
      <h3>{{ t(`${KEY}.day.off.${off.kind}`) }}</h3>
      <p>{{ localName(off) }}</p>
    </div>

    <div v-else-if="!sittings.length" class="qempty">
      <span class="qempty__icon"><i class="bi bi-calendar2" aria-hidden="true"></i></span>
      <h3 class="qempty__title">{{ t(`${KEY}.day.none`) }}</h3>
      <p class="qempty__text">
        {{ status !== 'all' ? t(`${KEY}.day.noneFiltered`) : t(`${KEY}.day.noneText`) }}
      </p>
    </div>

    <template v-else>
      <SlotChart
        v-if="slots.length > 1"
        :selected="slot"
        :slots="slots"
        @pick="(value) => (slot = value)"
      />

      <div class="dl__count">
        <span>{{ t(`${KEY}.day.shown`, { count: number(filtered.length) }) }}</span>
        <button v-if="search || slot" type="button" class="dl__reset" @click="resetFinding">
          <i class="bi bi-x-lg" aria-hidden="true"></i>{{ t(`${KEY}.day.showWholeDay`) }}
        </button>
      </div>

      <p v-if="!filtered.length" class="dl__none">
        <i class="bi bi-search" aria-hidden="true"></i>{{ t(`${KEY}.day.noneFound`) }}
      </p>
      <DayTable
        v-else
        :date="date"
        :now-minutes="nowMinutes"
        :sittings="pager.pageItems.value"
        :slot-counts="slotCounts"
        :today="today"
        @open="(sitting) => $emit('open', sitting)"
      />
      <AppPagination
        v-if="filtered.length > pager.pageSize.value"
        :from="pager.from.value"
        :page="pager.page.value"
        :page-size="pager.pageSize.value"
        :to="pager.to.value"
        :total="pager.total.value"
        @update:page="pager.setPage"
        @update:page-size="pager.setPageSize"
      />
    </template>
  </section>
</template>

<script setup>
/**
 * The lectures of one date (Phase 6, step 9): the date and what it holds
 * (how many, under way now, called off, made up, moved), a search across
 * course, section, teacher and room, the page's filters (folded on a phone),
 * the state to show, when the lectures start (a bar for each time, which
 * narrows the table to it), and the table itself, paged. A lecture opens in
 * the side panel.
 */
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppPagination from '@/components/common/AppPagination.vue'
import { usePagination } from '@/lib/usePagination'
import { bySlot, isChanged, KEY, roomName } from '@/features/class-sessions/lib/sittings'
import { STATUS_FILTERS } from '@/features/class-sessions/model/composables/useTermSessionsPage'
import DayTable from '@/features/class-sessions/ui/components/DayTable.vue'
import SlotChart from '@/features/class-sessions/ui/components/SlotChart.vue'
import { number, sayDate } from '@/lib/formats'
import { localName } from '@/lib/names'
import { toMinutes } from '@/lib/clock'

const STATUS_ICONS = {
  cancelled: 'bi bi-x-octagon',
  rescheduled: 'bi bi-calendar-x',
  makeup: 'bi bi-arrow-repeat',
  moved: 'bi bi-signpost-split',
}

const props = defineProps({
  date: { type: String, default: '' },
  today: { type: String, default: '' },
  weekNo: { type: Number, default: null },
  sittings: { type: Array, default: () => [] },
  /** { sittings, cancelled, makeups, moved, rescheduled } for the date, as the term's days count them. */
  summary: { type: Object, default: () => ({}) },
  /** Why the date holds none: { kind: holiday | exam, name_ar, name_en }. */
  off: { type: Object, default: null },
  status: { type: String, default: 'all' },
  /** How many of the page's filters (unit, room, teacher) are set, for the phone's filter button. */
  filtersActive: { type: Number, default: 0 },
  loading: { type: Boolean, default: false },
  error: { type: String, default: '' },
})

defineEmits(['open', 'status', 'retry'])

const { t, locale } = useI18n()

const search = ref('')
const slot = ref('')
const filtersOpen = ref(false)

/* The clock, to tell what is under way today. */
const clock = ref(new Date())
let tick = null
onMounted(() => {
  tick = setInterval(() => (clock.value = new Date()), 60000)
})
onBeforeUnmount(() => clearInterval(tick))
const nowMinutes = computed(() => clock.value.getHours() * 60 + clock.value.getMinutes())
const isToday = computed(() => Boolean(props.date) && props.date === props.today)

const title = computed(() => sayDate(props.date) || '—')

/** The date's lectures by start, the changed first within a time, then by course. */
const ordered = computed(() =>
  bySlot(props.sittings)
    .sort((a, b) => toMinutes(a.start) - toMinutes(b.start))
    .flatMap((group) =>
      [...group.items].sort(
        (a, b) =>
          Number(isChanged(b)) - Number(isChanged(a)) ||
          `${a.course?.code || ''}`.localeCompare(`${b.course?.code || ''}`),
      ),
    ),
)

/** Every starting time of the date, with how many start then (the search counts, the time does not). */
const searched = computed(() => {
  const term = search.value.trim().toLowerCase()
  if (!term) return ordered.value
  return ordered.value.filter((sitting) =>
    [
      sitting.course?.code,
      localName(sitting.course),
      sitting.section?.name,
      localName(sitting.teacher),
      sitting.room?.code,
      roomName(sitting.room, locale.value),
    ].some((value) => `${value || ''}`.toLowerCase().includes(term)),
  )
})

const slots = computed(() => {
  const counts = new Map()
  for (const sitting of searched.value)
    counts.set(sitting.start, (counts.get(sitting.start) || 0) + 1)
  return [...counts.entries()].map(([start, count]) => ({ start, count }))
})

const filtered = computed(() =>
  slot.value ? searched.value.filter((sitting) => sitting.start === slot.value) : searched.value,
)

const slotCounts = computed(() =>
  Object.fromEntries(slots.value.map((item) => [item.start, item.count])),
)

const nowCount = computed(() => {
  if (!isToday.value) return 0
  return props.sittings.filter(
    (sitting) =>
      sitting.status !== 'cancelled' &&
      sitting.status !== 'rescheduled' &&
      nowMinutes.value >= toMinutes(sitting.start) &&
      nowMinutes.value < toMinutes(sitting.end),
  ).length
})

const pager = usePagination(filtered, { pageSize: 25, storageKey: 'optitime.termDay.pageSize' })
watch([search, slot, () => props.status], () => pager.reset())
watch(
  () => props.date,
  () => {
    slot.value = ''
    pager.reset()
  },
)
// A time the search leaves empty is let go.
watch(slots, (list) => {
  if (slot.value && !list.some((item) => item.start === slot.value)) slot.value = ''
})

function resetFinding() {
  search.value = ''
  slot.value = ''
}

/** How many of the date's lectures each state holds, as the term's days count them. */
function statusCount(option) {
  const summary = props.summary ?? {}
  const value = {
    all: summary.sittings,
    cancelled: summary.cancelled,
    rescheduled: summary.rescheduled,
    makeup: summary.makeups,
    moved: summary.moved,
  }[option]
  return value === undefined || value === null ? null : Number(value) || 0
}
</script>

<style scoped src="@/features/room-bookings/ui/styles/bookings-page.css"></style>
<style scoped>
.dl {
  display: grid;
  gap: 14px;
  padding: 18px 20px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-sm);
}

.dl__head {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-start;
  justify-content: space-between;
  gap: 12px;
}

.dl__titles {
  display: grid;
  gap: 8px;
  min-width: 0;
}

.dl__title {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 10px;
  margin: 0;
  font-size: var(--ot-t-lg);
  font-weight: 700;
  color: var(--ot-text);
}

.dl__today {
  padding: 2px 10px;
  border-radius: var(--ot-r-pill);
  background: #4f46e5;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: #fff;
}

.dl__chips {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin: 0;
}

.dl__chips span {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 3px 10px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-2);
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.dl__chips i {
  font-size: var(--ot-t-xs);
}

.dl__chips .is-now {
  background: color-mix(in srgb, #059669 12%, transparent);
  color: #047857;
}

.dl__chips .is-now i {
  animation: ot-blink 1.6s var(--ot-ease) infinite;
}

.dl__chips .is-bad {
  background: color-mix(in srgb, #e11d48 10%, transparent);
  color: #be123c;
}

.dl__chips .is-makeup {
  background: color-mix(in srgb, #7c3aed 10%, transparent);
  color: #6d28d9;
}

.dl__chips .is-moved {
  background: color-mix(in srgb, #0891b2 10%, transparent);
  color: #0e7490;
}

/* ---- Finding a lecture ---- */

.dl__toolbar {
  display: flex;
  gap: 8px;
}

.dl__search {
  position: relative;
  flex: 1;
  display: flex;
  align-items: center;
}

.dl__search i {
  position: absolute;
  inset-inline-start: 14px;
  font-size: 14px;
  color: var(--ot-text-muted);
}

.dl__search input {
  width: 100%;
  height: 44px;
  box-sizing: border-box;
  padding-inline: 40px 14px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-sm);
  color: var(--ot-text);
}

.dl__search input:focus {
  outline: none;
  border-color: #6366f1;
  box-shadow: 0 0 0 3px color-mix(in srgb, #6366f1 16%, transparent);
}

/* The page's filters sit in a row on a wide screen; a phone folds them behind a button. */
.dl__more-filters {
  display: none;
  flex: none;
  align-items: center;
  gap: 6px;
  height: 44px;
  padding: 0 14px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text-muted);
  cursor: pointer;
}

.dl__more-n {
  min-width: 20px;
  padding: 0 6px;
  border-radius: var(--ot-r-pill);
  background: #4f46e5;
  font-size: var(--ot-t-xs);
  color: #fff;
  text-align: center;
}

.dl__more-filters:focus-visible,
.dl__status:focus-visible,
.dl__reset:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.dl__filters {
  display: block;
}

.dl__statuses {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.dl__status {
  --tone: #4f46e5;
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 6px 12px;
  border: 1px solid color-mix(in srgb, var(--tone) 22%, var(--ot-border));
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: color-mix(in srgb, var(--tone) 80%, #0f172a);
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease);
}

.dl__status.is-cancelled {
  --tone: #e11d48;
}

.dl__status.is-rescheduled,
.dl__status.is-moved {
  --tone: #0891b2;
}

.dl__status.is-makeup {
  --tone: #7c3aed;
}

.dl__status.is-zero {
  opacity: 0.55;
}

.dl__status.is-on {
  border-color: transparent;
  background: var(--tone);
  color: #fff;
}

.dl__status-n {
  min-width: 20px;
  padding: 0 7px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, var(--tone) 12%, transparent);
  text-align: center;
  font-variant-numeric: tabular-nums;
}

.dl__status.is-on .dl__status-n {
  background: rgba(255, 255, 255, 0.24);
}

.dl__count {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 6px 12px;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.dl__reset {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 4px 12px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
  cursor: pointer;
}

.dl__none {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  padding: 16px;
  border: 1px dashed var(--ot-border);
  border-radius: var(--ot-r-lg);
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text-muted);
}

/* ---- Waiting, a day off ---- */

.dl__wait {
  display: grid;
  gap: 8px;
}

.dl__block {
  height: 56px;
  border-radius: var(--ot-r-lg);
  background: linear-gradient(
    90deg,
    var(--ot-surface-3) 0%,
    var(--ot-surface-2) 50%,
    var(--ot-surface-3) 100%
  );
  background-size: 200% 100%;
  animation: ot-shimmer 1.2s var(--ot-ease) infinite;
  animation-delay: calc(var(--i) * 80ms);
}

.dl__off {
  display: grid;
  justify-items: center;
  gap: 6px;
  padding: 34px 16px;
  border: 1px dashed color-mix(in srgb, #f59e0b 50%, var(--ot-border));
  border-radius: var(--ot-r-lg);
  background: color-mix(in srgb, #f59e0b 6%, var(--ot-surface));
  text-align: center;
}

.dl__off-art {
  display: grid;
  place-items: center;
  width: 56px;
  height: 56px;
  border-radius: 50%;
  background: color-mix(in srgb, #f59e0b 16%, transparent);
  color: #b45309;
  font-size: var(--ot-t-xl);
}

.dl__off h3 {
  margin: 0;
  font-size: var(--ot-t-base);
  font-weight: 700;
}

.dl__off p {
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text-muted);
}

@media (max-width: 760px) {
  .dl {
    padding: 14px;
  }

  .dl__more-filters {
    display: inline-flex;
  }

  .dl__filters {
    display: none;
  }

  .dl__filters.is-open {
    display: block;
  }

  .dl__statuses {
    flex-wrap: nowrap;
    overflow-x: auto;
    padding-bottom: 2px;
    scrollbar-width: none;
  }

  .dl__status {
    flex: none;
  }
}

@media (prefers-reduced-motion: reduce) {
  .dl__block,
  .dl__chips .is-now i {
    animation: none;
  }

  .dl__status {
    transition: none;
  }
}
</style>
