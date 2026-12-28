<template>
  <div class="of">
    <!-- Hero -->
    <header class="fh">
      <div class="fh__cover" aria-hidden="true">
        <span class="fh__orb fh__orb--a"></span>
        <span class="fh__orb fh__orb--b"></span>
        <span class="fh__bars">
          <span v-for="n in 7" :key="n" :style="{ '--h': `${BARS[n - 1]}%`, '--n': n }"></span>
        </span>
      </div>

      <div class="fh__body">
        <!-- How much of what is offered is confirmed, as a ring -->
        <div class="fh__ring" role="img" :aria-label="ringLabel">
          <svg viewBox="0 0 64 64" aria-hidden="true">
            <circle class="fh__ring-track" cx="32" cy="32" r="27" />
            <circle
              class="fh__ring-fill"
              cx="32"
              cy="32"
              r="27"
              :stroke-dasharray="`${share * 169.65} 169.65`"
            />
          </svg>
          <span class="fh__ring-value">{{ Math.round(share * 100) }}%</span>
        </div>

        <div class="fh__text">
          <h1 class="fh__title">{{ t(`${KEY}.title`) }}</h1>
          <p class="fh__subtitle">{{ t(`${KEY}.subtitle`) }}</p>
        </div>

        <div class="fh__actions">
          <label v-if="terms.length > 1" class="fh__term">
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
            <i class="bi bi-chevron-down fh__chev" aria-hidden="true"></i>
          </label>
          <AppButton v-if="can.manage" icon="bi bi-plus-lg" @click="openAdd">
            {{ t(`${KEY}.actions.add`) }}
          </AppButton>
          <AppButton
            v-if="can.manage"
            icon="bi bi-graph-up-arrow"
            variant="primary"
            @click="openForecast"
          >
            {{ t(`${KEY}.actions.estimate`) }}
          </AppButton>
          <AppButton
            v-if="can.confirm && drafts.length"
            icon="bi bi-patch-check"
            :loading="confirmingAll"
            variant="primary"
            @click="askConfirmAll = true"
          >
            {{ t(`${KEY}.actions.confirmAll`, { count: drafts.length }) }}
          </AppButton>
        </div>
      </div>

      <dl v-if="term" class="fh__stats">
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

      <div v-else :key="`body-${term.id}`" class="of__body" :class="{ 'is-busy': turning }">
        <p v-if="closed" class="of__notice is-closed" role="status">
          <i class="bi bi-lock" aria-hidden="true"></i>
          {{ t(`${KEY}.closedNote`) }}
        </p>

        <!-- Nothing offered yet: where to start -->
        <section v-if="!rows.length" class="start">
          <div class="start__art" aria-hidden="true">
            <span class="start__card is-a"><i class="bi bi-journals"></i></span>
            <span class="start__plus">+</span>
            <span class="start__card is-b"><i class="bi bi-arrow-repeat"></i></span>
            <span class="start__eq">=</span>
            <span class="start__card is-c"><i class="bi bi-collection-fill"></i></span>
          </div>
          <h2 class="start__title">
            {{ t(`${KEY}.empty.noneTitle`, { term: localName(term) }) }}
          </h2>
          <p class="start__text">
            {{ can.manage ? t(`${KEY}.empty.noneText`) : t(`${KEY}.empty.noneTextRead`) }}
          </p>
          <div v-if="can.manage" class="start__actions">
            <AppButton icon="bi bi-graph-up-arrow" variant="primary" @click="openForecast">
              {{ t(`${KEY}.actions.estimate`) }}
            </AppButton>
            <AppButton icon="bi bi-plus-lg" @click="openAdd">
              {{ t(`${KEY}.actions.add`) }}
            </AppButton>
          </div>
        </section>

        <section v-else class="card card--list">
          <div class="obar">
            <div class="obar__chips" role="group" :aria-label="t(`${KEY}.filters.label`)">
              <button
                v-for="option in STATUS_FILTERS"
                :key="option"
                type="button"
                class="chip"
                :class="[`is-${option}`, { 'is-on': status === option }]"
                :aria-pressed="status === option ? 'true' : 'false'"
                @click="status = option"
              >
                {{ t(`${KEY}.filters.${option}`) }}
                <span class="chip__count">{{ chipCounts[option] ?? 0 }}</span>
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
            <OfferingRow
              v-for="(row, index) in pageItems"
              :key="row.id"
              :index="index"
              :row="row"
              @open="openOffering(row)"
            />
          </ul>
          <div v-else class="onone">
            <i class="bi bi-search" aria-hidden="true"></i>
            <p>{{ t(`${KEY}.empty.filtered`) }}</p>
            <AppButton icon="bi bi-x-lg" @click="clearFilters">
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

  <ForecastPanel
    :defaults="defaults"
    :forecast="forecast"
    :open="forecast.open"
    :term="term"
    :to-write="toWrite"
    @apply="applyForecast"
    @close="closeForecast"
    @option="setForecastOption"
    @preview="previewForecast"
    @toggle="toggleSkip"
  />

  <AddCoursePanel
    :adder="adder"
    :open="adder.open"
    :term="term"
    @add="addCourse"
    @close="closeAdd"
    @query="setAddQuery"
  />

  <OfferingPanel
    :busy="panel.busy"
    :can="can"
    :dirty="formDirty"
    :error="panel.error"
    :form="form"
    :form-error="formError"
    :loading="panel.loading"
    :offering="panelOffering"
    :open="panel.open"
    :row="panel.row"
    :term="term"
    @back-to-estimate="backToEstimate"
    @close="closeOffering"
    @confirm="confirmOne"
    @field="setField"
    @save="saveFigures"
    @step="step"
  />

  <AppConfirmDialog
    :cancel-text="t('common.actions.cancel')"
    :confirm-text="t(`${KEY}.confirmAll.confirm`)"
    :message="t(`${KEY}.confirmAll.message`, { count: drafts.length })"
    :open="askConfirmAll"
    :title="t(`${KEY}.confirmAll.title`, { term: localName(term) })"
    @cancel="askConfirmAll = false"
    @confirm="confirmAll"
  />
</template>

<script setup>
/**
 * A term's offerings (Phase 6, step 3): every course offered, the students
 * it is expected to draw and the sections that takes. The coordinator
 * estimates the demand from the study plans and the earlier failures,
 * previews and applies it, offers courses by hand and adjusts the figures;
 * academic affairs confirms them; a dean or a head follows their own.
 */
import { computed, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppConfirmDialog from '@/components/common/AppConfirmDialog.vue'
import AppCountUp from '@/components/common/AppCountUp.vue'
import AppPagination from '@/components/common/AppPagination.vue'
import GroupedOptions from '@/components/common/GroupedOptions.vue'
import { usePagination } from '@/lib/usePagination'
import { useOptionGroups } from '@/lib/useOptionGroups'
import { KEY, SORTS, STATUS_FILTERS } from '@/features/offerings/lib/offerings'
import { useOfferingsPage } from '@/features/offerings/model/composables/useOfferingsPage'
import AddCoursePanel from '@/features/offerings/ui/components/AddCoursePanel.vue'
import ForecastPanel from '@/features/offerings/ui/components/ForecastPanel.vue'
import OfferingPanel from '@/features/offerings/ui/components/OfferingPanel.vue'
import OfferingRow from '@/features/offerings/ui/components/OfferingRow.vue'
import { localName } from '@/lib/names'

/** The hero's backdrop: a demand chart, rising. */
const BARS = [34, 52, 44, 68, 58, 82, 74]

const { t } = useI18n()

const {
  loading,
  turning,
  loadError,
  term,
  terms,
  counts,
  totals,
  defaults,
  closed,
  rows,
  visible,
  chipCounts,
  departments,
  drafts,
  can,
  status,
  department,
  query,
  sort,
  reload,
  switchTerm,
  clearFilters,
  forecast,
  toWrite,
  openForecast,
  closeForecast,
  previewForecast,
  setForecastOption,
  toggleSkip,
  applyForecast,
  adder,
  openAdd,
  closeAdd,
  setAddQuery,
  addCourse,
  panel,
  panelOffering,
  form,
  formError,
  formDirty,
  openOffering,
  closeOffering,
  setField,
  saveFigures,
  backToEstimate,
  step,
  confirmOne,
  askConfirmAll,
  confirmingAll,
  confirmAll,
} = useOfferingsPage()

/** The departments under their college, as every department list shows them. */
const { byCollege } = useOptionGroups()
const departmentGroups = computed(() => byCollege(departments.value))

const share = computed(() => {
  const c = counts.value
  return c.offerings ? (c.confirmed ?? 0) / c.offerings : 0
})

const ringLabel = computed(() =>
  t(`${KEY}.ring`, { confirmed: counts.value.confirmed ?? 0, count: counts.value.offerings ?? 0 }),
)

const statCells = computed(() => {
  const c = counts.value
  const sums = totals.value
  return [
    {
      key: 'offerings',
      icon: 'bi bi-journal-bookmark',
      label: t(`${KEY}.stats.offerings`),
      value: c.offerings ?? 0,
      note: c.cancelled ? t(`${KEY}.stats.cancelled`, { count: c.cancelled }) : '',
    },
    {
      key: 'students',
      icon: 'bi bi-people',
      label: t(`${KEY}.stats.students`),
      value: sums.students ?? 0,
    },
    {
      key: 'sections',
      icon: 'bi bi-collection',
      label: t(`${KEY}.stats.sections`),
      value: (sums.theory ?? 0) + (sums.lab ?? 0),
      note: t(`${KEY}.stats.split`, { theory: sums.theory ?? 0, lab: sums.lab ?? 0 }),
    },
    {
      key: 'drafts',
      icon: 'bi bi-hourglass-split',
      label: t(`${KEY}.stats.drafts`),
      value: c.draft ?? 0,
      tone: c.draft ? 'warn' : '',
    },
    {
      key: 'attention',
      icon: 'bi bi-exclamation-triangle',
      label: t(`${KEY}.stats.attention`),
      value: chipCounts.value.attention ?? 0,
      tone: chipCounts.value.attention ? 'danger' : '',
    },
  ]
})

/* ---- One page of offerings at a time ------------------------------------------------- */

const { page, pageSize, total, from, to, pageItems, setPage, setPageSize, reset } = usePagination(
  () => visible.value,
  { pageSize: 25, storageKey: 'offerings' },
)

watch([status, department, query, sort, term], reset)
</script>

<style scoped>
.of {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 16px;
}

.of__body {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 16px;
  transition: opacity var(--ot-d-fast) var(--ot-ease);
}

.of__body.is-busy {
  opacity: 0.6;
  pointer-events: none;
}

.of__notice {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  padding: 10px 14px;
  border-radius: var(--ot-r-md);
  font-size: var(--ot-t-xs);
  font-weight: 600;
}

.of__notice.is-pending {
  background: color-mix(in srgb, var(--ot-amber) 10%, var(--ot-surface));
  color: #92400e;
}

.of__notice.is-closed {
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
}

/* ---- Hero ------------------------------------------------------------------------- */

.fh {
  position: relative;
  overflow: hidden;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: linear-gradient(135deg, #eef2ff, #e0e7ff 52%, #ddd6fe);
  box-shadow: var(--ot-shadow-sm);
}

.fh__cover {
  position: absolute;
  inset: 0;
  pointer-events: none;
}

.fh__orb {
  position: absolute;
  border-radius: 50%;
  filter: blur(8px);
}

.fh__orb--a {
  inset-block-start: -130px;
  inset-inline-end: -50px;
  width: 300px;
  height: 300px;
  background: radial-gradient(circle at 35% 35%, rgba(79, 70, 229, 0.22), transparent 70%);
  animation: ot-drift 16s var(--ot-ease-in-out) infinite;
}

.fh__orb--b {
  inset-block-end: -150px;
  inset-inline-start: 22%;
  width: 250px;
  height: 250px;
  background: radial-gradient(circle at 60% 40%, rgba(245, 158, 11, 0.14), transparent 70%);
  animation: ot-drift 20s var(--ot-ease-in-out) infinite reverse;
}

/* A chart of demand rising behind the title. */
.fh__bars {
  position: absolute;
  inset-block-end: 0;
  inset-inline-end: 26px;
  display: flex;
  align-items: flex-end;
  gap: 7px;
  height: 78%;
  opacity: 0.5;
  mask-image: linear-gradient(to top, #000, transparent 92%);
}

.fh__bars span {
  width: 13px;
  height: var(--h);
  border-radius: 5px 5px 0 0;
  background: linear-gradient(to top, rgba(99, 102, 241, 0.35), rgba(99, 102, 241, 0.08));
  transform-origin: bottom;
  animation: rise 900ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--n) * 70ms + 150ms);
}

@keyframes rise {
  from {
    transform: scaleY(0.1);
  }
}

.fh__body {
  position: relative;
  display: flex;
  align-items: center;
  gap: 20px;
  padding: 22px 26px;
}

.fh__ring {
  position: relative;
  flex: none;
  display: grid;
  place-items: center;
  width: 84px;
  height: 84px;
}

.fh__ring svg {
  position: absolute;
  inset: 0;
  transform: rotate(-90deg);
}

.fh__ring-track {
  fill: none;
  stroke: color-mix(in srgb, #fff 70%, transparent);
  stroke-width: 7;
}

.fh__ring-fill {
  fill: none;
  stroke: #059669;
  stroke-width: 7;
  stroke-linecap: round;
  transition: stroke-dasharray var(--ot-d-slow) var(--ot-ease-out);
}

.fh__ring-value {
  position: relative;
  font-size: var(--ot-t-md);
  font-weight: 700;
  color: #1e1b4b;
  font-variant-numeric: tabular-nums;
}

.fh__text {
  flex: 1;
  min-width: 0;
}

.fh__title {
  margin: 0;
  font-size: var(--ot-t-xl);
  font-weight: 700;
  color: #1e1b4b;
  letter-spacing: var(--ot-track-tight);
}

.fh__subtitle {
  margin: 5px 0 0;
  max-width: 70ch;
  font-size: var(--ot-t-sm);
  color: #4338ca;
  line-height: var(--ot-lh-base);
}

.fh__actions {
  flex: none;
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: flex-end;
  gap: 8px;
  max-width: 48%;
}

.fh__term {
  position: relative;
  display: inline-flex;
  align-items: center;
  height: 40px;
  border: 1px solid color-mix(in srgb, #4338ca 25%, transparent);
  border-radius: 12px;
  background: color-mix(in srgb, #fff 80%, transparent);
  color: #4338ca;
}

.fh__term > i:first-of-type {
  padding-inline: 12px 6px;
}

.fh__term select {
  height: 100%;
  padding-inline-end: 30px;
  border: none;
  background: transparent;
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: #1e1b4b;
  appearance: none;
  cursor: pointer;
}

.fh__term select:focus-visible {
  outline: none;
}

.fh__term:focus-within {
  box-shadow: var(--ot-ring);
}

.fh__chev {
  position: absolute;
  inset-inline-end: 11px;
  font-size: 10px;
  pointer-events: none;
}

.fh__stats {
  position: relative;
  display: grid;
  grid-template-columns: repeat(5, minmax(0, 1fr));
  gap: 1px;
  margin: 0;
  border-top: 1px solid color-mix(in srgb, #4338ca 14%, transparent);
  background: color-mix(in srgb, #4338ca 14%, transparent);
}

.stat {
  padding: 13px 20px;
  background: color-mix(in srgb, #eef2ff 86%, transparent);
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
  color: #4338ca;
}

.stat__value {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 2px 7px;
  margin: 3px 0 0;
  font-size: var(--ot-t-lg);
  font-weight: 700;
  color: #1e1b4b;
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
  color: #4338ca;
  opacity: 0.85;
}

@media (max-width: 1100px) {
  .fh__body {
    flex-wrap: wrap;
  }

  .fh__actions {
    max-width: none;
    width: 100%;
    justify-content: flex-start;
  }

  .fh__stats {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }

  .stat:last-child {
    grid-column: span 2;
  }
}

@media (max-width: 560px) {
  .fh__body {
    padding: 18px;
  }

  .fh__ring {
    width: 64px;
    height: 64px;
  }

  .fh__bars {
    inset-inline-end: 10px;
    gap: 5px;
  }

  .fh__bars span {
    width: 9px;
  }

  .fh__term {
    flex: 1 1 100%;
  }

  .fh__term select {
    flex: 1;
    min-width: 0;
  }

  .fh__actions > :not(.fh__term) {
    flex: 1 1 auto;
  }

  .fh__stats {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .stat {
    padding: 11px 14px;
  }

  .stat:last-child {
    grid-column: 1 / -1;
  }
}

/* ---- Nothing offered yet ------------------------------------------------------------- */

.start {
  display: grid;
  justify-items: center;
  gap: 10px;
  padding: 40px 24px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background:
    radial-gradient(circle at 50% 0, color-mix(in srgb, #818cf8 14%, transparent), transparent 60%),
    var(--ot-surface);
  text-align: center;
  box-shadow: var(--ot-shadow-sm);
}

.start__art {
  display: flex;
  align-items: center;
  gap: 10px;
  margin-bottom: 6px;
}

.start__card {
  display: grid;
  place-items: center;
  width: 54px;
  height: 54px;
  border-radius: 16px;
  font-size: 22px;
  box-shadow: 0 8px 22px -10px rgba(67, 56, 202, 0.55);
  animation: float 4.5s var(--ot-ease-in-out) infinite;
}

.start__card.is-a {
  background: linear-gradient(135deg, #e0e7ff, #c7d2fe);
  color: #4338ca;
}

.start__card.is-b {
  background: linear-gradient(135deg, #fef3c7, #fde68a);
  color: #b45309;
  animation-delay: 300ms;
}

.start__card.is-c {
  background: linear-gradient(135deg, #6366f1, #4338ca);
  color: #fff;
  animation-delay: 600ms;
}

.start__plus,
.start__eq {
  font-size: var(--ot-t-lg);
  font-weight: 700;
  color: #6366f1;
}

@keyframes float {
  50% {
    transform: translateY(-5px);
  }
}

.start__title {
  margin: 0;
  font-size: var(--ot-t-lg);
  font-weight: 700;
  color: var(--ot-text);
}

.start__text {
  margin: 0;
  max-width: 58ch;
  font-size: var(--ot-t-sm);
  line-height: var(--ot-lh-base);
  color: var(--ot-text-muted);
}

.start__actions {
  display: flex;
  flex-wrap: wrap;
  justify-content: center;
  gap: 8px;
  margin-top: 6px;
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
  border-color: color-mix(in srgb, #4f46e5 45%, transparent);
  background: color-mix(in srgb, #4f46e5 9%, var(--ot-surface));
  color: #4338ca;
}

.chip.is-attention.is-on {
  border-color: color-mix(in srgb, var(--ot-amber) 60%, transparent);
  background: color-mix(in srgb, var(--ot-amber) 12%, var(--ot-surface));
  color: #92400e;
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
  border-color: #4f46e5;
}

@media (max-width: 560px) {
  .card {
    padding: 16px 14px;
  }

  .card--list {
    padding: 0;
  }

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
  .fh__orb,
  .fh__bars span,
  .stat,
  .skel,
  .start__card {
    animation: none;
  }
}
</style>
