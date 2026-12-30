<template>
  <div class="qp ts">
    <!-- Hero -->
    <header class="qh">
      <div class="qh__cover" aria-hidden="true">
        <span class="qh__orb qh__orb--a"></span>
        <span class="qh__orb qh__orb--b"></span>
        <span class="qh__mesh"></span>
      </div>

      <div class="qh__body">
        <div class="qh__rig" aria-hidden="true">
          <div class="qh__rig-inner">
            <span class="qh__box qh__box--base"></span>
            <span class="qh__box qh__box--top">
              <i class="bi bi-calendar2-week qh__face"></i>
            </span>
          </div>
        </div>
        <div class="qh__text">
          <h1 class="qh__title">{{ t(`${KEY}.title`) }}</h1>
          <p class="qh__subtitle">{{ t(`${KEY}.subtitle`) }}</p>
        </div>
        <!-- Where the term's lectures stand on their dates -->
        <div
          v-if="overview && term"
          class="qh__actions tsb"
          :class="`is-${buildState}`"
          aria-live="polite"
        >
          <span class="tsb__icon" aria-hidden="true">
            <i :class="BUILD_ICONS[buildState]"></i>
          </span>
          <span class="tsb__text">
            <strong>{{ t(`${KEY}.build.states.${buildState}.title`) }}</strong>
            <span>{{ buildDetail }}</span>
          </span>
          <AppButton
            v-if="overview.can.build && overview.inForce"
            class="tsb__action"
            icon="bi bi-arrow-repeat"
            :loading="building"
            variant="ghost"
            @click="buildNow"
          >
            {{ t(`${KEY}.build.now`) }}
          </AppButton>
        </div>
      </div>

      <dl class="qh__stats ts__stats">
        <div
          v-for="(stat, index) in statCells"
          :key="stat.key"
          class="stat"
          :style="{ '--s': index }"
        >
          <dt class="stat__label">
            <i :class="stat.icon" aria-hidden="true"></i>
            {{ stat.label }}
          </dt>
          <dd class="stat__value" :class="stat.tone ? `stat__value--${stat.tone}` : ''">
            <AppCountUp v-if="stat.value !== null" :delay="index * 80" :value="stat.value" />
            <span v-else>—</span>
          </dd>
        </div>
      </dl>
    </header>

    <section v-if="loadError" class="qempty" role="alert">
      <span class="qempty__icon"><i class="bi bi-wifi-off" aria-hidden="true"></i></span>
      <h2 class="qempty__title">{{ t(`${KEY}.errors.title`) }}</h2>
      <p class="qempty__text">{{ loadError }}</p>
      <AppButton icon="bi bi-arrow-clockwise" @click="reload">{{ t(`${KEY}.retry`) }}</AppButton>
    </section>

    <section v-else-if="loading" class="ts__wait" aria-busy="true">
      <span v-for="n in 3" :key="n" class="ts__block" :style="{ '--i': n }"></span>
    </section>

    <section v-else-if="overview && !term" class="qempty">
      <span class="qempty__icon"><i class="bi bi-calendar-x" aria-hidden="true"></i></span>
      <h2 class="qempty__title">{{ t(`${KEY}.noTerm.title`) }}</h2>
      <p class="qempty__text">{{ t(`${KEY}.noTerm.text`) }}</p>
    </section>

    <template v-else-if="overview">
      <!-- A term without a published timetable: only the term to pick -->
      <section v-if="!overview.inForce" class="finder ts__term-only">
        <label class="fld">
          <span class="fld__label">{{ t(`${KEY}.filters.term`) }}</span>
          <span class="fld__control">
            <i class="bi bi-calendar3" aria-hidden="true"></i>
            <select v-model="filters.term">
              <option v-for="item in overview.terms" :key="item.id" :value="item.id">
                {{ localName(item) }}
              </option>
            </select>
            <i class="bi bi-chevron-down fld__chev" aria-hidden="true"></i>
          </span>
        </label>
      </section>

      <section v-if="!overview.inForce" class="qempty">
        <span class="qempty__icon"><i class="bi bi-broadcast" aria-hidden="true"></i></span>
        <h2 class="qempty__title">{{ t(`${KEY}.notPublished.title`) }}</h2>
        <p class="qempty__text">{{ t(`${KEY}.notPublished.text`) }}</p>
        <AppButton
          icon="bi bi-layers"
          tag="RouterLink"
          :to="{ name: 'timetable-versions', query: { semester: term.id } }"
        >
          {{ t(`${KEY}.notPublished.action`) }}
        </AppButton>
      </section>

      <template v-else>
        <WeekStrip
          :at-end="!date || weekStartOf(date) >= lastWeekStart"
          :at-start="!date || weekStartOf(date) <= firstDay"
          :days="week"
          :selected="date"
          :show-today="todayInTerm && !week.some((item) => item.date === overview.today)"
          :today="overview.today"
          :week-no="weekNo"
          :weeks="Number(overview.totals?.weeks) || 0"
          @pick="pickDate"
          @step="stepWeek"
          @today="goToday"
        >
          <template #aside>
            <label class="fld ts__term">
              <span class="fld__control">
                <i class="bi bi-calendar3" aria-hidden="true"></i>
                <select v-model="filters.term" :aria-label="t(`${KEY}.filters.term`)">
                  <option v-for="item in overview.terms" :key="item.id" :value="item.id">
                    {{ localName(item) }}
                  </option>
                </select>
                <i class="bi bi-chevron-down fld__chev" aria-hidden="true"></i>
              </span>
            </label>
          </template>
        </WeekStrip>

        <DayList
          :date="date"
          :error="day.error"
          :filters-active="filtersActive"
          :loading="day.loading"
          :off="day.data?.day?.off ?? dayByDate.get(date)?.off ?? null"
          :sittings="day.data?.sittings ?? []"
          :status="filters.status"
          :summary="dayByDate.get(date) ?? {}"
          :today="overview.today"
          :week-no="weekNo"
          @open="(sitting) => sittingPanel.open(sitting.id)"
          @retry="readDay"
          @status="(value) => (filters.status = value)"
        >
          <template #filters>
            <div class="ts__filter-row" :aria-label="t(`${KEY}.filters.label`)" role="group">
              <label v-if="unitGroups.length" class="fld">
                <span class="fld__control">
                  <i class="bi bi-diagram-3" aria-hidden="true"></i>
                  <select v-model="filters.unit" :aria-label="t(`${KEY}.filters.unit`)">
                    <option value="">{{ t(`${KEY}.filters.anyUnit`) }}</option>
                    <GroupedOptions :groups="unitGroups" />
                  </select>
                  <i class="bi bi-chevron-down fld__chev" aria-hidden="true"></i>
                </span>
              </label>
              <label class="fld">
                <span class="fld__control">
                  <i class="bi bi-door-open" aria-hidden="true"></i>
                  <select v-model="filters.room" :aria-label="t(`${KEY}.filters.room`)">
                    <option value="">{{ t(`${KEY}.filters.anyRoom`) }}</option>
                    <GroupedOptions :groups="roomGroups" />
                  </select>
                  <i class="bi bi-chevron-down fld__chev" aria-hidden="true"></i>
                </span>
              </label>
              <label class="fld">
                <span class="fld__control">
                  <i class="bi bi-person-video3" aria-hidden="true"></i>
                  <select v-model="filters.teacher" :aria-label="t(`${KEY}.filters.teacher`)">
                    <option value="">{{ t(`${KEY}.filters.anyTeacher`) }}</option>
                    <GroupedOptions :groups="teacherGroups" />
                  </select>
                  <i class="bi bi-chevron-down fld__chev" aria-hidden="true"></i>
                </span>
              </label>
              <button v-if="filtersActive" type="button" class="ts__clear" @click="clearFilters">
                <i class="bi bi-x-lg" aria-hidden="true"></i>{{ t(`${KEY}.filters.clear`) }}
              </button>
            </div>
          </template>
        </DayList>
      </template>
    </template>
  </div>

  <AppSidePanel
    :close-label="t(`${KEY}.section.close`)"
    :eyebrow="panelEyebrow"
    icon="bi bi-calendar2-event"
    :open="sittingPanel.panel.open"
    :title="panelTitle"
    tone="violet"
    @close="sittingPanel.close"
  >
    <template #tools>
      <div
        ref="tabsEl"
        class="tabs"
        role="tablist"
        :aria-label="t(`${KEY}.sitting.tabs.label`)"
        @keydown="onTabKey"
      >
        <button
          v-for="item in PANEL_TABS"
          :id="`ts-tab-${item.id}`"
          :key="item.id"
          type="button"
          class="tabs__btn"
          role="tab"
          :class="{ 'is-on': sittingPanel.panel.tab === item.id }"
          aria-controls="ts-tab-panel"
          :aria-selected="sittingPanel.panel.tab === item.id ? 'true' : 'false'"
          :tabindex="sittingPanel.panel.tab === item.id ? 0 : -1"
          @click="sittingPanel.panel.tab = item.id"
        >
          <i :class="item.icon" aria-hidden="true"></i>
          <span>{{ t(`${KEY}.sitting.tabs.${item.id}`) }}</span>
        </button>
      </div>
    </template>

    <div id="ts-tab-panel" role="tabpanel" :aria-labelledby="`ts-tab-${sittingPanel.panel.tab}`">
      <SittingDetails
        v-if="sittingPanel.panel.tab === 'sitting'"
        :alternatives="sittingPanel.alternatives"
        :can-send="sittingPanel.canSend.value"
        :check="sittingPanel.check"
        :data="sittingPanel.panel.data"
        :end="sittingPanel.end.value"
        :error="sittingPanel.panel.error"
        :form="sittingPanel.form"
        :loading="sittingPanel.panel.loading"
        :manages="sittingPanel.manages.value"
        :start-options="sittingPanel.startOptions.value"
        :today="overview?.today || ''"
        @cancel-form="sittingPanel.cancelForm"
        @go="(id) => sittingPanel.open(id)"
        @pick-alternative="sittingPanel.pickAlternative"
        @suggest="sittingPanel.suggest"
        @set="(field, value) => (sittingPanel.form[field] = value)"
        @start="sittingPanel.startForm"
        @submit="sittingPanel.submit"
      />
      <SectionSittings
        v-else
        :data="sittingPanel.section.data"
        :error="sittingPanel.section.error"
        :focus="sittingPanel.panel.id"
        :loading="sittingPanel.section.loading"
        :today="overview?.today || ''"
        @pick="(id) => sittingPanel.open(id)"
      />
    </div>
  </AppSidePanel>
</template>

<script setup>
/**
 * The term lived through, date by date (Phase 6, step 9): the published
 * timetable laid on the term's dates — each weekly lecture on every date it
 * is held, around holidays and exam pauses and in its own weeks, with what
 * was decided about each sitting — a week at a time, the sittings of a date,
 * and one sitting in a side panel: what changed it and when, what the
 * coordinator may change about it now (part 2), and its section's sittings
 * across the term.
 */
import { computed, nextTick, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import AppButton from '@/components/common/AppButton.vue'
import AppCountUp from '@/components/common/AppCountUp.vue'
import AppSidePanel from '@/components/common/AppSidePanel.vue'
import GroupedOptions from '@/components/common/GroupedOptions.vue'
import { sittingLabel } from '@/features/class-sessions/lib/sittings'
import { useSittingPanel } from '@/features/class-sessions/model/composables/useSittingPanel'
import { useTermSessionsPage } from '@/features/class-sessions/model/composables/useTermSessionsPage'
import DayList from '@/features/class-sessions/ui/components/DayList.vue'
import SectionSittings from '@/features/class-sessions/ui/components/SectionSittings.vue'
import SittingDetails from '@/features/class-sessions/ui/components/SittingDetails.vue'
import WeekStrip from '@/features/class-sessions/ui/components/WeekStrip.vue'
import { useOptionGroups } from '@/lib/useOptionGroups'
import { numberFormat, sayDate, shortDateTime } from '@/lib/formats'
import { localName } from '@/lib/names'

const BUILD_ICONS = {
  ready: 'bi bi-calendar-check',
  pending: 'bi bi-hourglass-split',
  stale: 'bi bi-arrow-repeat',
  failed: 'bi bi-exclamation-triangle',
  unpublished: 'bi bi-broadcast',
}

const { t, locale } = useI18n()
const { byBuilding, departmentName, groupChoices } = useOptionGroups()

const {
  KEY,
  overview,
  loading,
  loadError,
  term,
  filters,
  date,
  day,
  days,
  dayByDate,
  week,
  weekNo,
  firstDay,
  lastDay,
  building,
  reload,
  readDay,
  pickDate,
  stepWeek,
  goToday,
  buildNow,
} = useTermSessionsPage()

/** One sitting in the side panel; a change saved there is read back on the page. */
const sittingPanel = useSittingPanel({ onChanged: reload })

// A link that names a lecture (?sitting=, from the substitutes page) opens it.
const route = useRoute()
onMounted(() => {
  const id = `${route.query.sitting || ''}`
  if (/^[0-9a-f-]{36}$/i.test(id)) sittingPanel.open(id)
})

const PANEL_TABS = [
  { id: 'sitting', icon: 'bi bi-calendar2-event' },
  { id: 'section', icon: 'bi bi-collection' },
]
const tabsEl = ref(null)

/** Arrow keys move between the panel's tabs, in the reading direction. */
async function onTabKey(event) {
  const ids = PANEL_TABS.map((item) => item.id)
  const at = ids.indexOf(sittingPanel.panel.tab)
  const rtl = getComputedStyle(tabsEl.value).direction === 'rtl'
  let next = null
  if (event.key === (rtl ? 'ArrowLeft' : 'ArrowRight')) next = (at + 1) % ids.length
  else if (event.key === (rtl ? 'ArrowRight' : 'ArrowLeft'))
    next = (at - 1 + ids.length) % ids.length
  else if (event.key === 'Home') next = 0
  else if (event.key === 'End') next = ids.length - 1
  if (next === null) return
  event.preventDefault()
  sittingPanel.panel.tab = ids[next]
  await nextTick()
  tabsEl.value?.querySelectorAll('[role="tab"]')[next]?.focus()
}

const statCells = computed(() => {
  const totals = overview.value?.totals ?? {}
  const value = (n) => (overview.value?.inForce ? Number(n) || 0 : null)
  return [
    { key: 'sittings', icon: 'bi bi-calendar2-week', value: value(totals.sittings) },
    { key: 'held', icon: 'bi bi-check2-circle', value: value(totals.held) },
    { key: 'upcoming', icon: 'bi bi-hourglass-top', value: value(totals.upcoming) },
    {
      key: 'cancelled',
      icon: 'bi bi-x-octagon',
      value: value(totals.cancelled),
      tone: totals.cancelled ? 'warn' : '',
    },
    { key: 'makeups', icon: 'bi bi-arrow-repeat', value: value(totals.makeups) },
    { key: 'weeks', icon: 'bi bi-calendar-range', value: value(totals.weeks) },
  ].map((item) => ({ ...item, label: t(`${KEY}.stats.${item.key}`) }))
})

/** Where the term's sittings stand: laid, being laid, marked since, a failure, or nothing published. */
const buildState = computed(() => {
  const data = overview.value
  if (!data?.inForce) return 'unpublished'
  const build = data.build
  if (build?.failed_at && !build?.built_at) return 'failed'
  if (!build?.built_at) return 'pending'
  if (build.stale_from) return 'stale'
  if (build.failed_at) return 'failed'
  return 'ready'
})

const buildDetail = computed(() => {
  const build = overview.value?.build
  const state = buildState.value
  const base = `${KEY}.build.states.${state}.text`
  return t(base, {
    when: build?.built_at ? shortDateTime(build.built_at) : '',
    from: build?.stale_from ? sayDate(build.stale_from, locale.value, { weekday: false }) : '',
    count: numberFormat(locale.value).format(Number(build?.counts?.total) || 0),
  })
})

const todayInTerm = computed(() => dayByDate.value.has(overview.value?.today))

/** How many of the faculty, room and teacher filters are set. */
const filtersActive = computed(
  () => [filters.unit, filters.room, filters.teacher].filter(Boolean).length,
)

function clearFilters() {
  Object.assign(filters, { unit: '', room: '', teacher: '' })
}

/** The Saturday a teaching week starts on, for a date of it. */
function weekStartOf(value) {
  const chosen = dayByDate.value.get(value)
  return days.value.find((item) => item.week_no === chosen?.week_no)?.date ?? value
}

const lastWeekStart = computed(() => (lastDay.value ? weekStartOf(lastDay.value) : ''))

/* ---- The filters' choices ---- */

const unitGroups = computed(() =>
  (overview.value?.units ?? []).map((faculty) => ({
    label: localName(faculty),
    options: [
      {
        value: `f:${faculty.id}`,
        label: t(`${KEY}.filters.wholeFaculty`, { name: localName(faculty) }),
      },
      ...faculty.departments.map((department) => ({
        value: `d:${department.id}`,
        label: localName(department),
      })),
    ],
  })),
)

const roomGroups = computed(() =>
  byBuilding(
    overview.value?.rooms ?? [],
    (overview.value?.rooms ?? []).map((room) => room.building).filter(Boolean),
  ),
)

const teacherGroups = computed(() =>
  groupChoices(overview.value?.teachers ?? [], {
    value: (teacher) => teacher.id,
    label: (teacher) =>
      (locale.value === 'en' ? teacher.name_en || teacher.name : teacher.name || teacher.name_en) ||
      '—',
    heading: (teacher) => departmentName(teacher.department_id),
  }),
)

/* ---- The sitting's panel ---- */

const panelTitle = computed(() => {
  const data = sittingPanel.panel.data?.sitting
  return data ? sittingLabel(data) || t(`${KEY}.sitting.title`) : t(`${KEY}.sitting.title`)
})

const panelEyebrow = computed(() => {
  const course = sittingPanel.panel.data?.sitting?.course
  return course ? localName(course) : t(`${KEY}.section.eyebrow`)
})
</script>

<style scoped src="@/features/room-bookings/ui/styles/bookings-page.css"></style>
<style scoped src="@/features/room-bookings/ui/styles/room-finder.css"></style>
<style scoped>
.ts {
  gap: 16px;
}

.ts__stats {
  grid-template-columns: repeat(6, minmax(0, 1fr));
}

@media (max-width: 1100px) {
  .ts__stats {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }
}

@media (max-width: 900px) {
  .ts__stats {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

.ts__wait {
  display: grid;
  gap: 12px;
}

.ts__block {
  height: 96px;
  border-radius: var(--ot-r-xl);
  background: linear-gradient(
    90deg,
    var(--ot-surface-3) 0%,
    var(--ot-surface-2) 50%,
    var(--ot-surface-3) 100%
  );
  background-size: 200% 100%;
  animation: ot-shimmer 1.2s var(--ot-ease) infinite;
  animation-delay: calc(var(--i) * 90ms);
}

/* ---- Where the term's lectures stand, in the hero ---- */

.tsb {
  align-self: center;
  display: flex;
  align-items: center;
  gap: 12px;
  max-width: 440px;
  padding: 10px 12px;
  border: 1px solid color-mix(in srgb, #059669 24%, transparent);
  border-radius: var(--ot-r-lg);
  background: color-mix(in srgb, var(--ot-surface) 82%, transparent);
  backdrop-filter: blur(8px);
}

.tsb.is-pending,
.tsb.is-stale {
  border-color: color-mix(in srgb, #4f46e5 26%, transparent);
}

.tsb.is-failed {
  border-color: color-mix(in srgb, #e11d48 30%, transparent);
  background: color-mix(in srgb, #fff1f2 88%, transparent);
}

.tsb.is-unpublished {
  border-color: var(--ot-border);
}

.tsb__icon {
  display: grid;
  flex: none;
  place-items: center;
  width: 38px;
  height: 38px;
  border-radius: 12px;
  background: color-mix(in srgb, #059669 12%, var(--ot-surface));
  color: #067647;
  font-size: var(--ot-t-md);
}

.tsb.is-pending .tsb__icon,
.tsb.is-stale .tsb__icon {
  background: color-mix(in srgb, #4f46e5 12%, var(--ot-surface));
  color: var(--ot-brand-600);
}

.tsb.is-pending .tsb__icon i,
.tsb.is-stale .tsb__icon i {
  animation: ot-spin 2.4s linear infinite;
}

.tsb.is-failed .tsb__icon {
  background: color-mix(in srgb, #e11d48 12%, var(--ot-surface));
  color: #be123c;
}

.tsb.is-unpublished .tsb__icon {
  background: var(--ot-surface-2);
  color: var(--ot-text-muted);
}

.tsb__text {
  display: grid;
  flex: 1;
  gap: 1px;
  min-width: 0;
}

.tsb__text strong {
  font-size: var(--ot-t-sm);
  font-weight: 700;
  color: var(--ot-text);
}

.tsb__text span {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  line-height: var(--ot-lh-snug);
  color: var(--ot-text-muted);
}

.tsb__action {
  flex: none;
}

/* ---- The sitting panel's tabs ---- */

.tabs {
  display: flex;
  gap: 4px;
  padding: 4px;
  border-radius: 12px;
  background: color-mix(in srgb, #fff 55%, transparent);
  overflow-x: auto;
  scrollbar-width: none;
}

.tabs__btn {
  flex: 1 0 auto;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  height: 34px;
  padding: 0 12px;
  border: none;
  border-radius: 9px;
  background: transparent;
  color: #5b21b6;
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease);
}

.tabs__btn:hover:not(.is-on) {
  background: color-mix(in srgb, #fff 50%, transparent);
}

.tabs__btn.is-on {
  background: #fff;
  color: #2e1065;
  box-shadow:
    0 1px 2px rgba(46, 16, 101, 0.12),
    0 6px 14px -8px rgba(46, 16, 101, 0.45);
}

.tabs__btn:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

/* ---- The term beside the week, the filters in the day ---- */

.ts__term {
  flex: 1;
  min-width: 0;
}

.ts__term-only {
  padding: 14px 16px;
}

.ts__filter-row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
}

.ts__filter-row > .fld {
  flex: 1 1 200px;
  min-width: 0;
}

.ts__clear {
  display: inline-flex;
  flex: none;
  align-items: center;
  gap: 6px;
  height: 42px;
  padding: 0 14px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
  cursor: pointer;
}

.ts__clear:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

@media (max-width: 900px) {
  .tsb {
    max-width: none;
    width: 100%;
  }
}

@media (max-width: 560px) {
  .tsb {
    flex-wrap: wrap;
  }

  .tsb__action {
    width: 100%;
  }

  .ts__filter-row > .fld,
  .ts__clear {
    flex-basis: 100%;
  }
}

@media (prefers-reduced-motion: reduce) {
  .ts__block,
  .tsb.is-pending .tsb__icon i,
  .tsb.is-stale .tsb__icon i {
    animation: none;
  }
}
</style>
