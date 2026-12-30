<template>
  <div class="mw-page">
    <WeekHero
      :title="t(`${KEY}.title`)"
      :subtitle="t(`${KEY}.subtitle.teacher`)"
      :eyebrow="localName(semester) || t(`${KEY}.hero.noTerm`)"
      :week-number="weekNumber"
      :week-count="weekCount"
      :week="my.week.value"
      :days="my.days.value"
      :is-this-week="my.isThisWeek.value"
      :can-back="my.canBack.value"
      :can-forward="my.canForward.value"
      :loading="my.loading.value"
      :live="view === 'week' ? my.live.value : quietLive"
      :stats="stats"
      :notices="notices"
      :today="my.today.value"
      @back="my.go(-1)"
      @forward="my.go(1)"
      @today="my.goToday()"
      @open="openSitting"
    >
      <template #actions>
        <AppButton
          v-if="can.export.value"
          class="mw-pdf"
          icon="bi bi-box-arrow-up"
          variant="ghost"
          :disabled="view !== 'week'"
          :loading="exportBusy"
          @click="exportOpen = true"
        >
          {{ t(`${KEY}.export.button`) }}
        </AppButton>
      </template>
    </WeekHero>

    <transition name="mw-swap" mode="out-in">
      <div v-if="view === 'loading'" key="loading" class="mw-wait" aria-busy="true">
        <span class="mw-skel mw-wait__main"></span>
        <span class="mw-skel mw-wait__side"></span>
      </div>

      <section v-else-if="view !== 'week'" :key="view" class="mw-panel">
        <div class="mw-empty">
          <span class="mw-empty__icon"><i :class="EMPTY_ICONS[view]" aria-hidden="true"></i></span>
          <h2>{{ t(`${KEY}.empty.${view}.title`) }}</h2>
          <p>{{ t(`${KEY}.empty.${view}.teacher`) }}</p>
          <AppButton v-if="view === 'error'" icon="bi bi-arrow-clockwise" @click="retry">
            {{ t(`${KEY}.actions.retry`) }}
          </AppButton>
        </div>
      </section>

      <div v-else key="week" class="mw-layout">
        <section class="mw-main" :aria-label="t(`${KEY}.grid.label`)">
          <p v-if="my.placeInTerm.value !== 'in'" class="mw-flag">
            <i class="bi bi-info-circle" aria-hidden="true"></i
            >{{ t(`${KEY}.outside.${my.placeInTerm.value}`) }}
          </p>
          <p v-else-if="!my.fromCalendar.value" class="mw-flag">
            <i class="bi bi-calendar2-week" aria-hidden="true"></i>{{ t(`${KEY}.planOnly`) }}
          </p>
          <div class="mw-only-wide">
            <WeekCanvas
              :days="my.days.value"
              role="teacher"
              :now="my.now.value"
              :current-id="my.live.value.current?.id ?? ''"
              :highlight="highlightSet"
              @open="openSitting"
            />
          </div>
          <div class="mw-only-narrow mw-panel">
            <WeekAgenda
              :days="my.days.value"
              role="teacher"
              :now="my.now.value"
              :current-id="my.live.value.current?.id ?? ''"
              :highlight="highlightSet"
              @open="openSitting"
            />
          </div>
        </section>
        <aside class="mw-side">
          <section class="mw-panel mw-load" :class="`is-${verdict}`">
            <div class="mw-panel__head">
              <h2 class="mw-panel__title">
                <i :class="VERDICT_ICONS[verdict]" aria-hidden="true"></i
                >{{ t(`${KEY}.load.title`) }}
              </h2>
              <span class="mw-load__verdict">{{ t(`${KEY}.load.${verdict}`) }}</span>
            </div>
            <div v-if="load.range" class="mw-load__meter" aria-hidden="true">
              <span class="mw-load__band" :style="bandStyle"></span>
              <span class="mw-load__fill" :style="{ width: `${fillOf(load.hours)}%` }"></span>
            </div>
            <p class="mw-panel__hint">
              {{
                load.range
                  ? t(`${KEY}.load.range`, {
                      hours: load.hours,
                      min: load.range.min,
                      max: load.range.max,
                    })
                  : t(`${KEY}.load.noRange`, { hours: load.hours })
              }}
            </p>
          </section>
          <SubjectsPanel
            :subjects="my.subjects.value"
            role="teacher"
            :usual-hours="my.totals.value.usualHours"
            :highlight="highlight"
            :show-week="my.fromCalendar.value"
            @toggle="toggleSubject"
          />
        </aside>
      </div>
    </transition>
  </div>

  <LectureDetailsDialog
    :can-request-apology="can.request.value"
    :can-request-makeup="can.request.value"
    :day-label="dayLabel(selectedLecture?.day)"
    :is-current="
      Boolean(selectedLecture) && selectedLecture.id === my.live.value.current?.sessionId
    "
    :lecture="selectedLecture"
    :open="detailsOpen"
    :can-report-room="can.reportRoom.value"
    :can-request-resource="can.requestResource.value"
    :resource-requests="resourceRequestsFor(selectedLecture?.id)"
    :requests="requestsFor(selectedLecture?.id)"
    :room-reports="roomReportsFor(selectedLecture?.id)"
    :semester="semester"
    :show-instructor="false"
    :students="selectedStudents"
    @close="detailsOpen = false"
    @report-room="openRoomProblem"
    @request-resource="openResourceRequest"
    @request-apology="openApology"
    @request-makeup="openMakeup"
  />

  <ResourceRequestDialog
    :lectures="sessions"
    :open="resourceOpen"
    :preset-lecture="selectedLecture"
    :semester="semester"
    @close="resourceOpen = false"
    @saved="onResourceSaved"
  />

  <RoomProblemDialog
    :busy="submitting"
    :lecture="selectedLecture"
    :lecture-day-label="dayLabel(selectedLecture?.day)"
    :called-off="calledOffFor(selectedLecture?.id)"
    :open="roomProblemOpen"
    :reports="roomReportsFor(selectedLecture?.id)"
    :semester="semester"
    @close="roomProblemOpen = false"
    @submit="submitRoomProblem"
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
  <!-- The week taken out: a PDF, the printer, Excel or a calendar file; or a
       subscription that keeps a calendar up to date by itself. -->
  <ExportDialog
    :busy="exportBusy"
    :hints="{ xlsx: t(`${KEY}.export.xlsxHint`) }"
    :open="exportOpen"
    @close="exportOpen = false"
    @export="runExport"
  >
    <div v-if="canSubscribe" class="mw-sub">
      <span class="mw-sub__icon" aria-hidden="true"><i class="bi bi-arrow-repeat"></i></span>
      <span class="mw-sub__text">
        <b>{{ t(`${KEY}.export.subscribeTitle`) }}</b>
        <small>{{ t(`${KEY}.export.subscribeText`) }}</small>
      </span>
      <button type="button" class="mw-sub__btn" @click="subscribe">
        <i class="bi bi-calendar2-plus" aria-hidden="true"></i>
        {{ t(`${KEY}.export.subscribe`) }}
      </button>
    </div>
  </ExportDialog>
  <TimetablePrint :sheets="printSheets" :slots="slots" />
  <CalendarSubscribe v-if="canSubscribe" :feed="feed" :has-lectures="true" />
</template>

<script setup>
/**
 * A teacher's own week, on its dates: the lectures they give as they are held
 * this week (called off, moved, a make-up, another room), the weeks around it
 * within the term, what is on now and next, their load against the hours
 * agreed, and their subjects with the hours they actually teach in each. A
 * lecture opens its details, where an apology, a make-up, a problem with the
 * room or resources are asked for.
 */
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { useToast } from 'vue-toastification'
import AppButton from '@/components/common/AppButton.vue'
import { weekOfTerm } from '@/features/coordinator-schedule/lib/weekPattern'
import { useInstructorWeeklySchedulePage } from '@/features/coordinator-schedule/model/composables/useInstructorWeeklySchedulePage'
import { useMyWeek } from '@/features/coordinator-schedule/model/composables/useMyWeek'
import { useTimetableExport } from '@/features/coordinator-schedule/model/composables/useTimetableExport'
import ExportDialog from '@/features/coordinator-schedule/ui/studio/ExportDialog.vue'
import TimetablePrint from '@/features/coordinator-schedule/ui/studio/TimetablePrint.vue'
import CalendarSubscribe from '@/features/academic-calendar/ui/components/CalendarSubscribe.vue'
import { useCalendarFeed } from '@/features/academic-calendar/model/composables/useCalendarFeed'
import { useAuthStore } from '@/store/auth.store'
import LectureApologyRequestDialog from '@/features/coordinator-schedule/ui/components/LectureApologyRequestDialog.vue'
import LectureDetailsDialog from '@/features/coordinator-schedule/ui/components/LectureDetailsDialog.vue'
import MakeupLectureRequestDialog from '@/features/coordinator-schedule/ui/components/MakeupLectureRequestDialog.vue'
import RoomProblemDialog from '@/features/coordinator-schedule/ui/components/RoomProblemDialog.vue'
import SubjectsPanel from '@/features/coordinator-schedule/ui/components/myweek/SubjectsPanel.vue'
import WeekAgenda from '@/features/coordinator-schedule/ui/components/myweek/WeekAgenda.vue'
import WeekCanvas from '@/features/coordinator-schedule/ui/components/myweek/WeekCanvas.vue'
import WeekHero from '@/features/coordinator-schedule/ui/components/myweek/WeekHero.vue'
import ResourceRequestDialog from '@/features/resource-requests/ui/components/ResourceRequestDialog.vue'
import '@/features/coordinator-schedule/ui/styles/my-week.css'
import { localName } from '@/lib/names'
import { sayDate } from '@/lib/formats'

const KEY = 'pages.myWeek'
const EMPTY_ICONS = {
  forbidden: 'bi bi-lock',
  error: 'bi bi-wifi-off',
  'no-semester': 'bi bi-calendar-x',
  'not-published': 'bi bi-hourglass-split',
  'no-lectures': 'bi bi-journal',
  'no-week': 'bi bi-calendar2-week',
}
const VERDICT_ICONS = {
  within: 'bi bi-check2-circle',
  under: 'bi bi-arrow-down-circle',
  over: 'bi bi-exclamation-triangle-fill',
  none: 'bi bi-speedometer2',
}

const { t, locale } = useI18n()
const toast = useToast()

const {
  view,
  semester,
  days,
  slots,
  dayWindows,
  sessions,
  submitting,
  load,
  can,
  submitRequest,
  getLectureStudents,
  requestsFor,
  roomReportsFor,
  submitRoomReport,
  resourceRequestsFor,
  retry,
} = useInstructorWeeklySchedulePage()

const my = useMyWeek({
  sessions,
  semester,
  studyDays: days,
  enabled: computed(() => view.value === 'week'),
})
const quietLive = { current: null, next: null, progress: 0, wait: null }

const weekNumber = computed(() =>
  semester.value ? weekOfTerm(semester.value, my.week.value.start) : 0,
)
const weekCount = computed(() => {
  const end = semester.value?.classes_end_date || semester.value?.end_date
  return semester.value && end ? weekOfTerm(semester.value, end) : 0
})

/* ---- The load against the hours agreed (a lecture every other week counts half) ---- */

const verdict = computed(() => {
  if (!load.value.range) return 'none'
  if (load.value.over) return 'over'
  if (load.value.under) return 'under'
  return 'within'
})
const meterTop = computed(() => Math.max(load.value.range?.max ?? 0, load.value.hours) * 1.15 || 1)
function fillOf(hours) {
  return Math.min(100, (hours / meterTop.value) * 100)
}
const bandStyle = computed(() => {
  const range = load.value.range
  if (!range) return {}
  return {
    insetInlineStart: `${fillOf(range.min)}%`,
    width: `${fillOf(range.max) - fillOf(range.min)}%`,
  }
})

const stats = computed(() => {
  const totals = my.totals.value
  const students = new Set(
    sessions.value.flatMap((session) => (session.students ?? []).map((s) => s.id)),
  )
  return [
    {
      key: 'lectures',
      icon: 'bi bi-journal-text',
      label: t(`${KEY}.stats.lectures`),
      value: totals.lectures,
      note: t(`${KEY}.stats.days`, { count: totals.days }),
    },
    {
      key: 'hours',
      icon: 'bi bi-clock-history',
      label: t(`${KEY}.stats.hours`),
      value: totals.hours,
      unit: t(`${KEY}.stats.hourUnit`),
      note: t(`${KEY}.stats.usual`, { hours: totals.usualHours }),
      tone: totals.hours !== totals.usualHours && my.fromCalendar.value ? 'warn' : '',
    },
    {
      key: 'subjects',
      icon: 'bi bi-book',
      label: t(`${KEY}.stats.subjects`),
      value: my.subjects.value.length,
      note: t(`${KEY}.stats.subjectsTaught`),
    },
    {
      key: 'students',
      icon: 'bi bi-people',
      label: t(`${KEY}.stats.students`),
      value: students.size,
      note: t(`${KEY}.stats.studentsNote`),
    },
  ]
})

const notices = computed(() => {
  const out = []
  for (const [key, pause] of Object.entries(my.pauses.value)) {
    if (out.some((row) => row.text.includes(pause.name))) continue
    out.push({
      key: `pause-${key}`,
      tone: pause.stops ? 'warn' : 'plain',
      icon: pause.look?.icon || 'bi bi-sun',
      text: pause.stops
        ? t(`${KEY}.notices.pause`, { name: pause.name, date: sayDate(key) })
        : pause.name,
    })
  }
  for (const sitting of my.changes.value) {
    out.push({
      key: `change-${sitting.id}`,
      tone: sitting.held ? 'good' : 'bad',
      icon: sitting.held ? 'bi bi-arrow-repeat' : 'bi bi-x-octagon',
      text: t(`${KEY}.notices.${noticeKind(sitting)}`, {
        code: sitting.code,
        date: sayDate(sitting.date),
        time: sitting.start,
        room: sitting.room,
      }),
    })
  }
  return out
})

function noticeKind(sitting) {
  if (sitting.rescheduled) return 'moved'
  if (!sitting.held) return 'cancelled'
  if (sitting.makeup) return 'makeup'
  if (sitting.movedIn) return 'movedIn'
  return 'room'
}

/* ---- A subject brought forward ---- */

const highlight = ref('')
const highlightSet = computed(() => {
  const subject = my.subjects.value.find((row) => row.key === highlight.value)
  return subject ? subject.sessionIds : null
})

function toggleSubject(key) {
  highlight.value = highlight.value === key ? '' : key
}

/* ---- A lecture's details, and what can be asked from them ---- */

const detailsOpen = ref(false)
const apologyOpen = ref(false)
const makeupOpen = ref(false)
const roomProblemOpen = ref(false)
const resourceOpen = ref(false)
/** The sitting just apologised for, when the make-up follows straight on. */
const makeupDate = ref('')
const selectedLecture = ref(null)
const selectedStudents = computed(() =>
  selectedLecture.value ? getLectureStudents(selectedLecture.value) : [],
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

function openSitting(sitting) {
  openDetails(
    sitting?.session ?? sessions.value.find((row) => `${row.id}` === `${sitting?.sessionId}`),
  )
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
  my.reload()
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
  my.reload()
}

/** The dates an approved apology took this lecture off. */
function calledOffFor(sessionId) {
  return requestsFor(sessionId)
    .filter((request) => request.type === 'apology' && request.status === 'approved')
    .map((request) => request.requested_date)
}

function openResourceRequest(lecture) {
  if (!can.requestResource.value) return
  selectedLecture.value = lecture ?? selectedLecture.value
  detailsOpen.value = false
  resourceOpen.value = true
}

function onResourceSaved() {
  resourceOpen.value = false
  // Back on the lecture, where the request now waits for its answer.
  detailsOpen.value = true
}

function openRoomProblem(lecture) {
  if (!can.reportRoom.value) return
  selectedLecture.value = lecture ?? selectedLecture.value
  detailsOpen.value = false
  roomProblemOpen.value = true
}

async function submitRoomProblem(form) {
  const { ok, message, urgent } = await submitRoomReport(form, selectedLecture.value)
  if (!ok) {
    toast.error(message)
    return
  }
  if (urgent) toast.warning(message)
  else toast.success(message)
  roomProblemOpen.value = false
  my.reload()
  // Back on the lecture, where the report waits for its answer.
  detailsOpen.value = true
}

/* ---- Arriving from a notification about one lecture (?lecture=<id>) ---- */

const route = useRoute()
const router = useRouter()
watch(
  [() => route.query.lecture, sessions],
  ([id]) => {
    if (!id) return
    const found = sessions.value.find((session) => `${session.id}` === `${id}`)
    // The week may still be on its way.
    if (!found) return
    const query = { ...route.query }
    delete query.lecture
    router.replace({ path: route.path, query })
    openDetails(found)
  },
  { immediate: true },
)

/* ---- Taking the week out, or subscribing to it ---- */

const authStore = useAuthStore()

/** The person's name in the language read: the sheet's title. */
const ownName = computed(() => {
  const user = authStore.user || {}
  return locale.value === 'ar' ? user.name || user.name_en || '' : user.name_en || user.name || ''
})

const {
  open: exportOpen,
  busy: exportBusy,
  printSheets,
  run: runExport,
} = useTimetableExport({
  sessions,
  days,
  slots,
  term: semester,
  title: computed(() => ownName.value || t(`${KEY}.title`)),
  subtitle: computed(() =>
    [localName(semester.value), t(`${KEY}.export.subtitle`)].filter(Boolean).join(' · '),
  ),
  // Every lecture here is theirs: the sheet does not repeat their name.
  showTeacher: false,
  describe: (session) => [session.section_name, session.room_name].filter(Boolean).join(' · '),
})

const feed = useCalendarFeed()
const canSubscribe = computed(() => authStore.hasPermission('calendar.view'))

function subscribe() {
  exportOpen.value = false
  feed.show()
}
</script>

<style scoped>
.mw-load__verdict {
  padding: 3px 10px;
  border-radius: var(--ot-r-pill);
  font-size: var(--ot-t-xs);
  font-weight: 700;
  background: #d1fae5;
  color: #065f46;
}

.mw-load.is-under .mw-load__verdict {
  background: #e0f2fe;
  color: #075985;
}

.mw-load.is-over .mw-load__verdict {
  background: #fef3c7;
  color: #92400e;
}

.mw-load.is-none .mw-load__verdict {
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
}

.mw-load__meter {
  position: relative;
  height: 12px;
  overflow: hidden;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
}

.mw-load__band {
  position: absolute;
  top: 0;
  bottom: 0;
  background: repeating-linear-gradient(
    135deg,
    rgba(16, 185, 129, 0.25) 0 6px,
    rgba(16, 185, 129, 0.12) 6px 12px
  );
}

.mw-load__fill {
  position: absolute;
  inset-block: 3px;
  inset-inline-start: 0;
  border-radius: var(--ot-r-pill);
  background: linear-gradient(90deg, #6366f1, #0d9488);
  transition: width 0.7s var(--ot-ease-out);
}

.mw-load.is-over .mw-load__fill {
  background: linear-gradient(90deg, #f59e0b, #e11d48);
}
</style>
