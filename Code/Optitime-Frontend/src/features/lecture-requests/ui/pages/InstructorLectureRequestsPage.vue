<template>
  <AppShell :page-title="t('routes.instructorLectureRequests')">
    <div class="mr-page">
      <!-- Hero -->
      <header class="mh">
        <div class="mh__cover" aria-hidden="true">
          <span class="mh__orb mh__orb--a"></span>
          <span class="mh__orb mh__orb--b"></span>
          <span class="mh__grid"></span>
        </div>

        <div class="mh__body">
          <!-- A small stack of notes, standing on a tilted plane -->
          <div class="mh__rig" aria-hidden="true">
            <div class="mh__rig-inner">
              <span class="mh__card mh__card--back"></span>
              <span class="mh__card mh__card--mid"></span>
              <span class="mh__card mh__card--front"></span>
            </div>
          </div>

          <div class="mh__text">
            <span class="mh__eyebrow">
              <i class="bi bi-send" aria-hidden="true"></i>
              {{ t(`${KEY}.hero.eyebrow`) }}
            </span>
            <h1 class="mh__title">{{ t(`${KEY}.title`) }}</h1>
            <p class="mh__subtitle">{{ t(`${KEY}.subtitle`) }}</p>
          </div>

          <div class="mh__actions">
            <!-- A button, not a link: it moves the router rather than carrying an
                 href, and as an anchor it picked up link styling it should not have. -->
            <AppActionButton icon="bi bi-calendar3-week" variant="ghost" @click="goToSchedule">
              {{ t(`${KEY}.actions.fromSchedule`) }}
            </AppActionButton>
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

        <dl class="mh__stats">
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
            </dd>
          </button>
        </dl>
      </header>

      <transition name="swap" mode="out-in">
        <section v-if="view === 'forbidden'" key="forbidden" class="mempty mempty--card">
          <span class="mempty__icon"><i class="bi bi-lock" aria-hidden="true"></i></span>
          <h2 class="mempty__title">{{ t(`${KEY}.empty.forbiddenTitle`) }}</h2>
          <p class="mempty__text">{{ t(`${KEY}.empty.forbiddenText`) }}</p>
        </section>

        <div v-else key="list" class="panel">
          <div class="filters">
            <div class="filters__search">
              <i class="bi bi-search" aria-hidden="true"></i>
              <input
                :id="`${uid}-search`"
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
                  <option value="all">{{ t(`${KEY}.filters.allStatuses`) }}</option>
                  <option v-for="value in STATUSES" :key="value" :value="value">
                    {{ t(`${KEY}.statuses.${value}`) }}
                  </option>
                </select>
                <i class="bi bi-chevron-down" aria-hidden="true"></i>
              </span>
            </label>

            <label class="pick">
              <span class="pick__label">{{ t(`${KEY}.filters.type`) }}</span>
              <span class="pick__control">
                <select :value="filters.type" @change="setFilter('type', $event.target.value)">
                  <option value="all">{{ t(`${KEY}.filters.allTypes`) }}</option>
                  <option v-for="value in TYPES" :key="value" :value="value">
                    {{ t(`${KEY}.types.${value}`) }}
                  </option>
                </select>
                <i class="bi bi-chevron-down" aria-hidden="true"></i>
              </span>
            </label>

            <button v-if="isFiltered" type="button" class="clear" @click="clearFilters">
              <i class="bi bi-x-lg" aria-hidden="true"></i>
              {{ t(`${KEY}.actions.clearFilters`) }}
            </button>
          </div>

          <div v-if="view === 'loading'" class="skel-stack" aria-busy="true">
            <div v-for="n in 4" :key="n" class="skel" :style="{ '--i': n }"></div>
          </div>

          <div v-else-if="view === 'error'" class="mempty">
            <span class="mempty__icon"><i class="bi bi-wifi-off" aria-hidden="true"></i></span>
            <h2 class="mempty__title">{{ t(`${KEY}.empty.errorTitle`) }}</h2>
            <p class="mempty__text">{{ t(`${KEY}.empty.errorText`) }}</p>
            <AppActionButton icon="bi bi-arrow-clockwise" :loading="loading" @click="retry">
              {{ t(`${KEY}.actions.retry`) }}
            </AppActionButton>
          </div>

          <div v-else-if="view === 'empty'" class="mempty">
            <span class="mempty__icon"><i class="bi bi-inbox" aria-hidden="true"></i></span>
            <h2 class="mempty__title">
              {{ isFiltered ? t(`${KEY}.empty.filteredTitle`) : t(`${KEY}.empty.title`) }}
            </h2>
            <p class="mempty__text">
              {{ isFiltered ? t(`${KEY}.empty.filteredText`) : t(`${KEY}.empty.text`) }}
            </p>
            <AppActionButton v-if="isFiltered" icon="bi bi-x-lg" @click="clearFilters">
              {{ t(`${KEY}.actions.clearFilters`) }}
            </AppActionButton>
            <AppActionButton v-else icon="bi bi-calendar3-week" @click="goToSchedule">
              {{ t(`${KEY}.actions.fromSchedule`) }}
            </AppActionButton>
          </div>

          <ul v-else class="rows">
            <MyRequestRow
              v-for="row in rows"
              :key="row.id"
              :can-delete="can.remove.value"
              :can-edit="can.edit.value"
              :course="courseLabel(row)"
              :date="dateLabel(row.requested_date)"
              :lecture="lectureParts(row)"
              :reviewed="reviewedLabel(row)"
              :row="row"
              @delete="openDelete"
              @edit="openEdit"
            />
          </ul>
        </div>
      </transition>
    </div>

    <EditRequestDialog
      :course="active ? courseLabel(active) : ''"
      :draft="draft"
      :lecture="active ? lectureParts(active) : {}"
      :lecture-day-label="active ? dayLabel(active.lecture_day) : ''"
      :row="active"
      :saving="saving"
      :server-error="serverError"
      @close="closeEdit"
      @submit="submitEdit"
      @update:date="setDraft('requested_date', $event)"
      @update:note="setDraft('note', $event)"
    />

    <AppConfirmDialog
      :cancel-text="t('common.actions.cancel')"
      :confirm-text="t(`${KEY}.confirm.withdraw`)"
      :message="t(`${KEY}.confirm.message`)"
      :open="Boolean(doomed)"
      :title="t(`${KEY}.confirm.title`)"
      @cancel="closeDelete"
      @confirm="confirmDelete"
    />
  </AppShell>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import AppActionButton from '@/components/common/AppActionButton.vue'
import AppConfirmDialog from '@/components/common/AppConfirmDialog.vue'
import AppCountUp from '@/components/common/AppCountUp.vue'
import AppShell from '@/components/layout/AppShell.vue'
import { STATUSES, TYPES } from '@/features/lecture-requests/lib/lectureRequests'
import { useInstructorLectureRequestsPage } from '@/features/lecture-requests/model/composables/useInstructorLectureRequestsPage'
import EditRequestDialog from '@/features/lecture-requests/ui/components/EditRequestDialog.vue'
import MyRequestRow from '@/features/lecture-requests/ui/components/MyRequestRow.vue'

const KEY = 'pages.instructorLectureRequests'
const uid = `mr-${Math.random().toString(36).slice(2, 8)}`

const { t } = useI18n()
const router = useRouter()

const {
  rows,
  counts,
  loading,
  isFiltered,
  view,
  filters,
  can,
  active,
  draft,
  saving,
  serverError,
  doomed,
  setFilter,
  clearFilters,
  courseLabel,
  dateLabel,
  reviewedLabel,
  lectureParts,
  dayLabel,
  openEdit,
  closeEdit,
  setDraft,
  submitEdit,
  openDelete,
  closeDelete,
  confirmDelete,
  retry,
} = useInstructorLectureRequestsPage()

/** Requests are made from the timetable, which is where "ask for one" leads. */
function goToSchedule() {
  router.push({ name: 'instructor-weekly-schedule' })
}

/** The counts double as filters: the number and the way to see it are one. */
const statCells = computed(() => [
  {
    key: 'pending',
    status: 'pending',
    icon: 'bi bi-hourglass-split',
    label: t(`${KEY}.stats.waiting`),
    value: counts.value.pending,
    tone: counts.value.pending > 0 ? 'warn' : '',
  },
  {
    key: 'approved',
    status: 'approved',
    icon: 'bi bi-check2-circle',
    label: t(`${KEY}.stats.approved`),
    value: counts.value.approved,
  },
  {
    key: 'rejected',
    status: 'rejected',
    icon: 'bi bi-x-octagon',
    label: t(`${KEY}.stats.rejected`),
    value: counts.value.rejected,
  },
  {
    key: 'total',
    status: 'all',
    icon: 'bi bi-envelope-paper',
    label: t(`${KEY}.stats.total`),
    value: counts.value.total,
  },
])
</script>

<style scoped>
.mr-page {
  display: grid;
  /* An implicit auto column would size to the widest child and never shrink. */
  grid-template-columns: minmax(0, 1fr);
  gap: 16px;
}

/* ---- Hero ---------------------------------------------------------------- */

.mh {
  position: relative;
  overflow: hidden;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: linear-gradient(135deg, #faf5ff, #f3e8ff 55%, #e9d5ff);
  box-shadow: var(--ot-shadow-sm);
}

.mh__cover {
  position: absolute;
  inset: 0;
  pointer-events: none;
}

.mh__orb {
  position: absolute;
  border-radius: 50%;
  filter: blur(9px);
}

.mh__orb--a {
  inset-block-start: -120px;
  inset-inline-end: -50px;
  width: 300px;
  height: 300px;
  background: radial-gradient(circle at 35% 35%, rgba(168, 85, 247, 0.2), transparent 70%);
  animation: drift 15s var(--ot-ease) infinite;
}

.mh__orb--b {
  inset-block-end: -150px;
  inset-inline-start: 16%;
  width: 250px;
  height: 250px;
  background: radial-gradient(circle at 60% 40%, rgba(244, 114, 182, 0.14), transparent 70%);
  animation: drift 19s var(--ot-ease) infinite reverse;
}

@keyframes drift {
  50% {
    transform: translate3d(-20px, 14px, 0) scale(1.07);
  }
}

.mh__grid {
  position: absolute;
  inset: 0;
  background-image:
    linear-gradient(color-mix(in srgb, #7e22ce 8%, transparent) 1px, transparent 1px),
    linear-gradient(90deg, color-mix(in srgb, #7e22ce 8%, transparent) 1px, transparent 1px);
  background-size: 28px 28px;
  mask-image: radial-gradient(circle at 88% 4%, #000, transparent 72%);
}

.mh__body {
  position: relative;
  display: flex;
  align-items: center;
  gap: 20px;
  padding: 22px 26px;
}

/* ---- A stack of notes standing in depth ---------------------------------- */

.mh__rig {
  flex: none;
  width: 92px;
  height: 78px;
  perspective: 620px;
}

.mh__rig-inner {
  position: relative;
  width: 100%;
  height: 100%;
  transform-style: preserve-3d;
  transform: rotateX(48deg) rotateZ(-28deg);
  animation: rig-in 900ms var(--ot-ease-out) backwards;
}

@keyframes rig-in {
  from {
    opacity: 0;
    transform: rotateX(48deg) rotateZ(-28deg) translateZ(-36px);
  }
}

.mh__card {
  position: absolute;
  inset: 0;
  margin: auto;
  width: 56px;
  height: 42px;
  border-radius: 8px;
  box-shadow: 0 14px 24px rgba(126, 34, 206, 0.2);
}

.mh__card--back {
  background: linear-gradient(135deg, #e9d5ff, #c084fc);
  transform: translateZ(2px) translateX(-9px) translateY(-7px);
}

.mh__card--mid {
  background: linear-gradient(135deg, #f3e8ff, #d8b4fe);
  transform: translateZ(12px);
}

.mh__card--front {
  background: linear-gradient(135deg, #fdf4ff, #f5d0fe);
  transform: translateZ(22px) translateX(9px) translateY(8px);
  animation: card-float 5s var(--ot-ease) infinite;
}

@keyframes card-float {
  50% {
    transform: translateZ(30px) translateX(9px) translateY(8px);
  }
}

.mh__text {
  flex: 1;
  min-width: 0;
}

.mh__eyebrow {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  font-size: 0.68rem;
  font-weight: 800;
  letter-spacing: 0.08em;
  text-transform: uppercase;
  color: #7e22ce;
}

.mh__title {
  margin: 4px 0 0;
  font-size: var(--ot-t-xl);
  font-weight: 900;
  color: #4a044e;
  letter-spacing: -0.01em;
}

.mh__subtitle {
  margin: 5px 0 0;
  max-width: 64ch;
  font-size: var(--ot-t-sm);
  color: #7e22ce;
  line-height: 1.6;
}

.mh__actions {
  flex: none;
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

/* ---- Stats, which are also the filters ----------------------------------- */

.mh__stats {
  position: relative;
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 1px;
  margin: 0;
  border-top: 1px solid color-mix(in srgb, #7e22ce 14%, transparent);
  background: color-mix(in srgb, #7e22ce 14%, transparent);
}

.stat {
  display: block;
  padding: 13px 20px;
  border: none;
  background: color-mix(in srgb, #faf5ff 82%, transparent);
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
  box-shadow: inset 0 -2px 0 #7e22ce;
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
  color: #7e22ce;
}

.stat__label i {
  font-size: 11px;
}

.stat__value {
  margin: 3px 0 0;
  font-size: var(--ot-t-lg);
  font-weight: 900;
  color: #4a044e;
  font-variant-numeric: tabular-nums;
}

.stat__value--warn {
  color: #b45309;
}

@media (max-width: 900px) {
  .mh__body {
    flex-wrap: wrap;
  }

  .mh__stats {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

@media (max-width: 560px) {
  .mh__body {
    padding: 18px;
  }

  .mh__rig {
    display: none;
  }

  .mh__actions {
    width: 100%;
  }

  .stat {
    padding: 11px 14px;
  }
}

/* ---- The list ------------------------------------------------------------ */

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

.filters__input::placeholder {
  color: var(--ot-text-faint);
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
  flex: 0 1 170px;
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

.clear:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.rows {
  margin: 0;
  padding: 0;
  list-style: none;
}

/* ---- Loading, empty, error ----------------------------------------------- */

.skel-stack {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 1px;
  background: var(--ot-border-soft);
}

.skel {
  height: 84px;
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

.mempty {
  display: grid;
  justify-items: center;
  gap: 9px;
  padding: 54px 24px;
  text-align: center;
}

.mempty--card {
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: var(--ot-surface);
}

.mempty__icon {
  display: grid;
  place-items: center;
  width: 54px;
  height: 54px;
  border-radius: 50%;
  background: var(--ot-surface-3);
  color: var(--ot-text-faint);
  font-size: 21px;
}

.mempty__title {
  margin: 4px 0 0;
  font-size: var(--ot-t-md);
  font-weight: 800;
  color: var(--ot-text);
}

.mempty__text {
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

@media (prefers-reduced-motion: reduce) {
  .mh__orb,
  .mh__rig-inner,
  .mh__card,
  .skel {
    animation: none;
  }
}
</style>
