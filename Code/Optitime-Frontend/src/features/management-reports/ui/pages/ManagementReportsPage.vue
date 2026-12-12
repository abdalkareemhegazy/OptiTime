<template>
  <AppShell :page-title="t('routes.managementReports')">
    <div ref="sheetRef" class="mr">
      <!-- Hero -->
      <header class="mrh">
        <div class="mrh__cover" aria-hidden="true">
          <span class="mrh__orb mrh__orb--a"></span>
          <span class="mrh__orb mrh__orb--b"></span>
          <span class="mrh__grid"></span>
        </div>

        <div class="mrh__body">
          <div class="mrh__text">
            <span class="mrh__eyebrow">
              <i class="bi bi-graph-up-arrow" aria-hidden="true"></i>
              {{ t(`${KEY}.eyebrow`) }}
            </span>
            <h1 class="mrh__title">{{ t(`${KEY}.title`) }}</h1>
            <p class="mrh__subtitle">{{ t(`${KEY}.subtitle`) }}</p>
            <p v-if="semester" class="mrh__term">
              <span class="mrh__termName">{{ semester.name }}</span>
              <span v-if="semester.academic_year" class="mrh__year" dir="ltr">
                {{ semester.academic_year }}
              </span>
              <span class="mrh__state" :class="`is-${state || 'unknown'}`">
                {{ t(`${KEY}.states.${state || 'unknown'}`) }}
              </span>
            </p>
          </div>

          <div class="mrh__actions management-reports-pdf-exclude">
            <label v-if="semesters.length > 1" class="term">
              <span class="term__label">{{ t(`${KEY}.semesterLabel`) }}</span>
              <span class="term__control">
                <select
                  :value="semesterId"
                  :disabled="bootstrapping"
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
              :loading="panel.loading"
              variant="ghost"
              @click="refresh"
            >
              {{ t(`${KEY}.actions.refresh`) }}
            </AppActionButton>

            <AppActionButton
              icon="bi bi-file-earmark-pdf"
              :disabled="!canExport"
              :loading="exporting"
              variant="primary"
              @click="exportPdf"
            >
              {{ t(`${KEY}.actions.export`) }}
            </AppActionButton>
          </div>
        </div>
      </header>

      <section v-if="forbidden" class="note">
        <span class="note__icon"><i class="bi bi-lock" aria-hidden="true"></i></span>
        <h2 class="note__title">{{ t(`${KEY}.forbidden.title`) }}</h2>
        <p class="note__text">{{ t(`${KEY}.forbidden.text`) }}</p>
      </section>

      <template v-else>
        <!-- One reading at a time: the page used to fetch all six on load -->
        <nav class="tabs" :aria-label="t(`${KEY}.tabsLabel`)">
          <button
            v-for="(tab, index) in tabs"
            :key="tab.key"
            type="button"
            class="tab"
            :class="{ 'is-active': tab.key === active }"
            :style="{ '--i': index }"
            :aria-pressed="tab.key === active"
            @click="select(tab.key)"
          >
            <i :class="tab.icon" aria-hidden="true"></i>
            <span>{{ tab.label }}</span>
          </button>
        </nav>

        <div class="stage">
          <div v-if="bootstrapping || panel.loading" class="skel" aria-busy="true">
            <div v-for="n in 5" :key="n" class="skel__row" :style="{ '--i': n }"></div>
          </div>

          <section v-else-if="bootError || panel.error" class="note is-bad">
            <span class="note__icon"><i class="bi bi-wifi-off" aria-hidden="true"></i></span>
            <h2 class="note__title">{{ t(`${KEY}.errors.title`) }}</h2>
            <p class="note__text">{{ t(`${KEY}.errors.${panel.error || 'failed'}`) }}</p>
            <AppActionButton icon="bi bi-arrow-clockwise" @click="refresh">
              {{ t(`${KEY}.actions.retry`) }}
            </AppActionButton>
          </section>

          <!-- "No term" and "no timetable published" are different facts, and a
               row of zeros used to read the same for both. -->
          <section v-else-if="state && state !== 'published'" class="note">
            <span class="note__icon"><i class="bi bi-calendar-x" aria-hidden="true"></i></span>
            <h2 class="note__title">{{ t(`${KEY}.notes.${state}.title`) }}</h2>
            <p class="note__text">{{ t(`${KEY}.notes.${state}.text`) }}</p>
          </section>

          <RoomUsePanel
            v-else-if="active === 'rooms'"
            :per-room="perRoomHours"
            :rooms="rooms"
            :totals="roomTotals"
          />
          <LabUsePanel
            v-else-if="active === 'labs'"
            :misplaced="misplaced"
            :rooms="labRooms"
            :totals="labTotals"
          />
          <WeekShapePanel
            v-else-if="active === 'week'"
            :hour-profile="hourProfile"
            :totals="weekTotals"
            :week="week"
          />
          <PeakWindowsPanel
            v-else-if="active === 'peaks'"
            :totals="panel.data?.totals ?? null"
            :windows="windows"
          />
          <ResourceUsePanel
            v-else-if="active === 'resources'"
            :resources="resources"
            :totals="resourceTotals"
          />
          <CompliancePanel
            v-else-if="active === 'compliance'"
            :findings="findings"
            :totals="complianceTotals"
          />
        </div>
      </template>
    </div>
  </AppShell>
</template>

<script setup>
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import AppActionButton from '@/components/common/AppActionButton.vue'
import AppShell from '@/components/layout/AppShell.vue'
import CompliancePanel from '@/features/management-reports/ui/components/CompliancePanel.vue'
import LabUsePanel from '@/features/management-reports/ui/components/LabUsePanel.vue'
import PeakWindowsPanel from '@/features/management-reports/ui/components/PeakWindowsPanel.vue'
import ResourceUsePanel from '@/features/management-reports/ui/components/ResourceUsePanel.vue'
import RoomUsePanel from '@/features/management-reports/ui/components/RoomUsePanel.vue'
import WeekShapePanel from '@/features/management-reports/ui/components/WeekShapePanel.vue'
import { useManagementReportsPage } from '@/features/management-reports/model/composables/useManagementReportsPage'

const KEY = 'pages.managementReports'

const { t } = useI18n()
const toast = useToast()

const {
  semesters,
  semesterId,
  semester,
  bootstrapping,
  bootError,
  tabs,
  forbidden,
  active,
  panel,
  state,
  rooms,
  roomTotals,
  labRooms,
  labTotals,
  misplaced,
  week,
  hourProfile,
  weekTotals,
  windows,
  resources,
  resourceTotals,
  findings,
  complianceTotals,
  select,
  selectSemester,
  refresh,
} = useManagementReportsPage()

const sheetRef = ref(null)
const exporting = ref(false)

/** Hours a single room could be booked for in a full teaching week. */
const perRoomHours = computed(() => Number(panel.value.data?.frame?.teaching_hours_per_week) || 0)

const canExport = computed(
  () =>
    !bootstrapping.value &&
    !panel.value.loading &&
    !panel.value.error &&
    state.value === 'published',
)

/**
 * The reading on screen, as a page.
 *
 * The export rasterises the rendered panel rather than laying it out again in
 * a PDF library, because the browser is the only thing here that shapes Arabic
 * correctly — the server-rendered sheets elsewhere cannot.
 */
async function exportPdf() {
  if (!canExport.value || exporting.value || !sheetRef.value) return
  exporting.value = true
  try {
    const { downloadDomAsPdf } =
      await import('@/features/management-reports/lib/exportManagementReportPdf.js')
    await downloadDomAsPdf(sheetRef.value, `${semester.value?.code || 'term'}-${active.value}`)
    toast.success(t(`${KEY}.toasts.exported`))
  } catch {
    toast.error(t(`${KEY}.errors.pdfFailed`))
  } finally {
    exporting.value = false
  }
}
</script>

<style scoped>
.mr {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: clamp(14px, 1.6vw, 20px);
}

/* ---- Hero ---------------------------------------------------------------- */

.mrh {
  position: relative;
  border-radius: var(--ot-r-xl);
  background: linear-gradient(135deg, #2b1f73, var(--ot-brand-700) 52%, #7e22ce);
  color: #fff;
  overflow: hidden;
  box-shadow: var(--ot-shadow-lg);
}

.mrh__cover {
  position: absolute;
  inset: 0;
  pointer-events: none;
}

.mrh__orb {
  position: absolute;
  border-radius: 50%;
  filter: blur(46px);
  opacity: 0.5;
  animation: drift 16s ease-in-out infinite alternate;
}

.mrh__orb--a {
  inset-block-start: -70px;
  inset-inline-start: -40px;
  width: 260px;
  height: 260px;
  background: var(--ot-cyan);
}

.mrh__orb--b {
  inset-block-end: -110px;
  inset-inline-end: 8%;
  width: 300px;
  height: 300px;
  background: var(--ot-pink);
  animation-delay: -6s;
}

@keyframes drift {
  to {
    transform: translate3d(26px, -18px, 0) scale(1.12);
  }
}

.mrh__grid {
  position: absolute;
  inset: 0;
  background-image:
    linear-gradient(rgba(255, 255, 255, 0.08) 1px, transparent 1px),
    linear-gradient(90deg, rgba(255, 255, 255, 0.08) 1px, transparent 1px);
  background-size: 44px 44px;
  mask-image: linear-gradient(180deg, rgba(0, 0, 0, 0.55), transparent 78%);
}

.mrh__body {
  position: relative;
  display: flex;
  flex-wrap: wrap;
  align-items: flex-end;
  justify-content: space-between;
  gap: 18px;
  padding: clamp(20px, 3vw, 32px);
}

.mrh__text {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 5px;
  min-width: 0;
}

.mrh__eyebrow {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  padding: 4px 12px;
  border-radius: var(--ot-r-pill);
  background: rgba(255, 255, 255, 0.16);
  font-size: var(--ot-t-xs);
  font-weight: 800;
  width: fit-content;
}

.mrh__title {
  margin: 0;
  font-size: var(--ot-t-xl);
  font-weight: 800;
  line-height: var(--ot-lh-tight);
}

.mrh__subtitle {
  margin: 0;
  font-size: var(--ot-t-sm);
  color: rgba(255, 255, 255, 0.82);
  max-width: 54ch;
}

.mrh__term {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px 10px;
  margin: 6px 0 0;
  font-size: var(--ot-t-xs);
}

.mrh__termName {
  font-weight: 800;
}

.mrh__year {
  color: rgba(255, 255, 255, 0.7);
  font-variant-numeric: tabular-nums;
}

.mrh__state {
  padding: 2px 10px;
  border-radius: var(--ot-r-pill);
  background: rgba(255, 255, 255, 0.18);
  font-weight: 800;
}

.mrh__state.is-published {
  background: color-mix(in srgb, var(--ot-emerald) 70%, transparent);
  color: #05372a;
}

.mrh__state.is-not_published,
.mrh__state.is-no_semester {
  background: color-mix(in srgb, var(--ot-amber) 80%, transparent);
  color: #5a3a06;
}

.mrh__actions {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-end;
  gap: 10px;
}

.term {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 4px;
}

.term__label {
  font-size: 0.62rem;
  font-weight: 800;
  color: rgba(255, 255, 255, 0.76);
}

.term__control {
  position: relative;
  display: flex;
  align-items: center;
}

.term__control select {
  appearance: none;
  min-width: 170px;
  padding: 8px 34px 8px 12px;
  border: 1px solid rgba(255, 255, 255, 0.26);
  border-radius: var(--ot-r-sm);
  background: rgba(255, 255, 255, 0.14);
  color: #fff;
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  cursor: pointer;
}

.term__control select option {
  color: var(--ot-text);
}

.term__control i {
  position: absolute;
  inset-inline-end: 12px;
  font-size: 11px;
  pointer-events: none;
}

/* ---- Tabs ---------------------------------------------------------------- */

.tabs {
  display: flex;
  flex-wrap: wrap;
  gap: 7px;
  padding: 7px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-xs);
}

.tab {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  padding: 8px 14px;
  border: none;
  border-radius: var(--ot-r-md);
  background: none;
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 800;
  color: var(--ot-text-muted);
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease);
  animation: tab-in 460ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--i) * 45ms);
}

@keyframes tab-in {
  from {
    opacity: 0;
    transform: translateY(6px);
  }
}

.tab:hover {
  background: var(--ot-surface-3);
  color: var(--ot-text);
}

.tab:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.tab.is-active {
  background: linear-gradient(135deg, var(--ot-brand-500), var(--ot-brand-700));
  color: #fff;
  box-shadow: var(--ot-shadow-glow-soft);
}

.tab i {
  font-size: 13px;
}

/* ---- The reading --------------------------------------------------------- */

.stage {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
}

.skel {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 10px;
}

.skel__row {
  height: 58px;
  border-radius: var(--ot-r-md);
  background: linear-gradient(
    90deg,
    var(--ot-surface-3) 0%,
    var(--ot-surface-2) 50%,
    var(--ot-surface-3) 100%
  );
  background-size: 200% 100%;
  animation: shimmer 1.5s linear infinite;
  animation-delay: calc(var(--i) * 90ms);
}

@keyframes shimmer {
  to {
    background-position: -200% 0;
  }
}

.note {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  justify-items: center;
  gap: 8px;
  padding: 52px 22px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface);
  text-align: center;
}

.note.is-bad {
  border-color: color-mix(in srgb, var(--ot-danger) 30%, transparent);
  background: color-mix(in srgb, var(--ot-danger) 4%, var(--ot-surface));
}

.note__icon {
  display: grid;
  place-items: center;
  width: 48px;
  height: 48px;
  border-radius: 50%;
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
  font-size: 20px;
}

.note__title {
  margin: 0;
  font-size: var(--ot-t-md);
  font-weight: 800;
  color: var(--ot-text);
}

.note__text {
  margin: 0 0 6px;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
  max-width: 52ch;
}

@media (max-width: 720px) {
  .mrh__body {
    align-items: flex-start;
  }

  .mrh__actions {
    width: 100%;
  }

  .term,
  .term__control select {
    width: 100%;
  }
}

@media (prefers-reduced-motion: reduce) {
  .mrh__orb,
  .tab,
  .skel__row {
    animation: none;
  }
}
</style>
