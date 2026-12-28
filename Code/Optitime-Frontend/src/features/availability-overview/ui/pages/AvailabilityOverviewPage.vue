<template>
  <div class="ao">
    <!-- Hero -->
    <header class="oh">
      <div class="oh__cover" aria-hidden="true">
        <span class="oh__orb oh__orb--a"></span>
        <span class="oh__orb oh__orb--b"></span>
        <span class="oh__mesh"></span>
      </div>

      <div class="oh__body">
        <!-- How much of the staff has handed in, as a ring -->
        <div class="oh__ring" role="img" :aria-label="ringLabel">
          <svg viewBox="0 0 64 64" aria-hidden="true">
            <circle class="oh__ring-track" cx="32" cy="32" r="27" />
            <circle
              class="oh__ring-fill"
              cx="32"
              cy="32"
              r="27"
              :stroke-dasharray="`${share * 169.65} 169.65`"
            />
          </svg>
          <span class="oh__ring-value">{{ Math.round(share * 100) }}%</span>
        </div>

        <div class="oh__text">
          <h1 class="oh__title">{{ t(`${KEY}.title`) }}</h1>
          <p class="oh__subtitle">{{ t(`${KEY}.subtitle`) }}</p>
        </div>

        <div class="oh__actions">
          <label v-if="terms.length > 1" class="oh__term">
            <span class="ot-visually-hidden">{{ t(`${KEY}.term`) }}</span>
            <i class="bi bi-calendar-range" aria-hidden="true"></i>
            <select
              :value="term?.id ?? ''"
              :aria-label="t(`${KEY}.term`)"
              @change="switchTerm($event.target.value)"
            >
              <option v-for="item in terms" :key="item.id" :value="item.id">
                {{ localName(item) }}
              </option>
            </select>
            <i class="bi bi-chevron-down oh__chev" aria-hidden="true"></i>
          </label>
          <AppButton
            v-if="can.remind && outstanding.length"
            icon="bi bi-bell"
            :loading="reminding === 'all'"
            variant="primary"
            @click="remind(null)"
          >
            {{ t(`${KEY}.actions.remindAll`, { count: outstanding.length }) }}
          </AppButton>
        </div>
      </div>

      <dl v-if="counts" class="oh__stats">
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
            <AppCountUp :delay="index * 80" :value="stat.value" />
            <small v-if="stat.note">{{ stat.note }}</small>
          </dd>
        </div>
      </dl>
    </header>

    <transition name="swap" mode="out-in">
      <div v-if="loading" key="loading" class="skel-stack" aria-busy="true">
        <div v-for="n in 3" :key="n" class="skel" :style="{ '--i': n }"></div>
      </div>

      <section v-else-if="loadError" key="error" class="oempty">
        <span class="oempty__icon"><i class="bi bi-wifi-off" aria-hidden="true"></i></span>
        <h2 class="oempty__title">{{ t(`${KEY}.empty.errorTitle`) }}</h2>
        <p class="oempty__text">{{ t(loadError) }}</p>
        <AppButton icon="bi bi-arrow-clockwise" @click="reload">
          {{ t(`${KEY}.actions.retry`) }}
        </AppButton>
      </section>

      <section v-else-if="!term" key="noterm" class="oempty">
        <span class="oempty__icon"><i class="bi bi-calendar-x" aria-hidden="true"></i></span>
        <h2 class="oempty__title">{{ t(`${KEY}.empty.noTermTitle`) }}</h2>
        <p class="oempty__text">{{ t(`${KEY}.empty.noTermText`) }}</p>
      </section>

      <div v-else :key="`body-${term.id}`" class="ao__body" :class="{ 'is-busy': turning }">
        <EntryNotice :mine="false" :term="term" @go="switchTerm" />

        <section class="card">
          <AvailabilityHeatMap :day-labels="dayLabels" :heat="heat" />
        </section>

        <section class="card card--list">
          <div class="obar">
            <div class="obar__chips" role="group" :aria-label="t(`${KEY}.filters.label`)">
              <button
                v-for="option in STATUS_FILTERS"
                :key="option"
                type="button"
                class="chip"
                :class="{ 'is-on': status === option }"
                :aria-pressed="status === option ? 'true' : 'false'"
                @click="status = option"
              >
                {{ t(`${KEY}.filters.${option}`) }}
                <span class="chip__count">{{ countOf(option) }}</span>
              </button>
            </div>

            <label v-if="departments.length > 1" class="obar__select">
              <i class="bi bi-diagram-3" aria-hidden="true"></i>
              <select v-model="department" :aria-label="t(`${KEY}.filters.department`)">
                <option value="">{{ t(`${KEY}.filters.allDepartments`) }}</option>
                <GroupedOptions :groups="departmentGroups" />
              </select>
              <i class="bi bi-chevron-down obar__chev" aria-hidden="true"></i>
            </label>

            <label class="obar__select">
              <i class="bi bi-sort-down" aria-hidden="true"></i>
              <select v-model="sort" :aria-label="t(`${KEY}.sort.label`)">
                <option v-for="option in SORTS" :key="option" :value="option">
                  {{ t(`${KEY}.sort.${option}`) }}
                </option>
              </select>
              <i class="bi bi-chevron-down obar__chev" aria-hidden="true"></i>
            </label>

            <label class="obar__search">
              <i class="bi bi-search" aria-hidden="true"></i>
              <input
                v-model="query"
                type="search"
                spellcheck="false"
                :aria-label="t(`${KEY}.search`)"
                :placeholder="t(`${KEY}.search`)"
              />
            </label>
          </div>

          <ul v-if="pageItems.length" class="olist">
            <AvailabilityRow
              v-for="(row, index) in pageItems"
              :key="row.id"
              :busy="reminding === row.id"
              :can-remind="can.remind"
              :index="index"
              :row="row"
              @open="openWeek(row)"
              @remind="remind([row.id])"
            />
          </ul>
          <div v-else class="onone">
            <i class="bi bi-search" aria-hidden="true"></i>
            <p>{{ rows.length ? t(`${KEY}.empty.filtered`) : t(`${KEY}.empty.noTeachers`) }}</p>
            <AppButton v-if="rows.length" icon="bi bi-x-lg" @click="clearFilters">
              {{ t(`${KEY}.actions.clearFilters`) }}
            </AppButton>
          </div>

          <AppPagination
            v-if="visible.length > pageSize"
            :from="from"
            :page="page"
            :page-size="pageSize"
            :to="to"
            :total="total"
            @update:page="setPage"
            @update:page-size="setPageSize"
          />
        </section>
      </div>
    </transition>
  </div>

  <TeacherWeekPanel
    :busy="Boolean(panel.row) && reminding === panel.row.id"
    :error="panel.error"
    :loading="panel.loading"
    :open="panel.open"
    :row="panel.row"
    :term="term"
    :week="panel.week"
    @close="closeWeek"
    @remind="remind([panel.row.id])"
  />
</template>

<script setup>
/**
 * The teachers' availability for a term (Phase 6, step 2), for whoever builds
 * the timetable or oversees the teachers: how many have handed in their
 * week, when the teachers are free between them, each teacher's line with
 * what is worth a word, their week in a side panel, and reminders.
 */
import { computed, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppCountUp from '@/components/common/AppCountUp.vue'
import AppPagination from '@/components/common/AppPagination.vue'
import GroupedOptions from '@/components/common/GroupedOptions.vue'
import { usePagination } from '@/lib/usePagination'
import { useOptionGroups } from '@/lib/useOptionGroups'
import { DAYS } from '@/features/instructor-preferences/lib/availability'
import EntryNotice from '@/features/instructor-preferences/ui/components/EntryNotice.vue'
import { KEY, SORTS, STATUS_FILTERS } from '@/features/availability-overview/lib/overview'
import { useAvailabilityOverview } from '@/features/availability-overview/model/composables/useAvailabilityOverview'
import AvailabilityHeatMap from '@/features/availability-overview/ui/components/AvailabilityHeatMap.vue'
import AvailabilityRow from '@/features/availability-overview/ui/components/AvailabilityRow.vue'
import TeacherWeekPanel from '@/features/availability-overview/ui/components/TeacherWeekPanel.vue'
import { localName } from '@/lib/names'

const { t } = useI18n()

const {
  loading,
  turning,
  loadError,
  term,
  terms,
  counts,
  rows,
  visible,
  departments,
  heat,
  outstanding,
  can,
  reminding,
  status,
  department,
  query,
  sort,
  panel,
  reload,
  switchTerm,
  openWeek,
  closeWeek,
  remind,
  clearFilters,
} = useAvailabilityOverview()

/** The departments under their college, as every department list shows them. */
const { byCollege } = useOptionGroups()
const departmentGroups = computed(() => byCollege(departments.value))

const dayLabels = computed(() =>
  Object.fromEntries(DAYS.map((day) => [day, t(`common.days.${day}`)])),
)

const share = computed(() => {
  const c = counts.value
  return c && c.teachers ? c.submitted / c.teachers : 0
})

const ringLabel = computed(() =>
  t(`${KEY}.ring`, { submitted: counts.value?.submitted ?? 0, count: counts.value?.teachers ?? 0 }),
)

function countOf(option) {
  const c = counts.value ?? {}
  if (option === 'all') return c.teachers ?? 0
  return c[option] ?? 0
}

const statCells = computed(() => {
  const c = counts.value ?? {}
  return [
    {
      key: 'submitted',
      icon: 'bi bi-check2-circle',
      label: t(`${KEY}.stats.submitted`),
      value: c.submitted ?? 0,
      note: t(`${KEY}.stats.ofTeachers`, { count: c.teachers ?? 0 }),
    },
    {
      key: 'draft',
      icon: 'bi bi-pencil-square',
      label: t(`${KEY}.stats.draft`),
      value: c.draft ?? 0,
    },
    {
      key: 'none',
      icon: 'bi bi-hourglass',
      label: t(`${KEY}.stats.none`),
      value: c.none ?? 0,
      tone: c.none ? 'warn' : '',
    },
    {
      key: 'short',
      icon: 'bi bi-exclamation-octagon',
      label: t(`${KEY}.stats.short`),
      value: c.short ?? 0,
      note: c.tight ? t(`${KEY}.stats.tight`, { count: c.tight }) : '',
      tone: c.short ? 'danger' : '',
    },
  ]
})

/* ---- One page of teachers at a time ------------------------------------------------ */

const { page, pageSize, total, from, to, pageItems, setPage, setPageSize, reset } = usePagination(
  () => visible.value,
  { pageSize: 25, storageKey: 'availability-overview' },
)

watch([status, department, query, sort, term], reset)
</script>

<style scoped>
.ao {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 16px;
}

.ao__body {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 16px;
  transition: opacity var(--ot-d-fast) var(--ot-ease);
}

.ao__body.is-busy {
  opacity: 0.6;
  pointer-events: none;
}

/* ---- Hero ----------------------------------------------------------------------- */

.oh {
  position: relative;
  overflow: hidden;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: linear-gradient(135deg, #f5f3ff, #ede9fe 55%, #ddd6fe);
  box-shadow: var(--ot-shadow-sm);
}

.oh__cover {
  position: absolute;
  inset: 0;
  pointer-events: none;
}

.oh__orb {
  position: absolute;
  border-radius: 50%;
  filter: blur(8px);
}

.oh__orb--a {
  inset-block-start: -120px;
  inset-inline-end: -40px;
  width: 300px;
  height: 300px;
  background: radial-gradient(circle at 35% 35%, rgba(124, 58, 237, 0.22), transparent 70%);
  animation: ot-drift 15s var(--ot-ease-in-out) infinite;
}

.oh__orb--b {
  inset-block-end: -150px;
  inset-inline-start: 18%;
  width: 250px;
  height: 250px;
  background: radial-gradient(circle at 60% 40%, rgba(16, 185, 129, 0.14), transparent 70%);
  animation: ot-drift 19s var(--ot-ease-in-out) infinite reverse;
}

.oh__mesh {
  position: absolute;
  inset: 0;
  background-image:
    linear-gradient(color-mix(in srgb, #6d28d9 8%, transparent) 1px, transparent 1px),
    linear-gradient(90deg, color-mix(in srgb, #6d28d9 8%, transparent) 1px, transparent 1px);
  background-size: 28px 28px;
  mask-image: radial-gradient(circle at 88% 4%, #000, transparent 72%);
}

.oh__body {
  position: relative;
  display: flex;
  align-items: center;
  gap: 20px;
  padding: 22px 26px;
}

.oh__ring {
  position: relative;
  flex: none;
  display: grid;
  place-items: center;
  width: 84px;
  height: 84px;
}

.oh__ring svg {
  position: absolute;
  inset: 0;
  transform: rotate(-90deg);
}

.oh__ring-track {
  fill: none;
  stroke: color-mix(in srgb, #fff 70%, transparent);
  stroke-width: 7;
}

.oh__ring-fill {
  fill: none;
  stroke: #7c3aed;
  stroke-width: 7;
  stroke-linecap: round;
  transition: stroke-dasharray var(--ot-d-slow) var(--ot-ease-out);
}

.oh__ring-value {
  position: relative;
  font-size: var(--ot-t-md);
  font-weight: 700;
  color: #2e1065;
  font-variant-numeric: tabular-nums;
}

.oh__text {
  flex: 1;
  min-width: 0;
}

.oh__title {
  margin: 0;
  font-size: var(--ot-t-xl);
  font-weight: 700;
  color: #2e1065;
  letter-spacing: var(--ot-track-tight);
}

.oh__subtitle {
  margin: 5px 0 0;
  max-width: 68ch;
  font-size: var(--ot-t-sm);
  color: #5b21b6;
  line-height: var(--ot-lh-base);
}

.oh__actions {
  flex: none;
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
}

.oh__term {
  position: relative;
  display: inline-flex;
  align-items: center;
  height: 40px;
  border: 1px solid color-mix(in srgb, #6d28d9 25%, transparent);
  border-radius: 12px;
  background: color-mix(in srgb, #fff 80%, transparent);
  color: #5b21b6;
}

.oh__term > i:first-of-type {
  padding-inline: 12px 6px;
}

.oh__term select {
  height: 100%;
  padding-inline-end: 30px;
  border: none;
  background: transparent;
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: #2e1065;
  appearance: none;
  cursor: pointer;
}

.oh__term select:focus-visible {
  outline: none;
}

.oh__term:focus-within {
  box-shadow: var(--ot-ring);
}

.oh__chev {
  position: absolute;
  inset-inline-end: 11px;
  font-size: 10px;
  pointer-events: none;
}

.oh__stats {
  position: relative;
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 1px;
  margin: 0;
  border-top: 1px solid color-mix(in srgb, #6d28d9 14%, transparent);
  background: color-mix(in srgb, #6d28d9 14%, transparent);
}

.stat {
  padding: 13px 20px;
  background: color-mix(in srgb, #f5f3ff 84%, transparent);
  animation: ot-settle 520ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--s) * 70ms + 120ms);
}

.stat__label {
  display: flex;
  align-items: center;
  gap: 6px;
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  letter-spacing: var(--ot-track-wide);
  color: #6d28d9;
}

.stat__value {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 2px 7px;
  margin: 3px 0 0;
  font-size: var(--ot-t-lg);
  font-weight: 700;
  color: #2e1065;
  font-variant-numeric: tabular-nums;
}

.stat__value--warn {
  color: #92400e;
}

.stat__value--danger {
  color: #be123c;
}

.stat__value small {
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: #6d28d9;
  opacity: 0.85;
}

@media (max-width: 900px) {
  .oh__body {
    flex-wrap: wrap;
  }

  .oh__stats {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

@media (max-width: 560px) {
  .oh__body {
    padding: 18px;
  }

  .oh__ring {
    width: 64px;
    height: 64px;
  }

  .oh__actions {
    width: 100%;
  }

  .oh__term {
    flex: 1;
  }

  .oh__term select {
    flex: 1;
    min-width: 0;
  }

  .stat {
    padding: 11px 14px;
  }
}

/* ---- Cards, filters and the list -------------------------------------------------------- */

.card {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 14px;
  padding: 18px 20px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-sm);
}

.card--list {
  padding: 0;
  gap: 0;
  overflow: hidden;
}

@media (max-width: 560px) {
  .card {
    padding: 16px 14px;
  }

  .card--list {
    padding: 0;
  }
}

.obar {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 10px;
  padding: 14px 18px;
  border-bottom: 1px solid var(--ot-border-soft);
}

.obar__chips {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  flex: 1 1 100%;
}

.chip {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  height: 32px;
  padding: 0 12px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  color: var(--ot-text-muted);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  cursor: pointer;
}

.chip.is-on {
  border-color: color-mix(in srgb, #7c3aed 45%, transparent);
  background: color-mix(in srgb, #7c3aed 9%, var(--ot-surface));
  color: #5b21b6;
}

.chip:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.chip__count {
  min-width: 20px;
  padding: 1px 6px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  font-size: var(--ot-t-2xs);
  text-align: center;
}

.obar__select,
.obar__search {
  position: relative;
  display: inline-flex;
  align-items: center;
  gap: 6px;
  height: 38px;
  padding-inline-start: 12px;
  border: 1px solid var(--ot-border-strong);
  border-radius: 11px;
  background: var(--ot-surface);
  color: var(--ot-text-faint);
}

.obar__select select {
  height: 100%;
  padding-inline-end: 30px;
  border: none;
  background: transparent;
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text);
  appearance: none;
  cursor: pointer;
  max-width: 220px;
}

.obar__chev {
  position: absolute;
  inset-inline-end: 11px;
  font-size: 10px;
  pointer-events: none;
}

.obar__search {
  flex: 1 1 200px;
  padding-inline-end: 10px;
}

.obar__search input {
  flex: 1;
  min-width: 0;
  height: 100%;
  border: none;
  background: transparent;
  font: inherit;
  font-size: var(--ot-t-sm);
  color: var(--ot-text);
  outline: none;
}

.obar__select:focus-within,
.obar__search:focus-within {
  border-color: #7c3aed;
}

@media (max-width: 560px) {
  .obar {
    padding: 12px 14px;
  }

  .obar__select,
  .obar__search {
    flex: 1 1 100%;
  }

  .obar__select select {
    flex: 1;
    max-width: none;
  }
}

.olist {
  margin: 0;
  padding: 0;
  list-style: none;
}

.onone {
  display: grid;
  justify-items: center;
  gap: 8px;
  padding: 36px 18px;
  text-align: center;
  color: var(--ot-text-muted);
}

.onone p {
  margin: 0;
  font-size: var(--ot-t-sm);
}

/* ---- Loading and empty -------------------------------------------------------------------- */

.skel-stack {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 16px;
}

.skel {
  height: 140px;
  border-radius: var(--ot-r-xl);
  background: linear-gradient(
    90deg,
    var(--ot-surface-3) 25%,
    color-mix(in srgb, var(--ot-surface-3) 55%, #fff) 37%,
    var(--ot-surface-3) 63%
  );
  background-size: 400% 100%;
  animation: ot-sweep 1.5s var(--ot-ease-in-out) infinite;
  animation-delay: calc(var(--i) * 90ms);
}

.oempty {
  display: grid;
  justify-items: center;
  gap: 9px;
  padding: 54px 24px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: var(--ot-surface);
  text-align: center;
}

.oempty__icon {
  display: grid;
  place-items: center;
  width: 54px;
  height: 54px;
  border-radius: 50%;
  background: var(--ot-surface-3);
  color: var(--ot-text-faint);
  font-size: 21px;
}

.oempty__title {
  margin: 4px 0 0;
  font-size: var(--ot-t-md);
  font-weight: 600;
  color: var(--ot-text);
}

.oempty__text {
  margin: 0 0 6px;
  max-width: 46ch;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
  line-height: var(--ot-lh-base);
}

.swap-enter-active,
.swap-leave-active {
  transition:
    opacity var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease);
}

.swap-enter-from,
.swap-leave-to {
  opacity: 0;
  transform: translateY(6px);
}

@media (prefers-reduced-motion: reduce) {
  .oh__orb,
  .stat,
  .skel {
    animation: none;
  }
}
</style>
