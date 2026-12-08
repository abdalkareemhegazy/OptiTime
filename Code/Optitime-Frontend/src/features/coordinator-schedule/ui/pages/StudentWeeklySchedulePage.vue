<template>
  <AppShell :page-title="t('routes.studentWeeklySchedule')">
    <div class="sw">
      <!-- Hero -->
      <header class="sh">
        <div class="sh__cover" aria-hidden="true">
          <span class="sh__orb sh__orb--a"></span>
          <span class="sh__orb sh__orb--b"></span>
          <span class="sh__grid"></span>
        </div>

        <div class="sh__body">
          <!-- The week standing up: one column per taught day -->
          <div class="sh__rig" aria-hidden="true">
            <div class="sh__rig-inner">
              <span
                v-for="(bar, index) in rigBars"
                :key="index"
                class="sh__bar"
                :style="{ '--h': bar, '--i': index }"
              ></span>
            </div>
          </div>

          <div class="sh__text">
            <span class="sh__eyebrow">
              <i class="bi bi-calendar3-week" aria-hidden="true"></i>
              {{ t(`${KEY}.hero.eyebrow`) }}
              <span aria-hidden="true">·</span>
              {{ semester?.name || t(`${KEY}.hero.noSemester`) }}
            </span>
            <h1 class="sh__title">{{ t(`${KEY}.title`) }}</h1>
            <p class="sh__subtitle">{{ t(`${KEY}.subtitle`) }}</p>

            <div v-if="term" class="sh__term">
              <span class="sh__phase" :class="`sh__phase--${term.phase}`">
                {{ t(`${KEY}.hero.phase.${term.phase}`) }}
              </span>
              <template v-if="term.progress !== null">
                <span class="sh__meter">
                  <span class="sh__meter-fill" :style="{ '--p': `${term.progress}%` }"></span>
                </span>
                <span class="sh__weeks">
                  {{
                    t(`${KEY}.hero.termProgress`, { done: term.doneWeeks, total: term.totalWeeks })
                  }}
                </span>
              </template>
            </div>
          </div>

          <div class="sh__actions">
            <AppActionButton
              v-if="can.export.value"
              icon="bi bi-file-earmark-arrow-down"
              :disabled="view !== 'week'"
              :loading="exporting"
              variant="ghost"
              @click="handleExport"
            >
              {{ t(`${KEY}.actions.exportPdf`) }}
            </AppActionButton>
          </div>
        </div>

        <dl class="sh__stats">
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
            <dd class="stat__value">
              <AppCountUp :delay="index * 80" :value="stat.value" />
              <small v-if="stat.note">{{ stat.note }}</small>
            </dd>
          </div>
        </dl>
      </header>

      <!-- What is happening now, or next -->
      <transition name="swap">
        <section v-if="view === 'week' && (week.current || week.next)" class="next">
          <span class="next__flag" :class="{ 'is-live': Boolean(week.current) }">
            <i
              :class="week.current ? 'bi bi-broadcast' : 'bi bi-arrow-right-circle'"
              aria-hidden="true"
            ></i>
            {{ week.current ? t(`${KEY}.next.now`) : t(`${KEY}.next.title`) }}
          </span>
          <button type="button" class="next__card" @click="openDetails(week.current ?? week.next)">
            <span class="next__code">{{ upNext.course_code || upNext.course_name }}</span>
            <span class="next__name">{{ upNext.course_name }}</span>
            <span class="next__meta">
              <span>
                <i class="bi bi-clock" aria-hidden="true"></i>
                <!-- Isolated: a time range is read left to right in both languages. -->
                <span dir="ltr">{{
                  t(`${KEY}.next.at`, { start: upNext.start, end: upNext.end })
                }}</span>
              </span>
              <span v-if="upNext.room_name">
                <i class="bi bi-geo-alt" aria-hidden="true"></i>
                {{ upNext.room_name }}
              </span>
              <span v-if="upNext.instructor_name">
                <i class="bi bi-person" aria-hidden="true"></i>
                {{ upNext.instructor_name }}
              </span>
            </span>
          </button>
          <span class="next__when">{{ whenLabel }}</span>
        </section>
      </transition>

      <transition name="swap" mode="out-in">
        <section v-if="view === 'forbidden'" key="forbidden" class="sempty">
          <span class="sempty__icon"><i class="bi bi-lock" aria-hidden="true"></i></span>
          <h2 class="sempty__title">{{ t(`${KEY}.empty.forbiddenTitle`) }}</h2>
          <p class="sempty__text">{{ t(`${KEY}.empty.forbiddenText`) }}</p>
        </section>

        <div v-else-if="view === 'loading'" key="loading" class="skel-stack" aria-busy="true">
          <div v-for="n in 2" :key="n" class="skel" :style="{ '--i': n }"></div>
        </div>

        <section v-else-if="view === 'error'" key="error" class="sempty">
          <span class="sempty__icon"><i class="bi bi-wifi-off" aria-hidden="true"></i></span>
          <h2 class="sempty__title">{{ t(`${KEY}.empty.errorTitle`) }}</h2>
          <p class="sempty__text">{{ t(`${KEY}.empty.errorText`) }}</p>
          <AppActionButton icon="bi bi-arrow-clockwise" @click="retry">
            {{ t(`${KEY}.actions.retry`) }}
          </AppActionButton>
        </section>

        <section v-else-if="view === 'no-semester'" key="no-semester" class="sempty">
          <span class="sempty__icon"><i class="bi bi-calendar-x" aria-hidden="true"></i></span>
          <h2 class="sempty__title">{{ t(`${KEY}.empty.noSemesterTitle`) }}</h2>
          <p class="sempty__text">{{ t(`${KEY}.empty.noSemesterText`) }}</p>
        </section>

        <section v-else-if="view === 'not-published'" key="not-published" class="sempty">
          <span class="sempty__icon"><i class="bi bi-hourglass-split" aria-hidden="true"></i></span>
          <h2 class="sempty__title">{{ t(`${KEY}.empty.notPublishedTitle`) }}</h2>
          <p class="sempty__text">{{ t(`${KEY}.empty.notPublishedText`) }}</p>
        </section>

        <section v-else-if="view === 'no-lectures'" key="no-lectures" class="sempty">
          <span class="sempty__icon"><i class="bi bi-journal-x" aria-hidden="true"></i></span>
          <h2 class="sempty__title">{{ t(`${KEY}.empty.noLecturesTitle`) }}</h2>
          <p class="sempty__text">{{ t(`${KEY}.empty.noLecturesText`) }}</p>
        </section>

        <section v-else-if="view === 'no-week'" key="no-week" class="sempty">
          <span class="sempty__icon"><i class="bi bi-grid-3x3" aria-hidden="true"></i></span>
          <h2 class="sempty__title">{{ t(`${KEY}.empty.noWeekTitle`) }}</h2>
          <p class="sempty__text">{{ t(`${KEY}.empty.noWeekText`) }}</p>
        </section>

        <div v-else key="week" class="panel">
          <header class="panel__head">
            <div>
              <h2 class="panel__title">{{ t(`${KEY}.sections.board`) }}</h2>
              <p class="panel__hint">{{ t(`${KEY}.sections.boardHint`) }}</p>
            </div>
          </header>

          <!-- Lectures the grid has nowhere to draw, named rather than dropped -->
          <p v-if="placement.unplaced.length" class="issue">
            <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
            <span>
              <strong>{{
                t(`${KEY}.unplaced.title`, { count: placement.unplaced.length })
              }}</strong>
              {{ t(`${KEY}.unplaced.text`) }}
              <span class="issue__list" dir="ltr">{{ unplacedSummary }}</span>
            </span>
          </p>

          <ScheduleTable
            :current-id="week.current?.id ?? ''"
            :days="days"
            :lab-ids="labIds"
            :lab-label="t('pages.coordinatorWeeklySchedule.board.lab')"
            :now-label="t(`${KEY}.timetable.now`)"
            personal
            :selected-id="selectedLecture?.id ?? ''"
            :sessions="placement.shown"
            :show-instructor="true"
            :today="week.today"
            :today-label="t(`${KEY}.timetable.today`)"
            @select="openDetails"
          />
        </div>
      </transition>
    </div>

    <LectureDetailsDialog
      :day-label="dayLabel(selectedLecture?.day)"
      :is-current="Boolean(selectedLecture) && selectedLecture.id === week.current?.id"
      :lecture="selectedLecture"
      :open="detailsOpen"
      :semester="semester"
      :show-students="false"
      @close="detailsOpen = false"
    />
  </AppShell>
</template>

<script setup>
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import AppActionButton from '@/components/common/AppActionButton.vue'
import AppCountUp from '@/components/common/AppCountUp.vue'
import AppShell from '@/components/layout/AppShell.vue'
import { useStudentWeeklySchedulePage } from '@/features/coordinator-schedule/model/composables/useStudentWeeklySchedulePage'
import LectureDetailsDialog from '@/features/coordinator-schedule/ui/components/LectureDetailsDialog.vue'
import ScheduleTable from '@/features/coordinator-schedule/ui/components/ScheduleTable.vue'

const KEY = 'pages.studentWeeklySchedule'

const { t } = useI18n()
const toast = useToast()

const {
  exporting,
  view,
  semester,
  term,
  days,
  week,
  load,
  instructors,
  placement,
  can,
  exportPdf,
  retry,
} = useStudentWeeklySchedulePage()

const detailsOpen = ref(false)
const selectedLecture = ref(null)

const upNext = computed(() => week.value.current ?? week.value.next ?? {})

const whenLabel = computed(() => {
  if (week.value.current) return t(`${KEY}.next.today`)
  if (!week.value.next) return ''
  return week.value.nextIsToday
    ? t(`${KEY}.next.today`)
    : t(`${KEY}.next.later`, { day: dayLabel(week.value.next.day) })
})

/** One standing column per taught day, tallest where the week is busiest. */
const rigBars = computed(() => {
  const counts = days.value.map(
    (day) => week.value.perDay.find((row) => row.day === day.value)?.count ?? 0,
  )
  const top = Math.max(1, ...counts)
  return (counts.length ? counts : [0, 0, 0, 0, 0]).map((count) =>
    Math.max(0.18, count / top).toFixed(2),
  )
})

const unplacedSummary = computed(() =>
  placement.value.unplaced
    .slice(0, 3)
    .map(
      (session) => `${session.course_code || session.course_name} ${session.start}–${session.end}`,
    )
    .join(' · '),
)

const statCells = computed(() => [
  {
    key: 'lectures',
    icon: 'bi bi-journal-text',
    label: t(`${KEY}.stats.lectures`),
    value: load.value.lectures,
    note: t(`${KEY}.stats.lecturesNote`, { days: week.value.perDay.length }),
  },
  {
    key: 'hours',
    icon: 'bi bi-clock-history',
    label: t(`${KEY}.stats.hours`),
    value: load.value.hours,
    note: t(`${KEY}.stats.hoursNote`),
  },
  {
    key: 'courses',
    icon: 'bi bi-journal-bookmark',
    label: t(`${KEY}.stats.courses`),
    value: load.value.courses,
    note: t(`${KEY}.stats.coursesNote`),
  },
  {
    key: 'instructors',
    icon: 'bi bi-person-video3',
    label: t(`${KEY}.stats.instructors`),
    value: instructors.value,
    note: t(`${KEY}.stats.instructorsNote`),
  },
])

/** Practicals, so the table can mark them the way the coordinator's does. */
const labIds = computed(
  () =>
    new Set(
      placement.value.shown
        .filter((session) => `${session.section_type || ''}` === 'lab')
        .map((session) => session.id),
    ),
)

function dayLabel(day) {
  if (!day) return '-'
  return days.value.find((item) => item.value === day)?.label ?? t(`common.days.${day}`)
}

function openDetails(session) {
  if (!session?.id) return
  selectedLecture.value = session
  detailsOpen.value = true
}

async function handleExport() {
  if (!(await exportPdf())) toast.error(t(`${KEY}.errors.pdfFailed`))
}
</script>

<style scoped>
.sw {
  display: grid;
  /* An implicit auto column would size to the widest child and never shrink. */
  grid-template-columns: minmax(0, 1fr);
  gap: 16px;
  padding-bottom: 40px;
}

/* ---- Hero ---------------------------------------------------------------- */

.sh {
  position: relative;
  overflow: hidden;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: linear-gradient(135deg, #ecfeff, #cffafe 55%, #a5f3fc);
  box-shadow: var(--ot-shadow-sm);
}

.sh__cover {
  position: absolute;
  inset: 0;
  pointer-events: none;
}

.sh__orb {
  position: absolute;
  border-radius: 50%;
  filter: blur(10px);
}

.sh__orb--a {
  inset-block-start: -130px;
  inset-inline-end: -40px;
  width: 300px;
  height: 300px;
  background: radial-gradient(circle at 35% 35%, rgba(8, 145, 178, 0.2), transparent 70%);
  animation: drift 16s var(--ot-ease) infinite;
}

.sh__orb--b {
  inset-block-end: -150px;
  inset-inline-start: 18%;
  width: 260px;
  height: 260px;
  background: radial-gradient(circle at 60% 40%, rgba(90, 67, 240, 0.14), transparent 70%);
  animation: drift 21s var(--ot-ease) infinite reverse;
}

@keyframes drift {
  50% {
    transform: translate3d(-22px, 16px, 0) scale(1.08);
  }
}

.sh__grid {
  position: absolute;
  inset: 0;
  background-image:
    linear-gradient(color-mix(in srgb, #0e7490 8%, transparent) 1px, transparent 1px),
    linear-gradient(90deg, color-mix(in srgb, #0e7490 8%, transparent) 1px, transparent 1px);
  background-size: 30px 30px;
  mask-image: radial-gradient(circle at 88% 6%, #000, transparent 74%);
}

.sh__body {
  position: relative;
  display: flex;
  align-items: center;
  gap: 20px;
  padding: 22px 26px;
}

/* ---- The week standing in depth ------------------------------------------ */

.sh__rig {
  flex: none;
  width: 96px;
  height: 82px;
  perspective: 640px;
}

.sh__rig-inner {
  display: flex;
  align-items: flex-end;
  justify-content: center;
  gap: 6px;
  width: 100%;
  height: 100%;
  transform-style: preserve-3d;
  transform: rotateX(46deg) rotateZ(-30deg);
  animation: rig-in 900ms var(--ot-ease-out) backwards;
}

@keyframes rig-in {
  from {
    opacity: 0;
    transform: rotateX(46deg) rotateZ(-30deg) translateZ(-34px);
  }
}

.sh__bar {
  width: 12px;
  height: calc(18px + var(--h) * 54px);
  border-radius: 4px;
  background: linear-gradient(160deg, #67e8f9, #0891b2);
  box-shadow: 0 10px 18px rgba(14, 116, 144, 0.24);
  animation: bar-in 620ms var(--ot-ease-spring) backwards;
  animation-delay: calc(var(--i) * 70ms + 160ms);
}

@keyframes bar-in {
  from {
    height: 8px;
    opacity: 0;
  }
}

.sh__text {
  flex: 1;
  min-width: 0;
}

.sh__eyebrow {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  font-size: 0.68rem;
  font-weight: 800;
  letter-spacing: 0.08em;
  text-transform: uppercase;
  color: #0e7490;
}

.sh__title {
  margin: 4px 0 0;
  font-size: var(--ot-t-xl);
  font-weight: 900;
  letter-spacing: -0.01em;
  color: #083344;
}

.sh__subtitle {
  margin: 5px 0 0;
  max-width: 64ch;
  font-size: var(--ot-t-sm);
  color: #0e7490;
  line-height: 1.6;
}

.sh__term {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 9px;
  margin-top: 11px;
}

.sh__phase {
  padding: 3px 11px;
  border-radius: var(--ot-r-pill);
  font-size: var(--ot-t-xs);
  font-weight: 800;
}

.sh__phase--active {
  background: color-mix(in srgb, var(--ot-emerald) 22%, transparent);
  color: #047857;
}

.sh__phase--upcoming {
  background: color-mix(in srgb, var(--ot-brand-500) 18%, transparent);
  color: var(--ot-brand-700);
}

.sh__phase--ended {
  background: color-mix(in srgb, var(--ot-text-faint) 22%, transparent);
  color: var(--ot-text-muted);
}

.sh__meter {
  position: relative;
  flex: 1 1 120px;
  max-width: 220px;
  height: 6px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, #0e7490 14%, transparent);
  overflow: hidden;
}

.sh__meter-fill {
  position: absolute;
  inset-block: 0;
  inset-inline-start: 0;
  width: var(--p);
  border-radius: var(--ot-r-pill);
  background: linear-gradient(90deg, #0891b2, var(--ot-brand-500));
  animation: fill-in 900ms var(--ot-ease-out) both;
}

@keyframes fill-in {
  from {
    width: 0;
  }
}

.sh__weeks {
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: #0e7490;
}

.sh__actions {
  flex: none;
}

/* ---- Stats --------------------------------------------------------------- */

.sh__stats {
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
  background: color-mix(in srgb, #ecfeff 84%, transparent);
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

.stat__value small {
  font-size: 0.64rem;
  font-weight: 700;
  color: #0e7490;
  opacity: 0.85;
}

/* ---- Now / next ---------------------------------------------------------- */

.next {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 12px;
  padding: 12px 18px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-sm);
}

.next__flag {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  flex: none;
  padding: 5px 12px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  font-size: var(--ot-t-xs);
  font-weight: 800;
  color: var(--ot-text-muted);
}

.next__flag.is-live {
  background: color-mix(in srgb, var(--ot-danger) 12%, transparent);
  color: #be123c;
}

.next__flag.is-live i {
  animation: pulse 1.6s var(--ot-ease) infinite;
}

@keyframes pulse {
  50% {
    opacity: 0.35;
  }
}

.next__card {
  flex: 1;
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 4px 12px;
  min-width: 0;
  padding: 0;
  border: none;
  background: none;
  font: inherit;
  text-align: start;
  cursor: pointer;
}

.next__code {
  font-size: var(--ot-t-md);
  font-weight: 800;
  color: var(--ot-text);
}

.next__name {
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.next__meta {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 14px;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.next__meta i {
  margin-inline-end: 3px;
}

.next__when {
  flex: none;
  font-size: var(--ot-t-xs);
  font-weight: 800;
  color: #0e7490;
}

/* ---- The week ------------------------------------------------------------ */

.panel {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 14px;
  padding: 18px 20px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-sm);
}

.panel__head {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-start;
  justify-content: space-between;
  gap: 10px 16px;
}

.panel__title {
  margin: 0;
  font-size: var(--ot-t-md);
  font-weight: 800;
  color: var(--ot-text);
}

.panel__hint {
  margin: 3px 0 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
  line-height: 1.55;
}

.issue {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  margin: 0;
  padding: 9px 13px;
  border: 1px solid color-mix(in srgb, var(--ot-amber) 30%, transparent);
  border-radius: var(--ot-r-md);
  background: color-mix(in srgb, var(--ot-amber) 8%, var(--ot-surface));
  font-size: var(--ot-t-xs);
  color: #92400e;
  line-height: 1.55;
}

.issue i {
  flex: none;
  margin-top: 2px;
  font-size: 12px;
}

.issue strong {
  margin-inline-end: 5px;
}

.issue__list {
  display: block;
  margin-top: 3px;
  font-variant-numeric: tabular-nums;
  opacity: 0.85;
}

/* ---- Loading, empty, error ----------------------------------------------- */

.skel-stack {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 16px;
}

.skel {
  height: 148px;
  border-radius: var(--ot-r-xl);
  background: linear-gradient(
    90deg,
    var(--ot-surface-3) 25%,
    color-mix(in srgb, var(--ot-surface-3) 55%, #fff) 37%,
    var(--ot-surface-3) 63%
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

.sempty {
  display: grid;
  justify-items: center;
  gap: 9px;
  padding: 54px 24px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: var(--ot-surface);
  text-align: center;
}

.sempty__icon {
  display: grid;
  place-items: center;
  width: 54px;
  height: 54px;
  border-radius: 50%;
  background: var(--ot-surface-3);
  color: var(--ot-text-faint);
  font-size: 21px;
}

.sempty__title {
  margin: 4px 0 0;
  font-size: var(--ot-t-md);
  font-weight: 800;
  color: var(--ot-text);
}

.sempty__text {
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

@media (max-width: 900px) {
  .sh__body {
    flex-wrap: wrap;
  }

  .sh__stats {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

@media (max-width: 560px) {
  .sh__body {
    padding: 18px;
  }

  .sh__rig {
    display: none;
  }

  .sh__actions {
    width: 100%;
  }

  .stat {
    padding: 11px 14px;
  }

  .panel {
    padding: 16px 14px;
  }

  .next__when {
    width: 100%;
  }
}

@media (prefers-reduced-motion: reduce) {
  .sh__orb,
  .sh__rig-inner,
  .sh__bar,
  .sh__meter-fill,
  .skel,
  .next__flag.is-live i {
    animation: none;
  }
}
</style>
