<template>
  <AppShell :page-title="t('routes.examsDashboard')">
    <div class="ex">
      <!-- Hero -->
      <header class="eh">
        <div class="eh__cover" aria-hidden="true">
          <span class="eh__orb eh__orb--a"></span>
          <span class="eh__orb eh__orb--b"></span>
          <span class="eh__grid"></span>
        </div>

        <div class="eh__body">
          <!-- How much of the term is marked, standing on a tilted plane -->
          <div class="eh__rig" aria-hidden="true">
            <div class="eh__ring" :style="{ '--p': `${summary.progress}%` }">
              <!-- Isolated: the number and its sign are one run, and RTL would
                   otherwise put the per-cent sign in front of the figure. -->
              <span class="eh__ring-face" dir="ltr">{{ summary.progress }}<small>%</small></span>
            </div>
          </div>

          <div class="eh__text">
            <span class="eh__eyebrow">
              <i class="bi bi-clipboard-check" aria-hidden="true"></i>
              {{ t(`${KEY}.hero.eyebrow`) }}
            </span>
            <h1 class="eh__title">{{ t(`${KEY}.title`) }}</h1>
            <p class="eh__subtitle">{{ t(`${KEY}.subtitle`) }}</p>
            <p v-if="summary.students" class="eh__progress">
              {{
                t(`${KEY}.hero.progress`, { graded: summary.graded, students: summary.students })
              }}
            </p>
          </div>

          <div class="eh__actions">
            <label v-if="semesters.length" class="term">
              <span class="term__label">{{ t(`${KEY}.hero.term`) }}</span>
              <span class="term__control">
                <select
                  :value="semesterId"
                  :disabled="loading"
                  @change="selectSemester($event.target.value)"
                >
                  <option v-for="row in semesters" :key="row.id" :value="row.id">
                    {{ row.name }}
                  </option>
                </select>
                <i class="bi bi-chevron-down" aria-hidden="true"></i>
              </span>
            </label>

            <AppActionButton
              icon="bi bi-arrow-clockwise"
              :loading="loading"
              variant="ghost"
              @click="retry"
            >
              {{ t(`${KEY}.actions.refresh`) }}
            </AppActionButton>
          </div>
        </div>

        <dl class="eh__stats">
          <button
            v-for="(stat, index) in statCells"
            :key="stat.key"
            type="button"
            class="stat"
            :class="{ 'is-on': filters.status === stat.status }"
            :style="{ '--s': index }"
            @click="setFilter('status', filters.status === stat.status ? 'all' : stat.status)"
          >
            <dt class="stat__label">
              <i :class="stat.icon" aria-hidden="true"></i>
              {{ stat.label }}
            </dt>
            <dd class="stat__value" :class="stat.tone ? `stat__value--${stat.tone}` : ''">
              <AppCountUp :delay="index * 80" :value="stat.value" />
              <small v-if="stat.note">{{ stat.note }}</small>
            </dd>
          </button>
        </dl>
      </header>

      <transition name="swap" mode="out-in">
        <section v-if="view === 'forbidden'" key="forbidden" class="eempty eempty--card">
          <span class="eempty__icon"><i class="bi bi-lock" aria-hidden="true"></i></span>
          <h2 class="eempty__title">{{ t(`${KEY}.empty.forbiddenTitle`) }}</h2>
          <p class="eempty__text">{{ t(`${KEY}.empty.forbiddenText`) }}</p>
        </section>

        <div v-else-if="view === 'loading'" key="loading" class="skel-stack" aria-busy="true">
          <div v-for="n in 5" :key="n" class="skel" :style="{ '--i': n }"></div>
        </div>

        <section v-else-if="view === 'error'" key="error" class="eempty eempty--card">
          <span class="eempty__icon"><i class="bi bi-wifi-off" aria-hidden="true"></i></span>
          <h2 class="eempty__title">{{ t(`${KEY}.empty.errorTitle`) }}</h2>
          <p class="eempty__text">{{ t(`${KEY}.empty.errorText`) }}</p>
          <AppActionButton icon="bi bi-arrow-clockwise" @click="retry">
            {{ t(`${KEY}.actions.retry`) }}
          </AppActionButton>
        </section>

        <section v-else-if="view === 'no-terms'" key="no-terms" class="eempty eempty--card">
          <span class="eempty__icon"><i class="bi bi-calendar-x" aria-hidden="true"></i></span>
          <h2 class="eempty__title">{{ t(`${KEY}.empty.noTermsTitle`) }}</h2>
          <p class="eempty__text">{{ t(`${KEY}.empty.noTermsText`) }}</p>
        </section>

        <section
          v-else-if="view === 'not-published'"
          key="not-published"
          class="eempty eempty--card"
        >
          <span class="eempty__icon"><i class="bi bi-hourglass-split" aria-hidden="true"></i></span>
          <h2 class="eempty__title">{{ t(`${KEY}.empty.notPublishedTitle`) }}</h2>
          <p class="eempty__text">{{ t(`${KEY}.empty.notPublishedText`) }}</p>
        </section>

        <div v-else key="queue" class="panel">
          <div class="filters">
            <div class="filters__search">
              <i class="bi bi-search" aria-hidden="true"></i>
              <input
                class="filters__input"
                type="search"
                :placeholder="t(`${KEY}.filters.searchPlaceholder`)"
                :value="filters.search"
                @input="setFilter('search', $event.target.value)"
              />
            </div>

            <label class="pick">
              <span class="pick__label">{{ t(`${KEY}.filters.status`) }}</span>
              <span class="pick__control">
                <select :value="filters.status" @change="setFilter('status', $event.target.value)">
                  <option value="all">{{ t(`${KEY}.filters.all`) }}</option>
                  <option value="open">{{ t(`${KEY}.filters.open`) }}</option>
                  <option value="remaining">{{ t(`${KEY}.filters.remaining`) }}</option>
                  <option value="closed">{{ t(`${KEY}.filters.closed`) }}</option>
                </select>
                <i class="bi bi-chevron-down" aria-hidden="true"></i>
              </span>
            </label>

            <button v-if="isFiltered" type="button" class="clear" @click="clearFilters">
              <i class="bi bi-x-lg" aria-hidden="true"></i>
              {{ t(`${KEY}.actions.clearFilters`) }}
            </button>
          </div>

          <div v-if="view === 'empty' || view === 'filtered-empty'" class="eempty">
            <span class="eempty__icon"><i class="bi bi-inbox" aria-hidden="true"></i></span>
            <h2 class="eempty__title">
              {{
                view === 'filtered-empty'
                  ? t(`${KEY}.empty.filteredTitle`)
                  : t(`${KEY}.empty.emptyTitle`)
              }}
            </h2>
            <p class="eempty__text">
              {{
                view === 'filtered-empty'
                  ? t(`${KEY}.empty.filteredText`)
                  : t(`${KEY}.empty.emptyText`)
              }}
            </p>
            <AppActionButton
              v-if="view === 'filtered-empty'"
              icon="bi bi-x-lg"
              @click="clearFilters"
            >
              {{ t(`${KEY}.actions.clearFilters`) }}
            </AppActionButton>
          </div>

          <ul v-else class="rows">
            <li
              v-for="(row, index) in sessions"
              :key="row.sessionId"
              class="sit"
              :class="{ 'is-closed': row.isDone }"
              :style="{ '--i': index }"
            >
              <span class="sit__state" :class="row.isDone ? 'is-closed' : 'is-open'">
                <i :class="row.isDone ? 'bi bi-lock-fill' : 'bi bi-pencil'" aria-hidden="true"></i>
                {{ row.isDone ? t(`${KEY}.row.closed`) : t(`${KEY}.row.open`) }}
              </span>

              <div class="sit__about">
                <p class="sit__course">
                  <span class="sit__code">{{ row.code }}</span>
                  <span class="sit__name">{{ row.course }}</span>
                  <span v-if="row.section" class="sit__section">{{ row.section }}</span>
                </p>
                <p class="sit__where">
                  <template v-if="row.day">
                    <i class="bi bi-calendar3" aria-hidden="true"></i>
                    {{ dayLabel(row.day) }}
                  </template>
                  <!-- Isolated, or the two clock runs read end-first in Arabic. -->
                  <span v-if="row.start && row.end" dir="ltr">{{ row.start }}–{{ row.end }}</span>
                  <template v-if="row.room">
                    <i class="bi bi-geo-alt" aria-hidden="true"></i>
                    {{ row.room }}
                  </template>
                  <template v-if="row.instructor">
                    <i class="bi bi-person" aria-hidden="true"></i>
                    {{ row.instructor }}
                  </template>
                </p>
              </div>

              <!-- How far along this sitting is -->
              <div class="sit__progress">
                <span class="sit__meter" aria-hidden="true">
                  <span class="sit__fill" :style="{ '--p': `${row.progress}%` }"></span>
                </span>
                <span class="sit__count">
                  {{ t(`${KEY}.row.graded`, { graded: row.graded, students: row.students }) }}
                </span>
                <span v-if="!row.isDone && row.remaining" class="sit__left">
                  {{ t(`${KEY}.row.remaining`, { count: row.remaining }) }}
                </span>
              </div>

              <AppActionButton
                :icon="row.isDone ? 'bi bi-eye' : 'bi bi-pencil-square'"
                :variant="row.isDone ? 'ghost' : 'primary'"
                @click="openSheet(row)"
              >
                {{ row.isDone ? t(`${KEY}.row.view`) : t(`${KEY}.row.enter`) }}
              </AppActionButton>
            </li>
          </ul>
        </div>
      </transition>
    </div>
  </AppShell>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppActionButton from '@/components/common/AppActionButton.vue'
import AppCountUp from '@/components/common/AppCountUp.vue'
import AppShell from '@/components/layout/AppShell.vue'
import { useExamsDashboardPage } from '@/features/exams/model/composables/useExamsDashboardPage'

const KEY = 'pages.examsDashboard'

const { t } = useI18n()

const {
  loading,
  view,
  semesters,
  semesterId,
  sessions,
  summary,
  filters,
  isFiltered,
  selectSemester,
  setFilter,
  clearFilters,
  openSheet,
  dayLabel,
  retry,
} = useExamsDashboardPage()

/** The counts double as filters: the number and the way to see it are one. */
const statCells = computed(() => [
  {
    key: 'sittings',
    status: 'all',
    icon: 'bi bi-clipboard',
    label: t(`${KEY}.stats.sittings`),
    value: summary.value.sessions,
    note: t(`${KEY}.stats.sittingsNote`, { count: summary.value.sections }),
  },
  {
    key: 'remaining',
    status: 'remaining',
    icon: 'bi bi-hourglass-split',
    label: t(`${KEY}.stats.remaining`),
    value: summary.value.remaining,
    note: t(`${KEY}.stats.remainingNote`),
    tone: summary.value.remaining > 0 ? 'warn' : '',
  },
  {
    key: 'closed',
    status: 'closed',
    icon: 'bi bi-lock',
    label: t(`${KEY}.stats.closed`),
    value: summary.value.closed,
    note: t(`${KEY}.stats.closedNote`, { count: summary.value.sessions }),
  },
  {
    key: 'students',
    status: 'all',
    icon: 'bi bi-people',
    label: t(`${KEY}.stats.students`),
    value: summary.value.students,
    note: t(`${KEY}.stats.studentsNote`),
  },
])
</script>

<style scoped>
.ex {
  display: grid;
  /* An implicit auto column would size to the widest child and never shrink. */
  grid-template-columns: minmax(0, 1fr);
  gap: 16px;
  padding-bottom: 40px;
}

/* ---- Hero ---------------------------------------------------------------- */

.eh {
  position: relative;
  overflow: hidden;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: linear-gradient(135deg, #eef2ff, #e0e7ff 55%, #c7d2fe);
  box-shadow: var(--ot-shadow-sm);
}

.eh__cover {
  position: absolute;
  inset: 0;
  pointer-events: none;
}

.eh__orb {
  position: absolute;
  border-radius: 50%;
  filter: blur(10px);
}

.eh__orb--a {
  inset-block-start: -130px;
  inset-inline-end: -40px;
  width: 300px;
  height: 300px;
  background: radial-gradient(circle at 35% 35%, rgba(74, 50, 207, 0.2), transparent 70%);
  animation: drift 16s var(--ot-ease) infinite;
}

.eh__orb--b {
  inset-block-end: -150px;
  inset-inline-start: 18%;
  width: 260px;
  height: 260px;
  background: radial-gradient(circle at 60% 40%, rgba(168, 85, 247, 0.14), transparent 70%);
  animation: drift 21s var(--ot-ease) infinite reverse;
}

@keyframes drift {
  50% {
    transform: translate3d(-22px, 16px, 0) scale(1.08);
  }
}

.eh__grid {
  position: absolute;
  inset: 0;
  background-image:
    linear-gradient(color-mix(in srgb, #3c2ba6 8%, transparent) 1px, transparent 1px),
    linear-gradient(90deg, color-mix(in srgb, #3c2ba6 8%, transparent) 1px, transparent 1px);
  background-size: 30px 30px;
  mask-image: radial-gradient(circle at 88% 6%, #000, transparent 74%);
}

.eh__body {
  position: relative;
  display: flex;
  align-items: center;
  gap: 20px;
  padding: 22px 26px;
}

/* ---- How much of the term is marked -------------------------------------- */

.eh__rig {
  flex: none;
  width: 96px;
  height: 92px;
  perspective: 600px;
}

.eh__ring {
  display: grid;
  place-items: center;
  width: 92px;
  height: 92px;
  border-radius: 50%;
  background: conic-gradient(#4a32cf calc(var(--p) * 3.6deg), rgba(60, 43, 166, 0.16) 0);
  transform: rotateX(38deg) rotateZ(-12deg);
  box-shadow: 0 16px 26px rgba(60, 43, 166, 0.26);
  animation: ring-in 900ms var(--ot-ease-out) backwards;
}

@keyframes ring-in {
  from {
    opacity: 0;
    transform: rotateX(38deg) rotateZ(-12deg) translateZ(-30px);
  }
}

.eh__ring-face {
  display: flex;
  align-items: baseline;
  justify-content: center;
  width: 66px;
  height: 66px;
  padding-top: 21px;
  border-radius: 50%;
  background: #eef2ff;
  font-size: var(--ot-t-md);
  font-weight: 900;
  color: #2b1f73;
  font-variant-numeric: tabular-nums;
}

.eh__ring-face small {
  font-size: 0.6rem;
}

.eh__text {
  flex: 1;
  min-width: 0;
}

.eh__eyebrow {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  font-size: 0.68rem;
  font-weight: 800;
  letter-spacing: 0.08em;
  text-transform: uppercase;
  color: var(--ot-brand-700);
}

.eh__title {
  margin: 4px 0 0;
  font-size: var(--ot-t-xl);
  font-weight: 900;
  letter-spacing: -0.01em;
  color: #2b1f73;
}

.eh__subtitle {
  margin: 5px 0 0;
  max-width: 64ch;
  font-size: var(--ot-t-sm);
  color: var(--ot-brand-700);
  line-height: 1.6;
}

.eh__progress {
  margin: 7px 0 0;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: #3c2ba6;
}

.eh__actions {
  flex: none;
  display: flex;
  flex-wrap: wrap;
  align-items: flex-end;
  gap: 10px;
}

.term {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 4px;
  min-width: 0;
}

.term__label {
  font-size: 0.62rem;
  font-weight: 800;
  letter-spacing: 0.03em;
  text-transform: uppercase;
  color: var(--ot-brand-700);
}

.term__control {
  position: relative;
  display: flex;
  align-items: center;
}

.term select {
  width: 100%;
  max-width: 220px;
  height: 40px;
  padding-inline: 13px 32px;
  border: 1px solid color-mix(in srgb, var(--ot-brand-700) 26%, transparent);
  border-radius: 11px;
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-sm);
  font-weight: 700;
  color: var(--ot-text);
  appearance: none;
  cursor: pointer;
}

.term select:disabled {
  opacity: 0.6;
  cursor: progress;
}

.term__control i {
  position: absolute;
  inset-inline-end: 11px;
  font-size: 10px;
  color: var(--ot-brand-700);
  pointer-events: none;
}

.term select:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

/* ---- Stats, which are also the filters ----------------------------------- */

.eh__stats {
  position: relative;
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 1px;
  margin: 0;
  border-top: 1px solid color-mix(in srgb, #3c2ba6 14%, transparent);
  background: color-mix(in srgb, #3c2ba6 14%, transparent);
}

.stat {
  display: block;
  padding: 13px 20px;
  border: none;
  background: color-mix(in srgb, #eef2ff 84%, transparent);
  font: inherit;
  text-align: start;
  cursor: pointer;
  animation: stat-in 520ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--s) * 70ms + 120ms);
  transition: background var(--ot-d-fast) var(--ot-ease);
}

.stat:hover,
.stat.is-on {
  background: #fff;
}

.stat.is-on {
  box-shadow: inset 0 -2px 0 var(--ot-brand-700);
}

.stat:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

@keyframes stat-in {
  from {
    opacity: 0;
    transform: translateY(7px);
  }
}

.stat__label {
  display: flex;
  align-items: center;
  gap: 6px;
  font-size: 0.66rem;
  font-weight: 800;
  letter-spacing: 0.04em;
  text-transform: uppercase;
  color: var(--ot-brand-700);
}

.stat__label i {
  font-size: 11px;
}

.stat__value {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 2px 7px;
  margin: 3px 0 0;
  font-size: var(--ot-t-lg);
  font-weight: 900;
  color: #2b1f73;
  font-variant-numeric: tabular-nums;
}

.stat__value--warn {
  color: #b45309;
}

.stat__value small {
  font-size: 0.64rem;
  font-weight: 700;
  color: var(--ot-brand-700);
  opacity: 0.85;
}

/* ---- The queue ----------------------------------------------------------- */

.panel {
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-sm);
  overflow: hidden;
}

.filters {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-end;
  gap: 10px 14px;
  padding: 14px 18px;
  border-bottom: 1px solid var(--ot-border-soft);
  background: var(--ot-surface-2);
}

.filters__search {
  position: relative;
  display: flex;
  align-items: center;
  flex: 1 1 220px;
}

.filters__search i {
  position: absolute;
  inset-inline-start: 14px;
  font-size: 12px;
  color: var(--ot-text-faint);
  pointer-events: none;
}

.filters__input {
  width: 100%;
  height: 38px;
  padding-inline: 38px 14px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-sm);
  color: var(--ot-text);
}

.filters__input:focus-visible {
  outline: none;
  border-color: var(--ot-border-strong);
  box-shadow: var(--ot-ring);
}

.pick {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 4px;
  flex: 0 1 190px;
  min-width: 0;
}

.pick__label {
  font-size: 0.62rem;
  font-weight: 800;
  letter-spacing: 0.03em;
  text-transform: uppercase;
  color: var(--ot-text-faint);
}

.pick__control {
  position: relative;
  display: flex;
  align-items: center;
}

.pick select {
  width: 100%;
  height: 36px;
  padding-inline: 12px 30px;
  border: 1px solid var(--ot-border);
  border-radius: 10px;
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: var(--ot-text);
  appearance: none;
  cursor: pointer;
}

.pick__control i {
  position: absolute;
  inset-inline-end: 10px;
  font-size: 10px;
  color: var(--ot-text-faint);
  pointer-events: none;
}

.pick select:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.clear {
  flex: none;
  display: inline-flex;
  align-items: center;
  gap: 6px;
  height: 36px;
  padding: 0 14px;
  border: 1px dashed color-mix(in srgb, var(--ot-danger) 40%, var(--ot-border));
  border-radius: var(--ot-r-pill);
  background: transparent;
  color: #be123c;
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 800;
  cursor: pointer;
}

.clear:hover {
  background: color-mix(in srgb, var(--ot-danger) 7%, transparent);
}

.rows {
  margin: 0;
  padding: 0;
  list-style: none;
}

/* Rows share one anatomy, separated by hairlines rather than boxed one by one. */
.sit {
  display: flex;
  align-items: center;
  gap: 16px;
  padding: 14px 18px;
  border-top: 1px solid var(--ot-border-soft);
  animation: row-in 420ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--i) * 45ms);
}

.sit:first-child {
  border-top: none;
}

@keyframes row-in {
  from {
    opacity: 0;
    transform: translateY(6px);
  }
}

/* The ones still open are the work; the rest is the record of it. */
.sit.is-closed {
  background: color-mix(in srgb, var(--ot-emerald) 4%, transparent);
}

.sit.is-closed .sit__about {
  opacity: 0.78;
}

.sit__state {
  flex: none;
  display: inline-flex;
  align-items: center;
  gap: 5px;
  padding: 3px 10px;
  border-radius: var(--ot-r-pill);
  font-size: 0.62rem;
  font-weight: 800;
  white-space: nowrap;
}

.sit__state.is-open {
  background: color-mix(in srgb, var(--ot-amber) 18%, transparent);
  color: #92400e;
}

.sit__state.is-closed {
  background: color-mix(in srgb, var(--ot-emerald) 18%, transparent);
  color: #047857;
}

.sit__state i {
  font-size: 10px;
}

.sit__about {
  flex: 1 1 34%;
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 3px;
  min-width: 0;
}

.sit__course {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 4px 8px;
  margin: 0;
  min-width: 0;
}

.sit__code {
  font-size: var(--ot-t-sm);
  font-weight: 800;
  color: var(--ot-text);
}

.sit__name {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.sit__section {
  padding: 1px 8px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
  font-size: 0.6rem;
  font-weight: 800;
}

.sit__where {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px 10px;
  margin: 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
}

.sit__where i {
  font-size: 10px;
}

.sit__progress {
  flex: 1 1 24%;
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 3px;
  min-width: 0;
}

.sit__meter {
  height: 6px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  overflow: hidden;
}

.sit__fill {
  display: block;
  width: var(--p);
  height: 100%;
  border-radius: var(--ot-r-pill);
  background: linear-gradient(90deg, var(--ot-brand-500), var(--ot-cyan));
  animation: fill-in 700ms var(--ot-ease-out) both;
}

@keyframes fill-in {
  from {
    width: 0;
  }
}

.sit__count {
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.sit__left {
  font-size: 0.62rem;
  color: #b45309;
}

/* ---- Loading, empty, error ----------------------------------------------- */

.skel-stack {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 1px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: var(--ot-border-soft);
  overflow: hidden;
}

.skel {
  height: 74px;
  background: linear-gradient(
    90deg,
    var(--ot-surface) 25%,
    color-mix(in srgb, var(--ot-surface-3) 60%, #fff) 37%,
    var(--ot-surface) 63%
  );
  background-size: 400% 100%;
  animation: shimmer 1.5s var(--ot-ease) infinite;
  animation-delay: calc(var(--i) * 90ms);
}

@keyframes shimmer {
  from {
    background-position: 100% 0;
  }
  to {
    background-position: 0 0;
  }
}

.eempty {
  display: grid;
  justify-items: center;
  gap: 9px;
  padding: 54px 24px;
  text-align: center;
}

.eempty--card {
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: var(--ot-surface);
}

.eempty__icon {
  display: grid;
  place-items: center;
  width: 54px;
  height: 54px;
  border-radius: 50%;
  background: var(--ot-surface-3);
  color: var(--ot-text-faint);
  font-size: 21px;
}

.eempty__title {
  margin: 4px 0 0;
  font-size: var(--ot-t-md);
  font-weight: 800;
  color: var(--ot-text);
}

.eempty__text {
  margin: 0 0 6px;
  max-width: 46ch;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
  line-height: 1.6;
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

@media (max-width: 1000px) {
  .sit {
    flex-wrap: wrap;
  }

  .sit__about {
    flex: 1 1 100%;
  }

  .sit__progress {
    flex: 1 1 60%;
  }
}

@media (max-width: 900px) {
  .eh__body {
    flex-wrap: wrap;
  }

  .eh__stats {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

@media (max-width: 620px) {
  .eh__body {
    padding: 18px;
  }

  .eh__rig {
    display: none;
  }

  .eh__actions {
    width: 100%;
  }

  .term select {
    max-width: none;
  }

  .stat {
    padding: 11px 14px;
  }

  .sit {
    padding: 14px;
  }

  .sit__progress {
    flex: 1 1 100%;
  }
}

@media (prefers-reduced-motion: reduce) {
  .eh__orb,
  .eh__ring,
  .sit,
  .sit__fill,
  .skel {
    animation: none;
  }
}
</style>
