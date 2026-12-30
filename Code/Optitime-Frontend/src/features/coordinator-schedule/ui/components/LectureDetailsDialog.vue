<template>
  <AppDialog :open="open" :title="t(`${KEY}.title`)" @close="$emit('close')">
    <div v-if="lecture" class="ld" :style="{ '--h': hue }">
      <!-- The lecture, by the name people call it -->
      <header class="ld__hero">
        <span class="ld__bar" aria-hidden="true"></span>
        <div class="ld__lead">
          <p class="ld__course">{{ lecture.course_name || lecture.course_code || '—' }}</p>
          <p class="ld__sub">
            <span v-if="lecture.course_code" class="ld__code" dir="ltr">{{
              lecture.course_code
            }}</span>
            <span v-if="lecture.section_name">{{ lecture.section_name }}</span>
          </p>
        </div>
        <div class="ld__tags">
          <span v-if="isCurrent" class="ld__now">
            <span class="ld__pulse" aria-hidden="true"></span>
            {{ t(`${KEY}.now`) }}
          </span>
          <span v-if="isLab" class="ld__tag">{{
            t('pages.coordinatorWeeklySchedule.board.lab')
          }}</span>
        </div>
      </header>

      <!-- When, where, and what comes next -->
      <dl class="ld__facts">
        <div class="fact">
          <dt><i class="bi bi-calendar3-week" aria-hidden="true"></i>{{ t(`${KEY}.when`) }}</dt>
          <dd>
            {{ dayLabel }}
            <!-- Isolated, or an Arabic reader is shown the end time first. -->
            <b dir="ltr">{{ lecture.start }} – {{ lecture.end }}</b>
            <small v-if="length">{{ length }}</small>
          </dd>
        </div>
        <div class="fact">
          <dt><i class="bi bi-door-open" aria-hidden="true"></i>{{ t(`${KEY}.room`) }}</dt>
          <dd>
            {{ lecture.room_name || '—' }}
            <small v-if="todayChange" class="ld__today" :class="`is-${todayChange.decision}`">
              {{
                todayChange.decision === 'moved'
                  ? t(`${KEY}.roomReport.todayMoved`, { room: todayChange.decision_room?.code })
                  : t(`${KEY}.roomReport.todayCancelled`)
              }}
            </small>
          </dd>
        </div>
        <div class="fact">
          <dt>
            <i class="bi bi-skip-forward" aria-hidden="true"></i>{{ t(`${KEY}.nextSitting`) }}
          </dt>
          <dd>{{ nextSitting || t(`${KEY}.noNextSitting`) }}</dd>
        </div>
        <div v-if="showInstructor" class="fact">
          <dt>
            <i class="bi bi-person-video3" aria-hidden="true"></i>{{ t(`${KEY}.instructor`) }}
          </dt>
          <dd>{{ lecture.instructor_name || '—' }}</dd>
        </div>
        <div v-else-if="showStudents" class="fact">
          <dt><i class="bi bi-people" aria-hidden="true"></i>{{ t(`${KEY}.studentsCount`) }}</dt>
          <dd>{{ students.length }}</dd>
        </div>
      </dl>

      <!-- What has already been asked about this lecture, so it is not asked twice -->
      <section v-if="requests.length" class="ld__asked">
        <h3 class="ld__heading">
          <i class="bi bi-inbox" aria-hidden="true"></i>
          {{ t(`${KEY}.requestsTitle`) }}
        </h3>
        <ul class="asked">
          <li v-for="request in requests" :key="request.id" class="asked__row">
            <span class="asked__type" :class="`is-${request.type}`">
              {{ t(`pages.instructorLectureRequests.types.${request.type}`) }}
            </span>
            <span class="asked__date">{{ sayDate(request.requested_date) }}</span>
            <span v-if="request.proposal" class="asked__time" dir="ltr">{{
              request.proposal.time
            }}</span>
            <span class="asked__status" :class="`is-${request.status}`">
              {{ t(`pages.instructorLectureRequests.statuses.${request.status}`) }}
            </span>
          </li>
        </ul>
      </section>

      <!-- Problems with its room, and what the coordinator decided -->
      <section v-if="roomReports.length" class="ld__asked">
        <h3 class="ld__heading">
          <i class="bi bi-exclamation-diamond" aria-hidden="true"></i>
          {{ t(`${KEY}.roomReportsTitle`) }}
        </h3>
        <ul class="asked">
          <li
            v-for="report in roomReports"
            :key="report.id"
            class="asked__row asked__row--report"
            :class="`is-${report.decision || 'none'}`"
          >
            <span class="asked__top">
              <span class="asked__date">{{ sayDate(report.session_date) }}</span>
              <span class="asked__what">{{ report.title }}</span>
              <span class="asked__status" :class="`is-${decisionTone(report)}`">
                {{ decisionLabel(report) }}
              </span>
            </span>
            <span v-if="decisionLine(report)" class="asked__answer">
              <i :class="decisionIcon(report)" aria-hidden="true"></i>
              {{ decisionLine(report) }}
            </span>
            <span v-if="report.decision_note" class="asked__note"
              >«{{ report.decision_note }}»</span
            >
          </li>
        </ul>
      </section>

      <!-- Resources asked for this lecture, and the answers -->
      <section v-if="resourceRequests.length" class="ld__asked">
        <h3 class="ld__heading">
          <i class="bi bi-box-seam" aria-hidden="true"></i>
          {{ t(`${KEY}.resourcesTitle`) }}
        </h3>
        <ul class="asked">
          <li
            v-for="request in resourceRequests"
            :key="request.id"
            class="asked__row asked__row--report"
            :class="`is-${request.status}`"
          >
            <span class="asked__top">
              <span class="asked__what">
                <i :class="request.what.icon" aria-hidden="true"></i>
                {{ request.what.title }}
              </span>
              <span class="asked__status" :class="`is-${resourceTone(request.status)}`">
                {{ t(`pages.resourceRequests.statuses.${request.status}`) }}
              </span>
            </span>
            <span class="asked__answer">
              <i class="bi bi-calendar3-week" aria-hidden="true"></i>
              {{ request.datesLine }}
            </span>
            <span v-if="request.givenRoom" class="asked__answer">
              <i class="bi bi-door-open-fill" aria-hidden="true"></i>
              {{ t(`${KEY}.resourceGivenRoom`, { room: request.givenRoom.code }) }}
            </span>
            <span v-if="request.units.length" class="asked__answer">
              <i class="bi bi-upc-scan" aria-hidden="true"></i>
              {{ t(`${KEY}.resourceGivenUnits`, { count: request.units.length }) }}
            </span>
          </li>
        </ul>
      </section>

      <!-- What a teacher can do about it -->
      <button
        v-if="canRequestResource"
        type="button"
        class="act act--resource"
        @click="$emit('request-resource', lecture)"
      >
        <span class="act__icon"><i class="bi bi-box-seam" aria-hidden="true"></i></span>
        <span class="act__text">
          <b>{{ t(`${KEY}.actions.requestResource`) }}</b>
          <small>{{ t(`${KEY}.actions.requestResourceHint`) }}</small>
        </span>
      </button>
      <button
        v-if="canReportRoom && lecture.room_id"
        type="button"
        class="act act--room"
        @click="$emit('report-room', lecture)"
      >
        <span class="act__icon"><i class="bi bi-exclamation-diamond" aria-hidden="true"></i></span>
        <span class="act__text">
          <b>{{ t(`${KEY}.actions.reportRoom`) }}</b>
          <small>{{ t(`${KEY}.actions.reportRoomHint`) }}</small>
        </span>
      </button>
      <div v-if="canRequestApology || canRequestMakeup" class="ld__actions">
        <button
          v-if="canRequestApology"
          type="button"
          class="act"
          @click="$emit('request-apology', lecture)"
        >
          <span class="act__icon"><i class="bi bi-calendar-x" aria-hidden="true"></i></span>
          <span class="act__text">
            <b>{{ t(`${KEY}.actions.requestApology`) }}</b>
            <small>{{ t(`${KEY}.actions.apologyHint`) }}</small>
          </span>
        </button>
        <button
          v-if="canRequestMakeup"
          type="button"
          class="act act--makeup"
          @click="$emit('request-makeup', lecture)"
        >
          <span class="act__icon"><i class="bi bi-calendar-plus" aria-hidden="true"></i></span>
          <span class="act__text">
            <b>{{ t(`${KEY}.actions.requestMakeup`) }}</b>
            <small>{{ t(`${KEY}.actions.makeupHint`) }}</small>
          </span>
        </button>
      </div>

      <!-- Who is in it -->
      <section v-if="showStudents" class="ld__students">
        <div class="ld__students-head">
          <h3 class="ld__heading">
            <i class="bi bi-people" aria-hidden="true"></i>
            {{ t(`${KEY}.studentsTitle`) }}
            <span class="ld__count">{{ students.length }}</span>
          </h3>
          <AppSearchField
            v-if="students.length > 6"
            v-model="query"
            compact
            class="ld__search"
            :placeholder="t(`${KEY}.students.searchPlaceholder`)"
          />
        </div>
        <p v-if="!students.length" class="ld__empty">{{ t(`${KEY}.students.empty`) }}</p>
        <ul v-else class="people">
          <li v-for="student in shownStudents" :key="student.id" class="person">
            <span class="person__avatar" aria-hidden="true">{{ initialsOf(student.name) }}</span>
            <span class="person__name">{{ student.name || '—' }}</span>
            <span v-if="student.university_number" class="person__number" dir="ltr">{{
              student.university_number
            }}</span>
            <span v-if="student.year_level" class="person__year">
              {{ t(`${KEY}.students.yearValue`, { year: student.year_level }) }}
            </span>
          </li>
        </ul>
        <button
          v-if="filteredStudents.length > shownStudents.length"
          type="button"
          class="ld__more"
          @click="showAll = true"
        >
          {{ t(`${KEY}.students.more`, { count: filteredStudents.length - shownStudents.length }) }}
        </button>
      </section>
    </div>
  </AppDialog>
</template>

<script setup>
/**
 * One lecture, opened from a teacher's or a student's week.
 *
 * It used to be a list of "label: value" lines with the course code first and
 * two plain buttons. It now reads the way the timetable does — the course by
 * its name, when and where, and when it next meets — and for a teacher says
 * what has already been asked about it before offering to ask again.
 */
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import AppDialog from '@/components/common/AppDialog.vue'
import AppSearchField from '@/components/common/AppSearchField.vue'
import { comingSittings } from '@/features/coordinator-schedule/lib/requestDates'
import {
  courseHue,
  durationLabel,
  initials,
} from '@/features/coordinator-schedule/lib/scheduleBoard'
import { localName } from '@/lib/names'
import { toMinutes, toYmd } from '@/lib/clock'
import { sayDate } from '@/lib/formats'

const KEY = 'pages.coordinatorWeeklySchedule.details'
const STUDENTS_SHOWN = 12

const props = defineProps({
  open: { type: Boolean, default: false },
  lecture: { type: Object, default: null },
  dayLabel: { type: String, default: '-' },
  students: { type: Array, default: () => [] },
  showStudents: { type: Boolean, default: true },
  /** Off on a teacher's own timetable, where every lecture is theirs. */
  showInstructor: { type: Boolean, default: true },
  canRequestApology: { type: Boolean, default: false },
  canRequestMakeup: { type: Boolean, default: false },
  /** { start_date, end_date } — for when the lecture next meets. */
  semester: { type: Object, default: null },
  /** The lecture is happening right now. */
  isCurrent: { type: Boolean, default: false },
  /** Requests the teacher has already made about this lecture. */
  requests: { type: Array, default: () => [] },
  /** Off unless the teacher may report a problem with the room. */
  canReportRoom: { type: Boolean, default: false },
  /** The teacher's reports on this lecture's room, the newest first. */
  roomReports: { type: Array, default: () => [] },
  /** Off unless the teacher may ask for resources. */
  canRequestResource: { type: Boolean, default: false },
  /** Resources asked for this lecture, decorated for display. */
  resourceRequests: { type: Array, default: () => [] },
})

defineEmits(['close', 'request-apology', 'request-makeup', 'report-room', 'request-resource'])

const { t } = useI18n()
const query = ref('')
const showAll = ref(false)

const hue = computed(() =>
  courseHue(props.lecture?.course_code || props.lecture?.course_id || props.lecture?.id || ''),
)

const isLab = computed(() => `${props.lecture?.section_type || ''}` === 'lab')

const length = computed(() => {
  const from = toMinutes(props.lecture?.start)
  const to = toMinutes(props.lecture?.end)
  return Number.isFinite(from) && Number.isFinite(to) && to > from
    ? durationLabel(to - from, t)
    : ''
})

/** When it next meets, from tomorrow — or today, if today is its day. */
const nextSitting = computed(() => {
  if (!props.lecture?.day) return ''
  // A sitting called off is not the next one: an approved apology, or a
  // sitting the coordinator cancelled after a problem with its room.
  const off = new Set([
    ...props.requests
      .filter((request) => request.type === 'apology' && request.status === 'approved')
      .map((request) => request.requested_date),
    ...props.roomReports
      .filter((report) => report.decision === 'cancelled')
      .map((report) => report.session_date),
  ])
  const first = comingSittings(props.lecture.day, props.semester, {
    now: new Date(Date.now() - 24 * 60 * 60 * 1000),
    limit: off.size + 1,
    weeks: props.lecture.week_pattern,
  }).find((date) => !off.has(date))
  return first ? sayDate(first) : ''
})

const filteredStudents = computed(() => {
  const value = query.value.trim().toLowerCase()
  if (!value) return props.students
  return props.students.filter((student) =>
    [student.name, student.university_number].some((field) =>
      `${field || ''}`.toLowerCase().includes(value),
    ),
  )
})

const shownStudents = computed(() =>
  showAll.value || query.value
    ? filteredStudents.value
    : filteredStudents.value.slice(0, STUDENTS_SHOWN),
)

function initialsOf(name) {
  return initials(name) || '·'
}

/* ---- A report on the room, as its teacher reads it ------------------------------- */

const ACTIVE = ['open', 'in_progress']

/** Today's sitting moved or cancelled after a problem with the room. */
const todayChange = computed(() => {
  const today = toYmd()
  return (
    props.roomReports.find(
      (report) => report.session_date === today && ['moved', 'cancelled'].includes(report.decision),
    ) ?? null
  )
})

function roomLabel(room) {
  if (!room) return ''
  return [room.code, localName(room)].filter(Boolean).join(' · ')
}

/** waiting, moved, cancelled, kept, or where the fault stands. */
function decisionLabel(report) {
  if (report.decision === 'pending') return t(`${KEY}.roomReport.pending`)
  if (report.decision) return t(`${KEY}.roomReport.${report.decision}`)
  return t(`${KEY}.roomReport.${ACTIVE.includes(report.status) ? 'inHand' : 'closed'}`)
}

function resourceTone(status) {
  if (status === 'approved' || status === 'fulfilled') return 'approved'
  if (status === 'rejected') return 'rejected'
  return status === 'pending' ? 'pending' : 'none'
}

function decisionTone(report) {
  if (report.decision === 'pending') return 'pending'
  if (report.decision === 'cancelled') return 'rejected'
  if (report.decision === 'moved' || report.decision === 'kept') return 'approved'
  return 'none'
}

function decisionIcon(report) {
  return (
    {
      moved: 'bi bi-arrow-left-right',
      cancelled: 'bi bi-x-octagon',
      kept: 'bi bi-check2-circle',
      pending: 'bi bi-hourglass-split',
    }[report.decision] || 'bi bi-tools'
  )
}

/** What to do now, in a sentence. */
function decisionLine(report) {
  switch (report.decision) {
    case 'moved':
      return t(`${KEY}.roomReport.movedLine`, { room: roomLabel(report.decision_room) })
    case 'cancelled':
      return t(`${KEY}.roomReport.cancelledLine`)
    case 'kept':
      return t(`${KEY}.roomReport.keptLine`, { room: roomLabel(report.room) })
    case 'pending':
      return t(`${KEY}.roomReport.pendingLine`)
    default:
      return ''
  }
}

watch(
  () => props.lecture?.id,
  () => {
    query.value = ''
    showAll.value = false
  },
)
</script>

<style scoped>
.ld {
  --tint: hsl(var(--h) 92% 97%);
  --edge: hsl(var(--h) 62% 86%);
  --accent: hsl(var(--h) 72% 56%);
  --ink: hsl(var(--h) 55% 24%);

  display: grid;
  gap: 16px;
}

/* ---- The lecture ------------------------------------------------------------ */

.ld__hero {
  position: relative;
  display: flex;
  align-items: flex-start;
  gap: 12px;
  padding: 14px 16px;
  padding-inline-start: 22px;
  border-radius: 16px;
  background: linear-gradient(140deg, var(--tint), hsl(var(--h) 80% 94%));
  border: 1px solid var(--edge);
  color: var(--ink);
}

.ld__bar {
  position: absolute;
  inset-block: 12px;
  inset-inline-start: 8px;
  width: 4px;
  border-radius: var(--ot-r-pill);
  background: var(--accent);
}

.ld__lead {
  flex: 1 1 auto;
  display: grid;
  gap: 4px;
  min-width: 0;
}

.ld__course {
  margin: 0;
  font-size: var(--ot-t-md);
  font-weight: 600;
  line-height: var(--ot-lh-tight);
}

.ld__sub {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 10px;
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: hsl(var(--h) 38% 36%);
}

.ld__code {
  padding: 0 7px;
  border-radius: var(--ot-r-pill);
  background: hsl(var(--h) 70% 90%);
  font-variant-numeric: tabular-nums;
}

.ld__tags {
  display: flex;
  flex-direction: column;
  align-items: flex-end;
  gap: 5px;
}

.ld__tag,
.ld__now {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 2px 9px;
  border-radius: var(--ot-r-pill);
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  white-space: nowrap;
}

.ld__tag {
  background: hsl(var(--h) 70% 88%);
  color: var(--ink);
}

.ld__now {
  background: color-mix(in srgb, var(--ot-danger) 12%, transparent);
  color: var(--ot-danger);
}

.ld__pulse {
  width: 7px;
  height: 7px;
  border-radius: 50%;
  background: var(--ot-danger);
  animation: ld-pulse 1.4s var(--ot-ease) infinite;
}

@keyframes ld-pulse {
  50% {
    box-shadow: 0 0 0 5px color-mix(in srgb, var(--ot-danger) 18%, transparent);
  }
}

/* ---- When and where --------------------------------------------------------- */

/* Two by two in the dialog; one column on a phone. */
.ld__facts {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
  gap: 8px;
  margin: 0;
}

.fact {
  display: grid;
  gap: 4px;
  padding: 10px 12px;
  border-radius: var(--ot-r-md);
  background: var(--ot-surface-2);
  border: 1px solid var(--ot-border);
}

.fact dt {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-soft);
}

.fact dd {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 4px 8px;
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text);
}

.fact dd b {
  font-variant-numeric: tabular-nums;
}

.fact dd .ld__today {
  background: color-mix(in srgb, #0891b2 14%, transparent);
  color: #0e7490;
}

.fact dd .ld__today.is-cancelled {
  background: #fff1f2;
  color: #9f1239;
}

.fact dd small {
  padding: 0 7px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, var(--ot-brand-500) 10%, transparent);
  color: var(--ot-brand-700, #4a32cf);
  font-size: var(--ot-t-2xs);
  font-weight: 600;
}

/* ---- Already asked ------------------------------------------------------------ */

.ld__heading {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text);
}

.ld__asked {
  display: grid;
  gap: 8px;
}

.asked {
  display: grid;
  gap: 6px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.asked__row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px 10px;
  padding: 8px 12px;
  border-radius: var(--ot-r-md);
  border: 1px solid var(--ot-border);
  background: var(--ot-surface);
  font-size: var(--ot-t-sm);
  font-weight: 600;
}

.asked__row--report {
  flex-direction: column;
  align-items: stretch;
  gap: 5px;
}

.asked__row--report.is-pending {
  border-color: color-mix(in srgb, var(--ot-danger) 35%, var(--ot-border));
}

.asked__top {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px 10px;
}

.asked__what {
  display: inline-flex;
  align-items: baseline;
  gap: 6px;
  flex: 1 1 auto;
  min-width: 0;
  overflow-wrap: anywhere;
}

.asked__answer {
  display: flex;
  align-items: baseline;
  gap: 6px;
  color: var(--ot-text);
  overflow-wrap: anywhere;
}

.asked__note {
  color: var(--ot-text-soft);
  font-weight: 600;
  overflow-wrap: anywhere;
}

.asked__status.is-pending {
  background: color-mix(in srgb, var(--ot-danger) 12%, transparent);
  color: #be123c;
}

.asked__type,
.asked__status {
  padding: 1px 8px;
  border-radius: var(--ot-r-pill);
  font-size: var(--ot-t-2xs);
  font-weight: 600;
}

.asked__type.is-apology {
  background: #fff1f2;
  color: #9f1239;
}

.asked__type.is-makeup {
  background: color-mix(in srgb, var(--ot-brand-500) 10%, transparent);
  color: var(--ot-brand-700, #4a32cf);
}

.asked__time {
  font-variant-numeric: tabular-nums;
  color: var(--ot-text-soft);
}

.asked__status {
  margin-inline-start: auto;
  background: var(--ot-surface-2);
  color: var(--ot-text-soft);
}

.asked__status.is-approved {
  background: color-mix(in srgb, #10b981 12%, transparent);
  color: #047857;
}

.asked__status.is-rejected {
  background: #fff1f2;
  color: #9f1239;
}

/* ---- What to do about it ------------------------------------------------------- */

.ld__actions {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
  gap: 8px;
}

.act {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 12px 14px;
  border: 1px solid var(--ot-border);
  border-radius: 14px;
  background: var(--ot-surface);
  color: var(--ot-text);
  font: inherit;
  text-align: start;
  cursor: pointer;
  transition:
    transform var(--ot-d-base) var(--ot-ease-spring),
    border-color var(--ot-d-fast) var(--ot-ease),
    box-shadow var(--ot-d-base) var(--ot-ease);
}

.act:hover {
  transform: translateY(-2px);
  border-color: #fda4af;
  box-shadow: 0 12px 22px -16px rgba(159, 18, 57, 0.5);
}

/* Asking for a resource, and reporting the room, stand on their own lines. */
.act--resource {
  width: 100%;
  border-color: color-mix(in srgb, #0d9488 40%, var(--ot-border));
  background: linear-gradient(120deg, #f0fdfa, var(--ot-surface) 70%);
}

.act--resource .act__icon {
  background: #ccfbf1;
  color: #0f766e;
}

.act--resource:hover {
  border-color: #0d9488;
  box-shadow: 0 12px 22px -16px rgba(15, 118, 110, 0.55);
}

.act--room {
  width: 100%;
  border-color: color-mix(in srgb, #f59e0b 45%, var(--ot-border));
  background: linear-gradient(120deg, #fffbeb, var(--ot-surface) 70%);
}

.act--room .act__icon {
  background: #fef3c7;
  color: #b45309;
}

.act--room:hover {
  border-color: #f59e0b;
  box-shadow: 0 12px 22px -16px rgba(180, 83, 9, 0.55);
}

.act--makeup:hover {
  border-color: var(--ot-brand-500);
  box-shadow: 0 12px 22px -16px rgba(109, 94, 252, 0.6);
}

.act:focus-visible {
  outline: 2px solid var(--ot-brand-500);
  outline-offset: 2px;
}

.act__icon {
  display: grid;
  place-items: center;
  flex: none;
  width: 38px;
  height: 38px;
  border-radius: 12px;
  background: #fff1f2;
  color: #be123c;
  font-size: 16px;
}

.act--makeup .act__icon {
  background: color-mix(in srgb, var(--ot-brand-500) 12%, transparent);
  color: var(--ot-brand-700, #4a32cf);
}

.act__text {
  display: grid;
  gap: 2px;
  min-width: 0;
}

.act__text b {
  font-size: var(--ot-t-sm);
  font-weight: 600;
}

.act__text small {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-soft);
  line-height: var(--ot-lh-snug);
}

/* ---- Who is in it ----------------------------------------------------------------- */

.ld__students {
  display: grid;
  gap: 10px;
}

.ld__students-head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
}

.ld__count {
  min-width: 22px;
  padding: 0 7px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-2);
  font-size: var(--ot-t-xs);
  text-align: center;
}

.ld__search {
  min-width: 200px;
}

.ld__empty {
  margin: 0;
  padding: 12px;
  border-radius: var(--ot-r-md);
  background: var(--ot-surface-2);
  font-size: var(--ot-t-sm);
  color: var(--ot-text-soft);
}

.people {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
  gap: 6px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.person {
  display: flex;
  align-items: center;
  gap: 8px;
  min-width: 0;
  padding: 7px 10px;
  border-radius: var(--ot-r-md);
  border: 1px solid var(--ot-border);
  background: var(--ot-surface);
  font-size: var(--ot-t-sm);
}

.person__avatar {
  display: grid;
  place-items: center;
  flex: none;
  width: 28px;
  height: 28px;
  border-radius: 50%;
  background: hsl(var(--h) 70% 90%);
  color: var(--ink);
  font-size: var(--ot-t-2xs);
  font-weight: 600;
}

.person__name {
  flex: 1 1 auto;
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  font-weight: 600;
}

.person__number,
.person__year {
  flex: none;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-soft);
  font-variant-numeric: tabular-nums;
}

.ld__more {
  justify-self: center;
  padding: 6px 14px;
  border: 1px dashed var(--ot-border-strong);
  border-radius: var(--ot-r-pill);
  background: transparent;
  color: var(--ot-text-soft);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  cursor: pointer;
}

@media (prefers-reduced-motion: reduce) {
  .ld__pulse {
    animation: none;
  }

  .act:hover {
    transform: none;
  }
}
</style>
