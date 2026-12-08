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
          <dd>{{ lecture.room_name || '—' }}</dd>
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
            <span class="asked__date">{{ sayDate(request.requested_date, locale) }}</span>
            <span v-if="request.proposal" class="asked__time" dir="ltr">{{
              request.proposal.time
            }}</span>
            <span class="asked__status" :class="`is-${request.status}`">
              {{ t(`pages.instructorLectureRequests.statuses.${request.status}`) }}
            </span>
          </li>
        </ul>
      </section>

      <!-- What a teacher can do about it -->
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
import {
  comingSittings,
  sayDate,
  clockMinutes,
} from '@/features/coordinator-schedule/lib/requestDates'
import {
  courseHue,
  durationLabel,
  initials,
} from '@/features/coordinator-schedule/lib/scheduleBoard'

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
})

defineEmits(['close', 'request-apology', 'request-makeup'])

const { t, locale } = useI18n()
const query = ref('')
const showAll = ref(false)

const hue = computed(() =>
  courseHue(props.lecture?.course_code || props.lecture?.course_id || props.lecture?.id || ''),
)

const isLab = computed(() => `${props.lecture?.section_type || ''}` === 'lab')

const length = computed(() => {
  const from = clockMinutes(props.lecture?.start)
  const to = clockMinutes(props.lecture?.end)
  return Number.isFinite(from) && Number.isFinite(to) && to > from
    ? durationLabel(to - from, t)
    : ''
})

/** When it next meets, from tomorrow — or today, if today is its day. */
const nextSitting = computed(() => {
  if (!props.lecture?.day) return ''
  const [first] = comingSittings(props.lecture.day, props.semester, {
    now: new Date(Date.now() - 24 * 60 * 60 * 1000),
    limit: 1,
  })
  return first ? sayDate(first, locale.value) : ''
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
  font-size: 1.05rem;
  font-weight: 800;
  line-height: 1.4;
}

.ld__sub {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 10px;
  margin: 0;
  font-size: 0.78rem;
  font-weight: 700;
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
  font-size: 0.66rem;
  font-weight: 800;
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
  font-size: 0.7rem;
  font-weight: 700;
  color: var(--ot-text-soft);
}

.fact dd {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 4px 8px;
  margin: 0;
  font-size: 0.86rem;
  font-weight: 800;
  color: var(--ot-text);
}

.fact dd b {
  font-variant-numeric: tabular-nums;
}

.fact dd small {
  padding: 0 7px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, var(--ot-brand-500) 10%, transparent);
  color: var(--ot-brand-700, #4a32cf);
  font-size: 0.66rem;
  font-weight: 800;
}

/* ---- Already asked ------------------------------------------------------------ */

.ld__heading {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  margin: 0;
  font-size: 0.82rem;
  font-weight: 800;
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
  font-size: 0.78rem;
  font-weight: 700;
}

.asked__type,
.asked__status {
  padding: 1px 8px;
  border-radius: var(--ot-r-pill);
  font-size: 0.66rem;
  font-weight: 800;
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
  font-size: 0.86rem;
  font-weight: 800;
}

.act__text small {
  font-size: 0.72rem;
  font-weight: 600;
  color: var(--ot-text-soft);
  line-height: 1.5;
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
  font-size: 0.7rem;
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
  font-size: 0.8rem;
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
  font-size: 0.78rem;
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
  font-size: 0.66rem;
  font-weight: 800;
}

.person__name {
  flex: 1 1 auto;
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  font-weight: 700;
}

.person__number,
.person__year {
  flex: none;
  font-size: 0.68rem;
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
  font-size: 0.76rem;
  font-weight: 700;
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
