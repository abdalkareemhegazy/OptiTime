<template>
  <div class="ut">
    <!-- Header: which week, whose, and how much of it -->
    <header class="uh">
      <div class="uh__cover" aria-hidden="true">
        <span class="uh__orb uh__orb--a"></span>
        <span class="uh__orb uh__orb--b"></span>
        <span class="uh__mesh"></span>
      </div>
      <div class="uh__body">
        <span class="uh__icon" aria-hidden="true"><i class="bi bi-calendar2-range"></i></span>
        <div class="uh__text">
          <p class="uh__eyebrow">
            {{ semester ? t(`${KEY}.semester`, { name: semesterName }) : t(`${KEY}.title`) }}
          </p>
          <h1 class="uh__title">{{ unitName || t(`${KEY}.title`) }}</h1>
          <p class="uh__subtitle">{{ t(`${KEY}.subtitle`) }}</p>
        </div>

        <label v-if="units.length" class="uh__pick">
          <span class="ot-visually-hidden">{{ t(`${KEY}.pick`) }}</span>
          <i class="bi bi-diagram-3" aria-hidden="true"></i>
          <select
            :aria-label="t(`${KEY}.pick`)"
            :value="choiceValue"
            :disabled="loading || turning"
            @change="choose($event.target.value)"
          >
            <option v-if="canSeeAll" value="all">{{ t(`${KEY}.allUnits`) }}</option>
            <optgroup v-for="faculty in units" :key="faculty.id" :label="nameOf(faculty)">
              <option v-if="faculty.whole" :value="`faculty:${faculty.id}`">
                {{ t(`${KEY}.wholeFaculty`, { name: nameOf(faculty) }) }}
              </option>
              <option
                v-for="department in faculty.departments"
                :key="department.id"
                :value="`department:${department.id}`"
              >
                {{ department.code }} · {{ nameOf(department) }}
              </option>
            </optgroup>
          </select>
          <i class="bi bi-chevron-down uh__chev" aria-hidden="true"></i>
        </label>
      </div>

      <dl class="uh__stats">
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
          <dd class="stat__value" :class="{ 'stat__value--brand': index === 0 }">
            <AppCountUp :delay="index * 70" :value="stat.value" />
          </dd>
        </div>
      </dl>
    </header>

    <p class="ut__note">
      <i class="bi bi-eye" aria-hidden="true"></i>
      {{ t(`${KEY}.readOnly`) }}
    </p>

    <transition name="swap" mode="out-in">
      <div v-if="loading" key="loading" class="ut__skel" aria-busy="true"></div>

      <section v-else-if="forbidden" key="forbidden" class="uempty">
        <span class="uempty__icon"><i class="bi bi-shield-lock" aria-hidden="true"></i></span>
        <h2 class="uempty__title">{{ t(`${KEY}.states.forbiddenTitle`) }}</h2>
        <p class="uempty__text">{{ t(`${KEY}.states.forbiddenText`) }}</p>
      </section>

      <section v-else-if="loadError" key="error" class="uempty">
        <span class="uempty__icon"><i class="bi bi-wifi-off" aria-hidden="true"></i></span>
        <h2 class="uempty__title">{{ t(`${KEY}.states.errorTitle`) }}</h2>
        <p class="uempty__text">{{ t(`${KEY}.states.errorText`) }}</p>
        <AppButton icon="bi bi-arrow-clockwise" @click="retry">
          {{ t(`${KEY}.states.retry`) }}
        </AppButton>
      </section>

      <section v-else-if="state !== 'published'" :key="state" class="uempty">
        <span class="uempty__icon uempty__icon--brand">
          <i :class="STATE_ICONS[state] || 'bi bi-calendar-x'" aria-hidden="true"></i>
        </span>
        <h2 class="uempty__title">{{ t(`${KEY}.states.${stateKey}.title`) }}</h2>
        <p class="uempty__text">{{ t(`${KEY}.states.${stateKey}.text`) }}</p>
      </section>

      <!-- The week: the explorer of its cohorts, teachers and rooms beside the
           board, which shows the whole week or the one chosen. -->
      <div v-else key="table" class="ut__work" :class="{ 'is-rail': explorerRail }">
        <StudioExplorer
          class="ut__explorer"
          :focus="focus"
          :groups="groups"
          :rail="explorerRail"
          :total="sessions.length"
          @focus="setFocus"
          @hover="hover = $event"
          @update:rail="explorerRail = $event"
        />
        <div class="ut__main">
          <UnitFocusBar
            :can-export="sessions.length > 0"
            :focus="focus"
            :groups="groups"
            :item="focusItem"
            :kind="focusKind"
            :summary="shownSummary.text"
            :unit-name="unitName"
            @export="exportOpen = true"
            @focus="setFocus"
          />
          <div class="ut__table">
            <TimetableBoard
              ref="boardRef"
              :days="days"
              :hover-ids="hoverIds"
              :lab-ids="labIds"
              :picker="false"
              :selected-id="selectedLecture?.id ?? ''"
              :sessions="placement.shown"
              :show-teacher="focusKind !== 'teachers'"
              @select="openDetails"
            />
          </div>
        </div>
      </div>
    </transition>
  </div>

  <LectureDetailsDialog
    :day-label="dayLabel(selectedLecture?.day)"
    :lecture="selectedLecture"
    :open="detailsOpen"
    :semester="semester"
    :show-students="false"
    @close="detailsOpen = false"
  />

  <ExportDialog
    :busy="exportBusy"
    :focus-label="exportFocusLabel"
    :lists="exportLists"
    :open="exportOpen"
    @close="exportOpen = false"
    @export="runExport"
  />
  <TimetablePrint :sheets="printSheets" :slots="slots" />
</template>

<script setup>
import { computed, nextTick, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppCountUp from '@/components/common/AppCountUp.vue'
import { useUnitTimetablePage } from '@/features/coordinator-schedule/model/composables/useUnitTimetablePage'
import LectureDetailsDialog from '@/features/coordinator-schedule/ui/components/LectureDetailsDialog.vue'
import UnitFocusBar from '@/features/coordinator-schedule/ui/components/UnitFocusBar.vue'
import TimetableBoard from '@/features/coordinator-schedule/ui/components/board/TimetableBoard.vue'
import ExportDialog from '@/features/coordinator-schedule/ui/studio/ExportDialog.vue'
import StudioExplorer from '@/features/coordinator-schedule/ui/studio/StudioExplorer.vue'
import TimetablePrint from '@/features/coordinator-schedule/ui/studio/TimetablePrint.vue'
import { localName } from '@/lib/names'

const KEY = 'pages.unitTimetable'
const RAIL_KEY = 'optitime.unitTimetable.rail'

const STATE_ICONS = {
  no_semester: 'bi bi-calendar-x',
  not_published: 'bi bi-hourglass-split',
  empty: 'bi bi-calendar2',
}

const { t } = useI18n()

const {
  loading,
  turning,
  loadError,
  forbidden,
  state,
  semester,
  units,
  unitName,
  totals,
  sessions,
  days,
  slots,
  placement,
  labIds,
  canSeeAll,
  choiceValue,
  nameOf,
  choose,
  retry,
  groups,
  focus,
  focusItem,
  focusKind,
  setFocus,
  hover,
  hoverIds,
  shownSummary,
  exporter,
} = useUnitTimetablePage()

const {
  open: exportOpen,
  busy: exportBusy,
  printSheets,
  focusLabel: exportFocusLabel,
  lists: exportLists,
  run: runExport,
} = exporter

/* ---- The explorer, folded to a rail or open (kept between visits) ---------------------- */

function readRail() {
  try {
    return localStorage.getItem(RAIL_KEY) === '1'
  } catch {
    return false
  }
}

const explorerRail = ref(readRail())
watch(explorerRail, (rail) => {
  try {
    localStorage.setItem(RAIL_KEY, rail ? '1' : '0')
  } catch {
    // A private window keeps it for this visit only.
  }
})

// One cohort's, teacher's or room's week reads best as its calendar: when one is
// chosen, and when the board first comes with one already chosen in the address.
const boardRef = ref(null)
watch(
  () => [focus.value, Boolean(boardRef.value)],
  async ([value, ready]) => {
    if (!value || !ready) return
    await nextTick()
    boardRef.value?.showLens?.('week')
  },
  { immediate: true },
)

const stateKey = computed(
  () =>
    ({ no_semester: 'noSemester', not_published: 'notPublished', empty: 'empty' })[state.value] ||
    'empty',
)

const semesterName = computed(() => (semester.value ? localName(semester.value) : ''))

const statCells = computed(() => [
  {
    key: 'lectures',
    icon: 'bi bi-easel2',
    label: t(`${KEY}.stats.lectures`),
    value: totals.value.lectures,
  },
  {
    key: 'courses',
    icon: 'bi bi-journal-bookmark',
    label: t(`${KEY}.stats.courses`),
    value: totals.value.courses,
  },
  {
    key: 'teachers',
    icon: 'bi bi-person-video3',
    label: t(`${KEY}.stats.teachers`),
    value: totals.value.teachers,
  },
  {
    key: 'rooms',
    icon: 'bi bi-door-open',
    label: t(`${KEY}.stats.rooms`),
    value: totals.value.rooms,
  },
  { key: 'hours', icon: 'bi bi-clock', label: t(`${KEY}.stats.hours`), value: totals.value.hours },
])

/* ---- A lecture's details --------------------------------------------------------- */

const detailsOpen = ref(false)
const selectedLecture = ref(null)

function openDetails(session) {
  selectedLecture.value = session
  detailsOpen.value = true
}

function dayLabel(day) {
  return day ? t(`common.days.${day}`) : '-'
}
</script>

<style scoped>
.ut {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: clamp(12px, 1.4vw, 18px);
  padding-bottom: 64px;
}

.uh {
  position: relative;
  border-radius: var(--ot-r-xl);
  background: var(--ot-surface);
  border: 1px solid var(--ot-border);
  box-shadow: var(--ot-shadow-sm);
  overflow: hidden;
  animation: ot-drop 700ms var(--ot-ease-out) backwards;
}

.uh__cover {
  position: absolute;
  inset: 0 0 auto;
  height: 76px;
  overflow: hidden;
  background: linear-gradient(
    118deg,
    #312e81 0%,
    #6d28d9 38%,
    var(--ot-brand-500) 66%,
    #0891b2 100%
  );
}

.uh__orb {
  position: absolute;
  border-radius: 50%;
  filter: blur(40px);
  mix-blend-mode: screen;
  opacity: 0.65;
}

.uh__orb--a {
  width: 260px;
  height: 260px;
  top: -150px;
  inset-inline-start: 18%;
  background: radial-gradient(circle, #c4b5fd 0%, transparent 66%);
  animation: drift 15s var(--ot-ease) infinite alternate;
}

.uh__orb--b {
  width: 240px;
  height: 240px;
  top: -140px;
  inset-inline-end: 12%;
  background: radial-gradient(circle, #67e8f9 0%, transparent 66%);
  animation: drift 18s var(--ot-ease) infinite alternate-reverse;
}

@keyframes drift {
  100% {
    transform: translate3d(120px, 30px, 0) scale(1.15);
  }
}

.uh__mesh {
  position: absolute;
  inset: 0;
  background-image:
    linear-gradient(rgba(255, 255, 255, 0.12) 1px, transparent 1px),
    linear-gradient(90deg, rgba(255, 255, 255, 0.12) 1px, transparent 1px);
  background-size: 22px 22px;
}

.uh__body {
  position: relative;
  display: flex;
  flex-wrap: wrap;
  align-items: flex-end;
  gap: 16px 20px;
  padding: 92px 26px 18px;
}

.uh__icon {
  display: grid;
  place-items: center;
  flex-shrink: 0;
  width: 64px;
  height: 64px;
  border-radius: 20px;
  background: linear-gradient(140deg, var(--ot-brand-400), var(--ot-brand-700));
  color: #fff;
  font-size: 26px;
  box-shadow: var(--ot-shadow-glow-soft);
  border: 3px solid var(--ot-surface);
  /* Rides the cover's lower edge; the text stays below it. */
  align-self: flex-start;
  margin-top: -52px;
}

.uh__text {
  flex: 1;
  min-width: 220px;
}

.uh__eyebrow {
  margin: 0;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  letter-spacing: var(--ot-track-wide);
  text-transform: uppercase;
  color: var(--ot-brand-700);
}

.uh__title {
  margin: 3px 0 0;
  font-size: clamp(1.25rem, 2vw, 1.6rem);
  font-weight: 700;
  letter-spacing: var(--ot-track-tight);
  color: var(--ot-text);
}

.uh__subtitle {
  margin: 4px 0 0;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
}

.uh__pick {
  position: relative;
  display: flex;
  align-items: center;
  min-width: 260px;
  height: 46px;
  border-radius: 14px;
  background: var(--ot-surface);
  border: 1px solid var(--ot-border-strong);
  box-shadow: var(--ot-shadow-xs);
}

.uh__pick:focus-within {
  border-color: var(--ot-brand-500);
  box-shadow: var(--ot-ring);
}

.uh__pick > i:first-of-type {
  width: 40px;
  text-align: center;
  color: var(--ot-text-faint);
  pointer-events: none;
}

.uh__pick select {
  flex: 1;
  min-width: 0;
  height: 100%;
  padding-inline-end: 34px;
  border: none;
  background: transparent;
  font: inherit;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text);
  appearance: none;
  outline: none;
  cursor: pointer;
}

.uh__chev {
  position: absolute;
  inset-inline-end: 14px;
  font-size: 11px;
  color: var(--ot-text-faint);
  pointer-events: none;
}

.uh__stats {
  display: grid;
  grid-template-columns: repeat(5, minmax(0, 1fr));
  margin: 0;
  border-top: 1px solid var(--ot-border-soft);
}

.stat {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 4px;
  padding: 14px 24px;
  border-inline-start: 1px solid var(--ot-border-soft);
}

.stat:first-child {
  border-inline-start: none;
}

.stat__label {
  display: flex;
  align-items: center;
  gap: 7px;
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  letter-spacing: var(--ot-track-wide);
  text-transform: uppercase;
  color: var(--ot-text-faint);
}

.stat__value {
  margin: 0;
  font-size: var(--ot-t-lg);
  font-weight: 700;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.stat__value--brand {
  background: linear-gradient(120deg, var(--ot-brand-500), var(--ot-violet));
  -webkit-background-clip: text;
  background-clip: text;
  color: transparent;
}

.ut__note {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

/* ---- The week: the explorer beside the board -------------------------------------------- */

.ut__work {
  display: grid;
  grid-template-columns: 296px minmax(0, 1fr);
  align-items: start;
  gap: 14px;
}

.ut__work.is-rail {
  grid-template-columns: 56px minmax(0, 1fr);
}

/* The explorer stays in view while the board scrolls past (the shell's own padding above). */
.ut__explorer {
  position: sticky;
  top: 0;
  max-height: calc(100dvh - 112px);
}

.ut__main {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 12px;
  min-width: 0;
}

.ut__table {
  min-width: 0;
}

/* Narrower, the bar above the board picks the part instead. */
@media (max-width: 1099px) {
  .ut__work,
  .ut__work.is-rail {
    grid-template-columns: minmax(0, 1fr);
  }

  .ut__explorer {
    display: none;
  }
}

.ut__skel {
  min-height: 420px;
  border-radius: var(--ot-r-lg);
  background: linear-gradient(
    90deg,
    var(--ot-surface-3) 0%,
    var(--ot-border) 50%,
    var(--ot-surface-3) 100%
  );
  background-size: 200% 100%;
  animation: ot-shimmer 1.3s linear infinite;
}

.uempty {
  display: grid;
  justify-items: center;
  gap: 10px;
  padding: 52px 24px;
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface);
  border: 1px solid var(--ot-border);
  text-align: center;
}

.uempty__icon {
  display: grid;
  place-items: center;
  width: 60px;
  height: 60px;
  border-radius: 20px;
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
  font-size: 25px;
}

.uempty__icon--brand {
  background: linear-gradient(140deg, var(--ot-brand-400), var(--ot-brand-700));
  color: #fff;
  box-shadow: var(--ot-shadow-glow-soft);
}

.uempty__title {
  margin: 0;
  font-size: var(--ot-t-md);
  font-weight: 600;
  color: var(--ot-text);
}

.uempty__text {
  max-width: 440px;
  margin: 0 0 6px;
  font-size: var(--ot-t-sm);
  line-height: var(--ot-lh-base);
  color: var(--ot-text-muted);
}

.swap-enter-active,
.swap-leave-active {
  transition:
    opacity var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-out);
}

.swap-enter-from {
  opacity: 0;
  transform: translateY(10px);
}

.swap-leave-to {
  opacity: 0;
  transform: translateY(-6px);
}

@media (max-width: 900px) {
  .uh__stats {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }

  .stat:nth-child(4) {
    border-inline-start: none;
  }

  .stat:nth-child(n + 4) {
    border-top: 1px solid var(--ot-border-soft);
  }

  /* A figure left alone on the last row takes the whole of it, in three columns or two. */
  .stat:last-child:nth-child(3n + 2) {
    grid-column: span 2;
  }
}

@media (max-width: 640px) {
  .uh__body {
    padding: 88px 16px 16px;
  }

  .uh__pick {
    min-width: 0;
    width: 100%;
  }

  .uh__stats {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .stat {
    padding: 12px 16px;
  }

  .stat:nth-child(odd) {
    border-inline-start: none;
  }

  .stat:nth-child(n + 3) {
    border-top: 1px solid var(--ot-border-soft);
  }
}

@media (prefers-reduced-motion: reduce) {
  .uh__orb,
  .ut__skel {
    animation: none;
  }
}
</style>
