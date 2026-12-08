<template>
  <AppShell :page-title="t('routes.auditLogs')">
    <div class="al">
      <!-- Hero -->
      <header class="ah">
        <div class="ah__cover" aria-hidden="true">
          <span class="ah__orb ah__orb--a"></span>
          <span class="ah__orb ah__orb--b"></span>
          <span class="ah__grid"></span>
        </div>

        <div class="ah__body">
          <!-- A stack of records standing in three dimensions -->
          <div class="ah__rig" aria-hidden="true">
            <div class="ah__rig-inner">
              <span class="ah__sheet ah__sheet--a"></span>
              <span class="ah__sheet ah__sheet--b"></span>
              <span class="ah__sheet ah__sheet--c"></span>
            </div>
          </div>

          <div class="ah__text">
            <h1 class="ah__title">{{ t(`${KEY}.title`) }}</h1>
            <p class="ah__subtitle">{{ t(`${KEY}.subtitle`) }}</p>
          </div>

          <div class="ah__actions">
            <AppActionButton
              icon="bi bi-arrow-clockwise"
              :loading="loading"
              variant="ghost"
              @click="refresh"
            >
              {{ t(`${KEY}.actions.refresh`) }}
            </AppActionButton>
          </div>
        </div>

        <dl class="ah__stats">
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
        <section v-if="!can.view.value" key="forbidden" class="aempty">
          <span class="aempty__icon"><i class="bi bi-lock" aria-hidden="true"></i></span>
          <h2 class="aempty__title">{{ t(`${KEY}.empty.forbiddenTitle`) }}</h2>
          <p class="aempty__text">{{ t(`${KEY}.empty.forbiddenText`) }}</p>
        </section>

        <div v-else key="trail" class="trail">
          <!-- Filters -->
          <section class="filters">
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

            <div class="filters__row">
              <label class="pick">
                <span class="pick__label">{{ t(`${KEY}.filters.eventType`) }}</span>
                <span class="pick__control">
                  <select
                    :value="filters.eventType"
                    @change="setFilter('eventType', $event.target.value)"
                  >
                    <option value="all">{{ t(`${KEY}.filters.allEventTypes`) }}</option>
                    <option v-for="type in EVENT_TYPES" :key="type" :value="type">
                      {{ t(`${KEY}.eventTypes.${type}`) }}
                    </option>
                  </select>
                  <i class="bi bi-chevron-down" aria-hidden="true"></i>
                </span>
              </label>

              <label class="pick">
                <span class="pick__label">{{ t(`${KEY}.filters.module`) }}</span>
                <span class="pick__control">
                  <select
                    :value="filters.module"
                    @change="setFilter('module', $event.target.value)"
                  >
                    <option value="all">{{ t(`${KEY}.filters.allModules`) }}</option>
                    <option v-for="key in moduleOptions" :key="key" :value="key">
                      {{ moduleLabel(key) }}
                    </option>
                  </select>
                  <i class="bi bi-chevron-down" aria-hidden="true"></i>
                </span>
              </label>

              <label class="pick">
                <span class="pick__label">{{ t(`${KEY}.filters.actor`) }}</span>
                <span class="pick__control">
                  <select
                    :value="filters.actorId"
                    @change="setFilter('actorId', $event.target.value)"
                  >
                    <option value="all">{{ t(`${KEY}.filters.allActors`) }}</option>
                    <option v-for="person in actorOptions" :key="person.id" :value="person.id">
                      {{ person.name }}
                    </option>
                  </select>
                  <i class="bi bi-chevron-down" aria-hidden="true"></i>
                </span>
              </label>

              <label class="pick pick--date">
                <span class="pick__label">{{ t(`${KEY}.filters.from`) }}</span>
                <input
                  type="date"
                  :value="filters.from"
                  @change="setFilter('from', $event.target.value)"
                />
              </label>

              <label class="pick pick--date">
                <span class="pick__label">{{ t(`${KEY}.filters.to`) }}</span>
                <input
                  type="date"
                  :value="filters.to"
                  @change="setFilter('to', $event.target.value)"
                />
              </label>

              <button v-if="isFiltered" type="button" class="clear" @click="clearFilters">
                <i class="bi bi-x-lg" aria-hidden="true"></i>
                {{ t(`${KEY}.actions.clearFilters`) }}
              </button>
            </div>
          </section>

          <!-- The trail -->
          <section class="board">
            <div v-if="!initialized && loading" class="skel-stack" aria-busy="true">
              <div v-for="n in 6" :key="n" class="skel" :style="{ '--i': n }"></div>
            </div>

            <div v-else-if="loadError" class="aempty">
              <span class="aempty__icon"><i class="bi bi-wifi-off" aria-hidden="true"></i></span>
              <h2 class="aempty__title">{{ t(`${KEY}.empty.errorTitle`) }}</h2>
              <p class="aempty__text">{{ t(`${KEY}.empty.errorText`) }}</p>
              <AppActionButton icon="bi bi-arrow-clockwise" :loading="loading" @click="refresh">
                {{ t(`${KEY}.actions.retry`) }}
              </AppActionButton>
            </div>

            <div v-else-if="isEmpty" class="aempty">
              <span class="aempty__icon"
                ><i class="bi bi-journal-text" aria-hidden="true"></i
              ></span>
              <h2 class="aempty__title">
                {{ isFiltered ? t(`${KEY}.empty.filteredTitle`) : t(`${KEY}.empty.title`) }}
              </h2>
              <p class="aempty__text">
                {{ isFiltered ? t(`${KEY}.empty.filteredText`) : t(`${KEY}.empty.text`) }}
              </p>
              <AppActionButton v-if="isFiltered" icon="bi bi-x-lg" @click="clearFilters">
                {{ t(`${KEY}.actions.clearFilters`) }}
              </AppActionButton>
            </div>

            <template v-else>
              <div v-for="day in days" :key="day.day" class="day">
                <h2 class="day__head">
                  <span class="day__label">{{ dayLabel(day.day) }}</span>
                  <span class="day__count">{{
                    t(`${KEY}.days.count`, { count: day.rows.length })
                  }}</span>
                </h2>

                <ul class="entries">
                  <AuditEntryRow
                    v-for="row in day.rows"
                    :key="row.id"
                    :actor="nameFor(row)"
                    :changes="openEntry?.id === row.id ? openChangedFields : []"
                    :initials="initialsFor(row)"
                    :module-label="moduleLabel(row.module)"
                    :open="openEntry?.id === row.id"
                    :pairs="openEntry?.id === row.id ? openDetailPairs : []"
                    :role="roleFor(row)"
                    :row="row"
                    :sentence="sentenceFor(row)"
                    :time="timeFor(row)"
                    @toggle="openDetail(row)"
                  />
                </ul>
              </div>

              <AppPagination
                :busy="loading"
                :from="firstRow"
                :page="meta.page"
                :page-size="meta.perPage"
                :page-size-options="PER_PAGE_OPTIONS"
                :to="lastRow"
                :total="meta.total"
                @update:page="setPage"
                @update:page-size="setPerPage"
              />
            </template>
          </section>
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
import AppPagination from '@/components/common/AppPagination.vue'
import AppShell from '@/components/layout/AppShell.vue'
import { EVENT_TYPES, PER_PAGE_OPTIONS, humanize } from '@/features/audit-logs/lib/auditCatalogue'
import { useAuditLogsPage } from '@/features/audit-logs/model/composables/useAuditLogsPage'
import AuditEntryRow from '@/features/audit-logs/ui/components/AuditEntryRow.vue'

const KEY = 'pages.auditLogs'
const uid = `al-${Math.random().toString(36).slice(2, 8)}`

const { t, te } = useI18n()

const {
  days,
  summary,
  meta,
  initialized,
  loading,
  loadError,
  isEmpty,
  isFiltered,
  filters,
  moduleOptions,
  actorOptions,
  firstRow,
  lastRow,
  can,
  openEntry,
  openDetailPairs,
  openChangedFields,
  refresh,
  setFilter,
  clearFilters,
  setPage,
  setPerPage,
  sentenceFor,
  nameFor,
  initialsFor,
  roleFor,
  timeFor,
  dayLabel,
  openDetail,
} = useAuditLogsPage()

const statCells = computed(() => [
  {
    key: 'total',
    icon: 'bi bi-journal-text',
    label: t(`${KEY}.stats.total`),
    value: summary.value.total,
    note: isFiltered.value ? t(`${KEY}.stats.filtered`) : '',
  },
  {
    key: 'today',
    icon: 'bi bi-sun',
    label: t(`${KEY}.stats.today`),
    value: summary.value.today,
  },
  {
    key: 'actors',
    icon: 'bi bi-people',
    label: t(`${KEY}.stats.actors`),
    value: summary.value.actors,
  },
  {
    key: 'flagged',
    icon: 'bi bi-exclamation-triangle',
    label: t(`${KEY}.stats.flagged`),
    value: summary.value.warning + summary.value.error,
    note: t(`${KEY}.stats.flaggedNote`, { count: summary.value.error }),
    tone: summary.value.warning + summary.value.error > 0 ? 'warn' : '',
  },
])

/** A module the page has a name for, else the stored key made readable. */
function moduleLabel(key) {
  const path = `${KEY}.modules.${key}`
  return te(path) ? t(path) : humanize(key)
}
</script>

<style scoped>
.al {
  display: grid;
  /* An implicit auto column would size to the widest child and never shrink. */
  grid-template-columns: minmax(0, 1fr);
  gap: 16px;
}

/* ---- Hero ---------------------------------------------------------------------------- */

.ah {
  position: relative;
  overflow: hidden;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: linear-gradient(135deg, #ecfeff, #cffafe 55%, #a5f3fc);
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
  inset-inline-end: -50px;
  width: 300px;
  height: 300px;
  background: radial-gradient(circle at 35% 35%, rgba(14, 116, 144, 0.22), transparent 70%);
  animation: drift 14s var(--ot-ease-in-out) infinite;
}

.ah__orb--b {
  inset-block-end: -150px;
  inset-inline-start: 18%;
  width: 260px;
  height: 260px;
  background: radial-gradient(circle at 60% 40%, rgba(37, 99, 235, 0.14), transparent 70%);
  animation: drift 18s var(--ot-ease-in-out) infinite reverse;
}

@keyframes drift {
  50% {
    transform: translate3d(-20px, 14px, 0) scale(1.07);
  }
}

.ah__grid {
  position: absolute;
  inset: 0;
  background-image:
    linear-gradient(color-mix(in srgb, #0e7490 9%, transparent) 1px, transparent 1px),
    linear-gradient(90deg, color-mix(in srgb, #0e7490 9%, transparent) 1px, transparent 1px);
  background-size: 28px 28px;
  mask-image: radial-gradient(circle at 88% 4%, #000, transparent 72%);
}

.ah__body {
  position: relative;
  display: flex;
  align-items: center;
  gap: 20px;
  padding: 22px 26px;
}

/* ---- A stack of records, standing up ------------------------------------------------- */

.ah__rig {
  flex: none;
  width: 92px;
  height: 84px;
  perspective: 640px;
}

.ah__rig-inner {
  position: relative;
  width: 100%;
  height: 100%;
  transform-style: preserve-3d;
  transform: rotateX(56deg) rotateZ(-34deg);
  animation: rig-in 900ms var(--ot-ease-out) backwards;
}

@keyframes rig-in {
  from {
    opacity: 0;
    transform: rotateX(56deg) rotateZ(-34deg) translateZ(-40px);
  }
}

.ah__sheet {
  position: absolute;
  inset: 0;
  margin: auto;
  width: 66px;
  height: 66px;
  border-radius: 12px;
  box-shadow: 0 12px 22px rgba(8, 145, 178, 0.24);
}

.ah__sheet--a {
  background: linear-gradient(135deg, #a5f3fc, #22d3ee);
  transform: translateZ(2px);
  animation: sheet-float 6s var(--ot-ease-in-out) infinite;
}

.ah__sheet--b {
  background: linear-gradient(135deg, #bae6fd, #38bdf8);
  transform: translateZ(14px);
  animation: sheet-float 6s var(--ot-ease-in-out) 0.5s infinite;
}

.ah__sheet--c {
  background: linear-gradient(135deg, #c7d2fe, #6366f1);
  transform: translateZ(26px);
  animation: sheet-float 6s var(--ot-ease-in-out) 1s infinite;
}

@keyframes sheet-float {
  50% {
    filter: brightness(1.12);
  }
}

.ah__text {
  flex: 1;
  min-width: 0;
}

.ah__title {
  margin: 0;
  font-size: var(--ot-t-xl);
  font-weight: 900;
  color: #083344;
  letter-spacing: -0.01em;
}

.ah__subtitle {
  margin: 5px 0 0;
  max-width: 64ch;
  font-size: var(--ot-t-sm);
  color: #0e7490;
  line-height: 1.6;
}

.ah__actions {
  flex: none;
}

/* ---- Stats ---------------------------------------------------------------------------- */

.ah__stats {
  position: relative;
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 1px;
  margin: 0;
  border-top: 1px solid color-mix(in srgb, #0e7490 14%, transparent);
  background: color-mix(in srgb, #0e7490 14%, transparent);
}

.stat {
  padding: 13px 20px;
  background: color-mix(in srgb, #ecfeff 80%, transparent);
  animation: stat-in 520ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--s) * 70ms + 120ms);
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
  color: #0e7490;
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
  color: #083344;
  font-variant-numeric: tabular-nums;
}

.stat__value--warn {
  color: #92400e;
}

.stat__value small {
  font-size: 0.64rem;
  font-weight: 700;
  color: #0e7490;
  opacity: 0.85;
}

@media (max-width: 900px) {
  .ah__body {
    flex-wrap: wrap;
  }

  .ah__stats {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

@media (max-width: 560px) {
  .ah__body {
    padding: 18px;
  }

  .ah__rig {
    display: none;
  }

  .ah__actions {
    width: 100%;
  }

  .stat {
    padding: 11px 14px;
  }
}

/* ---- Filters -------------------------------------------------------------------------- */

.trail {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 16px;
}

.filters {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 12px;
  padding: 14px 18px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-sm);
}

.filters__search {
  position: relative;
  display: flex;
  align-items: center;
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
  height: 40px;
  padding-inline: 38px 14px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-2);
  font: inherit;
  font-size: var(--ot-t-sm);
  color: var(--ot-text);
}

.filters__input::placeholder {
  color: var(--ot-text-faint);
}

.filters__input:focus-visible {
  outline: none;
  border-color: color-mix(in srgb, #0891b2 45%, var(--ot-border));
  box-shadow: var(--ot-ring);
}

.filters__row {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-end;
  gap: 10px 14px;
}

.pick {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 4px;
  min-width: 0;
  flex: 1 1 160px;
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

.pick select,
.pick--date input {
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

.pick--date input {
  padding-inline: 12px;
}

.pick__control i {
  position: absolute;
  inset-inline-end: 10px;
  font-size: 10px;
  color: var(--ot-text-faint);
  pointer-events: none;
}

.pick select:focus-visible,
.pick--date input:focus-visible {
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

/* ---- The trail ------------------------------------------------------------------------- */

.board {
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-sm);
  overflow: hidden;
}

.day__head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  margin: 0;
  padding: 9px 18px;
  border-block: 1px solid var(--ot-border-soft);
  background: var(--ot-surface-2);
  font-size: 0.66rem;
  font-weight: 800;
  letter-spacing: 0.03em;
  text-transform: uppercase;
  color: var(--ot-text-muted);
  position: sticky;
  inset-block-start: 0;
  z-index: 2;
}

.day:first-child .day__head {
  border-block-start: none;
}

.day__count {
  font-weight: 700;
  color: var(--ot-text-faint);
  font-variant-numeric: tabular-nums;
}

.entries {
  margin: 0;
  padding: 0;
  list-style: none;
}

/* ---- Loading, empty, error ---------------------------------------------------------------- */

.skel-stack {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 1px;
  background: var(--ot-border-soft);
}

.skel {
  height: 62px;
  background: linear-gradient(
    90deg,
    var(--ot-surface) 25%,
    color-mix(in srgb, var(--ot-surface-3) 60%, #fff) 37%,
    var(--ot-surface) 63%
  );
  background-size: 400% 100%;
  animation: shimmer 1.5s var(--ot-ease-in-out) infinite;
}

@keyframes shimmer {
  from {
    background-position: 100% 0;
  }
  to {
    background-position: 0 0;
  }
}

.aempty {
  display: grid;
  justify-items: center;
  gap: 9px;
  padding: 54px 24px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: var(--ot-surface);
  text-align: center;
}

.board .aempty {
  border: none;
  border-radius: 0;
  box-shadow: none;
}

.aempty__icon {
  display: grid;
  place-items: center;
  width: 54px;
  height: 54px;
  border-radius: 50%;
  background: var(--ot-surface-3);
  color: var(--ot-text-faint);
  font-size: 21px;
}

.aempty__title {
  margin: 4px 0 0;
  font-size: var(--ot-t-md);
  font-weight: 800;
  color: var(--ot-text);
}

.aempty__text {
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
  .ah__orb,
  .ah__rig-inner,
  .ah__sheet,
  .skel {
    animation: none;
  }
}
</style>
