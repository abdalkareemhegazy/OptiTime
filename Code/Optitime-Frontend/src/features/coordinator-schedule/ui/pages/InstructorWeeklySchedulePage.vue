<template>
  <AppShell :page-title="t('routes.instructorWeeklySchedule')">
    <div class="iw">
      <!-- Hero -->
      <header class="wh">
        <div class="wh__cover" aria-hidden="true">
          <span class="wh__orb wh__orb--a"></span>
          <span class="wh__orb wh__orb--b"></span>
          <span class="wh__grid"></span>
        </div>

        <div class="wh__body">
          <!-- The week standing up: one column per taught day -->
          <div class="wh__rig" aria-hidden="true">
            <div class="wh__rig-inner">
              <span
                v-for="(bar, index) in rigBars"
                :key="index"
                class="wh__bar"
                :style="{ '--h': bar, '--i': index }"
              ></span>
            </div>
          </div>

          <div class="wh__text">
            <span class="wh__eyebrow">
              <i class="bi bi-calendar3-week" aria-hidden="true"></i>
              {{ t(`${KEY}.hero.eyebrow`) }}
              <span aria-hidden="true">·</span>
              {{ semester?.name || t(`${KEY}.hero.noSemester`) }}
            </span>
            <h1 class="wh__title">{{ t(`${KEY}.title`) }}</h1>
            <p class="wh__subtitle">{{ t(`${KEY}.subtitle`) }}</p>

            <div v-if="term" class="wh__term">
              <span class="wh__phase" :class="`wh__phase--${term.phase}`">
                {{ t(`${KEY}.hero.phase.${term.phase}`) }}
              </span>
              <template v-if="term.progress !== null">
                <span class="wh__meter">
                  <span class="wh__meter-fill" :style="{ '--p': `${term.progress}%` }"></span>
                </span>
                <span class="wh__weeks">
                  {{
                    t(`${KEY}.hero.termProgress`, { done: term.doneWeeks, total: term.totalWeeks })
                  }}
                </span>
              </template>
            </div>
          </div>

          <div class="wh__actions">
            <AppActionButton
              v-if="can.export.value"
              icon="bi bi-file-earmark-arrow-down"
              :disabled="view !== 'week' && view !== 'no-lectures'"
              :loading="exporting"
              variant="ghost"
              @click="handleExport"
            >
              {{ t(`${KEY}.actions.exportPdf`) }}
            </AppActionButton>
          </div>
        </div>

        <dl class="wh__stats">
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
              <span v-if="upNext.section_name">
                <i class="bi bi-diagram-3" aria-hidden="true"></i>
                {{ upNext.section_name }}
              </span>
            </span>
          </button>
          <span class="next__when">{{ whenLabel }}</span>
        </section>
      </transition>

      <transition name="swap" mode="out-in">
        <section v-if="view === 'forbidden'" key="forbidden" class="wempty">
          <span class="wempty__icon"><i class="bi bi-lock" aria-hidden="true"></i></span>
          <h2 class="wempty__title">{{ t(`${KEY}.empty.forbiddenTitle`) }}</h2>
          <p class="wempty__text">{{ t(`${KEY}.empty.forbiddenText`) }}</p>
        </section>

        <div v-else-if="view === 'loading'" key="loading" class="skel-stack" aria-busy="true">
          <div v-for="n in 2" :key="n" class="skel" :style="{ '--i': n }"></div>
        </div>

        <section v-else-if="view === 'error'" key="error" class="wempty">
          <span class="wempty__icon"><i class="bi bi-wifi-off" aria-hidden="true"></i></span>
          <h2 class="wempty__title">{{ t(`${KEY}.empty.errorTitle`) }}</h2>
          <p class="wempty__text">{{ t(`${KEY}.empty.errorText`) }}</p>
          <AppActionButton icon="bi bi-arrow-clockwise" @click="retry">
            {{ t(`${KEY}.actions.retry`) }}
          </AppActionButton>
        </section>

        <section v-else-if="view === 'no-semester'" key="no-semester" class="wempty">
          <span class="wempty__icon"><i class="bi bi-calendar-x" aria-hidden="true"></i></span>
          <h2 class="wempty__title">{{ t(`${KEY}.empty.noSemesterTitle`) }}</h2>
          <p class="wempty__text">{{ t(`${KEY}.empty.noSemesterText`) }}</p>
        </section>

        <section v-else-if="view === 'not-published'" key="not-published" class="wempty">
          <span class="wempty__icon"><i class="bi bi-hourglass-split" aria-hidden="true"></i></span>
          <h2 class="wempty__title">{{ t(`${KEY}.empty.notPublishedTitle`) }}</h2>
          <p class="wempty__text">{{ t(`${KEY}.empty.notPublishedText`) }}</p>
        </section>

        <section v-else-if="view === 'no-lectures'" key="no-lectures" class="wempty">
          <span class="wempty__icon"><i class="bi bi-cup-hot" aria-hidden="true"></i></span>
          <h2 class="wempty__title">{{ t(`${KEY}.empty.noLecturesTitle`) }}</h2>
          <p class="wempty__text">{{ t(`${KEY}.empty.noLecturesText`) }}</p>
        </section>

        <section v-else-if="view === 'no-week'" key="no-week" class="wempty">
          <span class="wempty__icon"><i class="bi bi-grid-3x3" aria-hidden="true"></i></span>
          <h2 class="wempty__title">{{ t(`${KEY}.empty.noWeekTitle`) }}</h2>
          <p class="wempty__text">{{ t(`${KEY}.empty.noWeekText`) }}</p>
        </section>

        <div v-else key="week" class="panel">
          <header class="panel__head">
            <div>
              <h2 class="panel__title">{{ t(`${KEY}.sections.board`) }}</h2>
              <p class="panel__hint">{{ t(`${KEY}.sections.boardHint`) }}</p>
            </div>
            <span v-if="load.range" class="verdict" :class="`verdict--${verdict}`">
              <i :class="VERDICT_ICONS[verdict]" aria-hidden="true"></i>
              {{
                t(`${KEY}.load.${verdict}`, {
                  hours: load.hours,
                  min: load.range.min,
                  max: load.range.max,
                })
              }}
            </span>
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
            :show-instructor="false"
            :today="week.today"
            :today-label="t(`${KEY}.timetable.today`)"
            @select="openDetails"
          />
        </div>
      </transition>
    </div>

    <LectureDetailsDialog
      :can-request-apology="can.request.value"
      :can-request-makeup="can.request.value"
      :day-label="dayLabel(selectedLecture?.day)"
      :is-current="Boolean(selectedLecture) && selectedLecture.id === week.current?.id"
      :lecture="selectedLecture"
      :open="detailsOpen"
      :requests="requestsFor(selectedLecture?.id)"
      :semester="semester"
      :show-instructor="false"
      :students="selectedStudents"
      @close="detailsOpen = false"
      @request-apology="openApology"
      @request-makeup="openMakeup"
    />

    <LectureApologyRequestDialog
      :busy="submitting"
      :lecture="selectedLecture"
      :lecture-day-label="dayLabel(selectedLecture?.day)"
      :open="apologyOpen"
      :semester="semester"
      @close="apologyOpen = false"
      @submit="submitApology"
    />

    <MakeupLectureRequestDialog
      :busy="submitting"
      :day-windows="dayWindows"
      :days="days"
      :initial-date="makeupDate"
      :lecture="selectedLecture"
      :lecture-day-label="dayLabel(selectedLecture?.day)"
      :open="makeupOpen"
      :own-sessions="sessions"
      :semester="semester"
      :slots="slots"
      @close="makeupOpen = false"
      @submit="submitMakeup"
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
import { useInstructorWeeklySchedulePage } from '@/features/coordinator-schedule/model/composables/useInstructorWeeklySchedulePage'
import LectureApologyRequestDialog from '@/features/coordinator-schedule/ui/components/LectureApologyRequestDialog.vue'
import LectureDetailsDialog from '@/features/coordinator-schedule/ui/components/LectureDetailsDialog.vue'
import MakeupLectureRequestDialog from '@/features/coordinator-schedule/ui/components/MakeupLectureRequestDialog.vue'
import ScheduleTable from '@/features/coordinator-schedule/ui/components/ScheduleTable.vue'

const KEY = 'pages.instructorWeeklySchedule'

const VERDICT_ICONS = {
  within: 'bi bi-check2-circle',
  under: 'bi bi-arrow-down-circle',
  over: 'bi bi-exclamation-triangle-fill',
}

const { t } = useI18n()
const toast = useToast()

const {
  exporting,
  view,
  semester,
  term,
  days,
  slots,
  dayWindows,
  sessions,
  submitting,
  week,
  load,
  placement,
  can,
  exportPdf,
  submitRequest,
  getLectureStudents,
  requestsFor,
  retry,
} = useInstructorWeeklySchedulePage()

const detailsOpen = ref(false)
const apologyOpen = ref(false)
const makeupOpen = ref(false)
/** The sitting just apologised for, when the make-up follows straight on. */
const makeupDate = ref('')
const selectedLecture = ref(null)

const selectedStudents = computed(() =>
  selectedLecture.value ? getLectureStudents(selectedLecture.value) : [],
)

const upNext = computed(() => week.value.current ?? week.value.next ?? {})

const whenLabel = computed(() => {
  if (week.value.current) return t(`${KEY}.next.today`)
  if (!week.value.next) return ''
  return week.value.nextIsToday
    ? t(`${KEY}.next.today`)
    : t(`${KEY}.next.later`, { day: dayLabel(week.value.next.day) })
})

const verdict = computed(() => {
  if (load.value.over) return 'over'
  if (load.value.under) return 'under'
  return 'within'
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
    note: load.value.range
      ? t(`${KEY}.stats.hoursNote`, { min: load.value.range.min, max: load.value.range.max })
      : t(`${KEY}.stats.hoursNoRange`),
    tone: load.value.over || load.value.under ? 'warn' : '',
  },
  {
    key: 'courses',
    icon: 'bi bi-book',
    label: t(`${KEY}.stats.courses`),
    value: load.value.courses,
    note: t(`${KEY}.stats.coursesNote`),
  },
  {
    key: 'students',
    icon: 'bi bi-people',
    label: t(`${KEY}.stats.students`),
    value: load.value.students,
    note: t(`${KEY}.stats.studentsNote`),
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

function openApology(lecture) {
  if (!can.request.value) return
  selectedLecture.value = lecture ?? selectedLecture.value
  detailsOpen.value = false
  apologyOpen.value = true
}

function openMakeup(lecture, fromDate = '') {
  if (!can.request.value) return
  selectedLecture.value = lecture ?? selectedLecture.value
  makeupDate.value = fromDate
  detailsOpen.value = false
  makeupOpen.value = true
}

async function submitApology(form) {
  const { ok, message } = await submitRequest('apology', form, selectedLecture.value)
  if (!ok) {
    toast.error(message)
    return
  }
  toast.success(message)
  apologyOpen.value = false
  // Asked for in the same breath: the make-up opens on the sitting just missed.
  if (form.then_makeup) openMakeup(selectedLecture.value, form.requested_date)
}

async function submitMakeup(form) {
  const { ok, message } = await submitRequest('makeup', form, selectedLecture.value)
  if (!ok) {
    toast.error(message)
    return
  }
  toast.success(message)
  makeupOpen.value = false
}

async function handleExport() {
  if (!(await exportPdf())) toast.error(t(`${KEY}.errors.pdfFailed`))
}
</script>

<style scoped>
.iw {
  display: grid;
  /* An implicit auto column would size to the widest child and never shrink. */
  grid-template-columns: minmax(0, 1fr);
  gap: 16px;
  padding-bottom: 40px;
}

/* ---- Hero ---------------------------------------------------------------- */

.wh {
  position: relative;
  overflow: hidden;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: linear-gradient(135deg, #eef0ff, #e0e7ff 55%, #cffafe);
  box-shadow: var(--ot-shadow-sm);
}

.wh__cover {
  position: absolute;
  inset: 0;
  pointer-events: none;
}

.wh__orb {
  position: absolute;
  border-radius: 50%;
  filter: blur(10px);
}

.wh__orb--a {
  inset-block-start: -130px;
  inset-inline-end: -40px;
  width: 300px;
  height: 300px;
  background: radial-gradient(circle at 35% 35%, rgba(90, 67, 240, 0.18), transparent 70%);
  animation: wh-drift 16s var(--ot-ease) infinite;
}

.wh__orb--b {
  inset-block-end: -150px;
  inset-inline-start: 18%;
  width: 260px;
  height: 260px;
  background: radial-gradient(circle at 60% 40%, rgba(34, 211, 238, 0.18), transparent 70%);
  animation: wh-drift 21s var(--ot-ease) infinite reverse;
}

@keyframes wh-drift {
  50% {
    transform: translate3d(-22px, 16px, 0) scale(1.08);
  }
}

.wh__grid {
  position: absolute;
  inset: 0;
  background-image:
    linear-gradient(color-mix(in srgb, var(--ot-brand-700) 8%, transparent) 1px, transparent 1px),
    linear-gradient(
      90deg,
      color-mix(in srgb, var(--ot-brand-700) 8%, transparent) 1px,
      transparent 1px
    );
  background-size: 30px 30px;
  mask-image: radial-gradient(circle at 88% 6%, #000, transparent 74%);
}

.wh__body {
  position: relative;
  display: flex;
  align-items: center;
  gap: 20px;
  padding: 22px 26px;
}

/* ---- The week standing in depth ------------------------------------------ */

.wh__rig {
  flex: none;
  width: 96px;
  height: 82px;
  perspective: 640px;
}

.wh__rig-inner {
  display: flex;
  align-items: flex-end;
  justify-content: center;
  gap: 6px;
  width: 100%;
  height: 100%;
  transform-style: preserve-3d;
  transform: rotateX(46deg) rotateZ(-30deg);
  animation: wh-rig 900ms var(--ot-ease-out) backwards;
}

@keyframes wh-rig {
  from {
    opacity: 0;
    transform: rotateX(46deg) rotateZ(-30deg) translateZ(-34px);
  }
}

.wh__bar {
  width: 12px;
  height: calc(18px + var(--h) * 54px);
  border-radius: 4px;
  background: linear-gradient(160deg, var(--ot-brand-300), var(--ot-brand-600));
  box-shadow: 0 10px 18px rgba(74, 50, 207, 0.24);
  animation: wh-bar 620ms var(--ot-ease-spring) backwards;
  animation-delay: calc(var(--i) * 70ms + 160ms);
}

@keyframes wh-bar {
  from {
    height: 8px;
    opacity: 0;
  }
}

.wh__text {
  flex: 1;
  min-width: 0;
}

.wh__eyebrow {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  font-size: 0.68rem;
  font-weight: 800;
  letter-spacing: 0.08em;
  text-transform: uppercase;
  color: var(--ot-brand-700);
}

.wh__title {
  margin: 4px 0 0;
  font-size: var(--ot-t-xl);
  font-weight: 900;
  letter-spacing: -0.01em;
  color: #1e1b4b;
}

.wh__subtitle {
  margin: 5px 0 0;
  max-width: 64ch;
  font-size: var(--ot-t-sm);
  color: #4338ca;
  line-height: 1.6;
}

.wh__term {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 9px;
  margin-top: 11px;
}

.wh__phase {
  padding: 3px 11px;
  border-radius: var(--ot-r-pill);
  font-size: var(--ot-t-xs);
  font-weight: 800;
}

.wh__phase--active {
  background: color-mix(in srgb, var(--ot-emerald) 22%, transparent);
  color: #047857;
}

.wh__phase--upcoming {
  background: color-mix(in srgb, var(--ot-cyan) 22%, transparent);
  color: #0e7490;
}

.wh__phase--ended {
  background: color-mix(in srgb, var(--ot-text-faint) 22%, transparent);
  color: var(--ot-text-muted);
}

.wh__meter {
  position: relative;
  flex: 1 1 120px;
  max-width: 220px;
  height: 6px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, var(--ot-brand-700) 12%, transparent);
  overflow: hidden;
}

.wh__meter-fill {
  position: absolute;
  inset-block: 0;
  inset-inline-start: 0;
  width: var(--p);
  border-radius: var(--ot-r-pill);
  background: linear-gradient(90deg, var(--ot-brand-500), var(--ot-cyan));
  animation: wh-fill 900ms var(--ot-ease-out) both;
}

@keyframes wh-fill {
  from {
    width: 0;
  }
}

.wh__weeks {
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: #4338ca;
}

.wh__actions {
  flex: none;
}

/* ---- Stats --------------------------------------------------------------- */

.wh__stats {
  position: relative;
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 1px;
  margin: 0;
  border-top: 1px solid color-mix(in srgb, var(--ot-brand-700) 12%, transparent);
  background: color-mix(in srgb, var(--ot-brand-700) 12%, transparent);
}

.stat {
  padding: 13px 20px;
  background: color-mix(in srgb, #eef0ff 84%, transparent);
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
  color: #1e1b4b;
  font-variant-numeric: tabular-nums;
}

.stat__value--warn {
  color: #92400e;
}

.stat__value small {
  font-size: 0.64rem;
  font-weight: 700;
  color: var(--ot-brand-700);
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
  color: var(--ot-brand-700);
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

.verdict {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 4px 12px;
  border-radius: var(--ot-r-pill);
  font-size: var(--ot-t-xs);
  font-weight: 800;
}

.verdict i {
  font-size: 11px;
}

.verdict--within {
  background: color-mix(in srgb, var(--ot-emerald) 15%, transparent);
  color: #047857;
}

.verdict--under {
  background: color-mix(in srgb, var(--ot-cyan) 16%, transparent);
  color: #0e7490;
}

.verdict--over {
  background: color-mix(in srgb, var(--ot-amber) 20%, transparent);
  color: #92400e;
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

.wempty {
  display: grid;
  justify-items: center;
  gap: 9px;
  padding: 54px 24px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: var(--ot-surface);
  text-align: center;
}

.wempty__icon {
  display: grid;
  place-items: center;
  width: 54px;
  height: 54px;
  border-radius: 50%;
  background: var(--ot-surface-3);
  color: var(--ot-text-faint);
  font-size: 21px;
}

.wempty__title {
  margin: 4px 0 0;
  font-size: var(--ot-t-md);
  font-weight: 800;
  color: var(--ot-text);
}

.wempty__text {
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
  .wh__body {
    flex-wrap: wrap;
  }

  .wh__stats {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

@media (max-width: 560px) {
  .wh__body {
    padding: 18px;
  }

  .wh__rig {
    display: none;
  }

  .wh__actions {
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
  .wh__orb,
  .wh__rig-inner,
  .wh__bar,
  .wh__meter-fill,
  .skel,
  .next__flag.is-live i {
    animation: none;
  }
}
</style>
