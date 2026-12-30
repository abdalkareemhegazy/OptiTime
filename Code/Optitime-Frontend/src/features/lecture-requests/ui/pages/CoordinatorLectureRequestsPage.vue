<template>
  <div class="lr">
    <!-- Hero -->
    <header class="lh">
      <div class="lh__cover" aria-hidden="true">
        <span class="lh__orb lh__orb--a"></span>
        <span class="lh__orb lh__orb--b"></span>
        <span class="lh__grid"></span>
      </div>

      <div class="lh__body">
        <!-- Two envelopes on a tilted plane, in three dimensions -->
        <div class="lh__rig" aria-hidden="true">
          <div class="lh__rig-inner">
            <span class="lh__card lh__card--back"></span>
            <span class="lh__card lh__card--front"></span>
          </div>
        </div>

        <div class="lh__text">
          <h1 class="lh__title">{{ t(`${KEY}.title`) }}</h1>
          <p class="lh__subtitle">{{ t(`${KEY}.subtitle`) }}</p>
        </div>

        <div class="lh__actions">
          <AppButton icon="bi bi-arrow-clockwise" :loading="loading" variant="ghost" @click="retry">
            {{ t(`${KEY}.actions.refresh`) }}
          </AppButton>
        </div>
      </div>

      <dl class="lh__stats">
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
      <section v-if="!can.view.value" key="forbidden" class="lempty">
        <span class="lempty__icon"><i class="bi bi-lock" aria-hidden="true"></i></span>
        <h2 class="lempty__title">{{ t(`${KEY}.empty.forbiddenTitle`) }}</h2>
        <p class="lempty__text">{{ t(`${KEY}.empty.forbiddenText`) }}</p>
      </section>

      <div v-else key="list" class="panel">
        <!-- Filters -->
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

        <!-- The requests -->
        <div v-if="loading && !loaded" class="skel-stack" aria-busy="true">
          <div v-for="n in 5" :key="n" class="skel" :style="{ '--i': n }"></div>
        </div>

        <div v-else-if="loadError" class="lempty">
          <span class="lempty__icon"><i class="bi bi-wifi-off" aria-hidden="true"></i></span>
          <h2 class="lempty__title">{{ t(`${KEY}.empty.errorTitle`) }}</h2>
          <p class="lempty__text">{{ t(`${KEY}.empty.errorText`) }}</p>
          <AppButton icon="bi bi-arrow-clockwise" :loading="loading" @click="retry">
            {{ t(`${KEY}.actions.retry`) }}
          </AppButton>
        </div>

        <div v-else-if="isEmpty" class="lempty">
          <span class="lempty__icon"><i class="bi bi-inbox" aria-hidden="true"></i></span>
          <h2 class="lempty__title">
            {{ isFiltered ? t(`${KEY}.empty.filteredTitle`) : t(`${KEY}.empty.title`) }}
          </h2>
          <p class="lempty__text">
            {{ isFiltered ? t(`${KEY}.empty.filteredText`) : t(`${KEY}.empty.text`) }}
          </p>
          <AppButton v-if="isFiltered" icon="bi bi-x-lg" @click="clearFilters">
            {{ t(`${KEY}.actions.clearFilters`) }}
          </AppButton>
        </div>

        <ul v-else class="rows">
          <RequestRow
            v-for="row in rows"
            :key="row.id"
            :assigning="assigning"
            :can-review="can.review.value"
            :course="courseLabel(row)"
            :date="dateLabel(row.requested_date)"
            :reviewed="reviewedLabel(row)"
            :row="row"
            :subs="substitutes[row.id] || null"
            @assign="assign"
            @retry="(item) => loadSubstitutes(item.id, { force: true })"
            @review="openReview"
          />
        </ul>
      </div>
    </transition>
  </div>

  <ReviewRequestDialog
    :assigning="assigning"
    :course="active ? courseLabel(active) : ''"
    :date="active ? dateLabel(active.requested_date) : ''"
    :draft="draft"
    :row="active"
    :saving="saving"
    :server-error="serverError"
    :subs="active ? substitutes[active.id] || null : null"
    @assign="(id, name) => assign(active, id, name)"
    @close="closeReview"
    @retry="active && loadSubstitutes(active.id, { force: true })"
    @submit="submitReview"
    @update:note="setDraft('review_note', $event)"
    @update:status="setDraft('status', $event)"
  />
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppCountUp from '@/components/common/AppCountUp.vue'
import { STATUSES, TYPES } from '@/features/lecture-requests/lib/lectureRequests'
import { useCoordinatorLectureRequestsPage } from '@/features/lecture-requests/model/composables/useCoordinatorLectureRequestsPage'
import RequestRow from '@/features/lecture-requests/ui/components/RequestRow.vue'
import ReviewRequestDialog from '@/features/lecture-requests/ui/components/ReviewRequestDialog.vue'

const KEY = 'pages.coordinatorLectureRequests'
const uid = `lr-${Math.random().toString(36).slice(2, 8)}`

const { t } = useI18n()

const {
  rows,
  counts,
  loading,
  loadError,
  loaded,
  isEmpty,
  isFiltered,
  filters,
  can,
  active,
  draft,
  saving,
  serverError,
  setFilter,
  clearFilters,
  courseLabel,
  dateLabel,
  reviewedLabel,
  substitutes,
  assigning,
  loadSubstitutes,
  assign,
  openReview,
  closeReview,
  setDraft,
  submitReview,
  retry,
} = useCoordinatorLectureRequestsPage()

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
    // Apologies a substitute teaches instead of calling the lecture off (step 9).
    key: 'covered',
    status: 'covered',
    icon: 'bi bi-person-check',
    label: t(`${KEY}.stats.covered`),
    value: counts.value.covered,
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
.lr {
  display: grid;
  /* An implicit auto column would size to the widest child and never shrink. */
  grid-template-columns: minmax(0, 1fr);
  gap: 16px;
}

/* ---- Hero -------------------------------------------------------------------------- */

.lh {
  position: relative;
  overflow: hidden;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: linear-gradient(135deg, #fff7ed, #ffedd5 55%, #fed7aa);
  box-shadow: var(--ot-shadow-sm);
}

.lh__cover {
  position: absolute;
  inset: 0;
  pointer-events: none;
}

.lh__orb {
  position: absolute;
  border-radius: 50%;
  filter: blur(8px);
}

.lh__orb--a {
  inset-block-start: -120px;
  inset-inline-end: -50px;
  width: 300px;
  height: 300px;
  background: radial-gradient(circle at 35% 35%, rgba(217, 119, 6, 0.2), transparent 70%);
  animation: ot-drift 14s var(--ot-ease-in-out) infinite;
}

.lh__orb--b {
  inset-block-end: -150px;
  inset-inline-start: 16%;
  width: 250px;
  height: 250px;
  background: radial-gradient(circle at 60% 40%, rgba(14, 165, 233, 0.12), transparent 70%);
  animation: ot-drift 18s var(--ot-ease-in-out) infinite reverse;
}

.lh__grid {
  position: absolute;
  inset: 0;
  background-image:
    linear-gradient(color-mix(in srgb, #b45309 8%, transparent) 1px, transparent 1px),
    linear-gradient(90deg, color-mix(in srgb, #b45309 8%, transparent) 1px, transparent 1px);
  background-size: 28px 28px;
  mask-image: radial-gradient(circle at 88% 4%, #000, transparent 72%);
}

.lh__body {
  position: relative;
  display: flex;
  align-items: center;
  gap: 20px;
  padding: 22px 26px;
}

/* ---- Two requests waiting, standing in depth ---------------------------------------- */

.lh__rig {
  flex: none;
  width: 92px;
  height: 78px;
  perspective: 620px;
}

.lh__rig-inner {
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

.lh__card {
  position: absolute;
  inset: 0;
  margin: auto;
  width: 62px;
  height: 44px;
  border-radius: 8px;
  box-shadow: 0 14px 24px rgba(180, 83, 9, 0.22);
}

.lh__card--back {
  background: linear-gradient(135deg, #fde68a, #fbbf24);
  transform: translateZ(4px) translateX(-6px) translateY(-5px);
}

.lh__card--front {
  background: linear-gradient(135deg, #fff7ed, #fcd34d);
  transform: translateZ(18px) translateX(7px) translateY(6px);
  animation: card-float 5s var(--ot-ease-in-out) infinite;
}

@keyframes card-float {
  50% {
    transform: translateZ(26px) translateX(7px) translateY(6px);
  }
}

.lh__text {
  flex: 1;
  min-width: 0;
}

.lh__title {
  margin: 0;
  font-size: var(--ot-t-xl);
  font-weight: 700;
  color: #7c2d12;
  letter-spacing: var(--ot-track-tight);
}

.lh__subtitle {
  margin: 5px 0 0;
  max-width: 64ch;
  font-size: var(--ot-t-sm);
  color: #b45309;
  line-height: var(--ot-lh-base);
}

.lh__actions {
  flex: none;
}

/* ---- Stats, which are also the filters ------------------------------------------------ */

.lh__stats {
  position: relative;
  display: grid;
  grid-template-columns: repeat(5, minmax(0, 1fr));
  gap: 1px;
  margin: 0;
  border-top: 1px solid color-mix(in srgb, #b45309 14%, transparent);
  background: color-mix(in srgb, #b45309 14%, transparent);
}

.stat {
  display: block;
  padding: 13px 20px;
  border: none;
  background: color-mix(in srgb, #fff7ed 82%, transparent);
  font: inherit;
  text-align: start;
  cursor: pointer;
  animation: ot-settle 520ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--s) * 70ms + 120ms);
  transition: background var(--ot-d-fast) var(--ot-ease);
}

.stat:hover,
.stat.is-on {
  background: #fff;
}

.stat.is-on {
  box-shadow: inset 0 -2px 0 #b45309;
}

.stat:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.stat__label {
  display: flex;
  align-items: center;
  gap: 6px;
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  letter-spacing: var(--ot-track-wide);
  text-transform: uppercase;
  color: #b45309;
}

.stat__label i {
  font-size: 11px;
}

.stat__value {
  margin: 3px 0 0;
  font-size: var(--ot-t-lg);
  font-weight: 700;
  color: #7c2d12;
  font-variant-numeric: tabular-nums;
}

.stat__value--warn {
  color: #b45309;
}

@media (max-width: 900px) {
  .lh__body {
    flex-wrap: wrap;
  }

  .lh__stats {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  /* Five counts in two columns: the last one takes the whole row. */
  .lh__stats .stat:last-child:nth-child(odd) {
    grid-column: 1 / -1;
  }
}

@media (max-width: 560px) {
  .lh__body {
    padding: 18px;
  }

  .lh__rig {
    display: none;
  }

  .lh__actions {
    width: 100%;
  }

  .stat {
    padding: 11px 14px;
  }
}

/* ---- The list ------------------------------------------------------------------------- */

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
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  letter-spacing: var(--ot-track-wide);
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
  font-weight: 600;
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
  font-weight: 600;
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

/* ---- Loading, empty, error --------------------------------------------------------- */

.skel-stack {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 1px;
  background: var(--ot-border-soft);
}

.skel {
  height: 76px;
  background: linear-gradient(
    90deg,
    var(--ot-surface) 25%,
    color-mix(in srgb, var(--ot-surface-3) 60%, #fff) 37%,
    var(--ot-surface) 63%
  );
  background-size: 400% 100%;
  animation: ot-sweep 1.5s var(--ot-ease-in-out) infinite;
  animation-delay: calc(var(--i) * 90ms);
}

.lempty {
  display: grid;
  justify-items: center;
  gap: 9px;
  padding: 54px 24px;
  text-align: center;
}

.lr > .lempty {
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: var(--ot-surface);
}

.lempty__icon {
  display: grid;
  place-items: center;
  width: 54px;
  height: 54px;
  border-radius: 50%;
  background: var(--ot-surface-3);
  color: var(--ot-text-faint);
  font-size: 21px;
}

.lempty__title {
  margin: 4px 0 0;
  font-size: var(--ot-t-md);
  font-weight: 600;
  color: var(--ot-text);
}

.lempty__text {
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
  .lh__orb,
  .lh__rig-inner,
  .lh__card,
  .skel {
    animation: none;
  }
}
</style>
