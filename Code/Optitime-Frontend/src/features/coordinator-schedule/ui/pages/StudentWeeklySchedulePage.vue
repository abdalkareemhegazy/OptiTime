<template>
  <div class="mw-page">
    <WeekHero
      :title="t(`${KEY}.title`)"
      :subtitle="t(`${KEY}.subtitle.student`)"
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
          <p>{{ t(`${KEY}.empty.${view}.student`) }}</p>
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
              role="student"
              :now="my.now.value"
              :current-id="my.live.value.current?.id ?? ''"
              :highlight="highlightSet"
              @open="openSitting"
            />
          </div>
          <div class="mw-only-narrow mw-panel">
            <WeekAgenda
              :days="my.days.value"
              role="student"
              :now="my.now.value"
              :current-id="my.live.value.current?.id ?? ''"
              :highlight="highlightSet"
              @open="openSitting"
            />
          </div>
        </section>
        <aside class="mw-side">
          <SubjectsPanel
            :subjects="my.subjects.value"
            role="student"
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
    :day-label="t(`common.days.${selectedLecture?.day || 'sun'}`)"
    :is-current="
      Boolean(selectedLecture) && selectedLecture.id === my.live.value.current?.sessionId
    "
    :lecture="selectedLecture"
    :open="detailsOpen"
    :semester="semester"
    :show-instructor="true"
    :show-students="false"
    @close="detailsOpen = false"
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
 * A student's own week, on its dates: the lectures they sit as they are held
 * this week (called off, moved, a make-up, another room), the weeks around it
 * within the term, what is on now and next, and their subjects with the hours
 * they actually have in each — their own lectures, theory and lab apart.
 */
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import { weekOfTerm } from '@/features/coordinator-schedule/lib/weekPattern'
import { useMyWeek } from '@/features/coordinator-schedule/model/composables/useMyWeek'
import { useStudentWeeklySchedulePage } from '@/features/coordinator-schedule/model/composables/useStudentWeeklySchedulePage'
import { useTimetableExport } from '@/features/coordinator-schedule/model/composables/useTimetableExport'
import ExportDialog from '@/features/coordinator-schedule/ui/studio/ExportDialog.vue'
import TimetablePrint from '@/features/coordinator-schedule/ui/studio/TimetablePrint.vue'
import CalendarSubscribe from '@/features/academic-calendar/ui/components/CalendarSubscribe.vue'
import { useCalendarFeed } from '@/features/academic-calendar/model/composables/useCalendarFeed'
import { useAuthStore } from '@/store/auth.store'
import LectureDetailsDialog from '@/features/coordinator-schedule/ui/components/LectureDetailsDialog.vue'
import SubjectsPanel from '@/features/coordinator-schedule/ui/components/myweek/SubjectsPanel.vue'
import WeekAgenda from '@/features/coordinator-schedule/ui/components/myweek/WeekAgenda.vue'
import WeekCanvas from '@/features/coordinator-schedule/ui/components/myweek/WeekCanvas.vue'
import WeekHero from '@/features/coordinator-schedule/ui/components/myweek/WeekHero.vue'
import { useMyRegistration } from '@/features/semesters/model/composables/useMyRegistration'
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

const { t, locale } = useI18n()

const { view, semester, days, slots, sessions, instructors, can, retry } =
  useStudentWeeklySchedulePage()

const my = useMyWeek({
  sessions,
  semester,
  studyDays: days,
  enabled: computed(() => view.value === 'week'),
})
const quietLive = { current: null, next: null, progress: 0, wait: null }

/** When this student's registration opens, in their group's turn. */
const { turn } = useMyRegistration()

const weekNumber = computed(() =>
  semester.value ? weekOfTerm(semester.value, my.week.value.start) : 0,
)
const weekCount = computed(() => {
  const end = semester.value?.classes_end_date || semester.value?.end_date
  return semester.value && end ? weekOfTerm(semester.value, end) : 0
})

const stats = computed(() => {
  const totals = my.totals.value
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
      note: t(`${KEY}.stats.subjectsNote`),
    },
    {
      key: 'teachers',
      icon: 'bi bi-person-video3',
      label: t(`${KEY}.stats.teachers`),
      value: instructors.value,
      note: t(`${KEY}.stats.teachersNote`),
    },
  ]
})

/** What is different about this week, said under the title. */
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
  if (turn.value) {
    out.push({
      key: 'turn',
      tone: turn.value.state === 'open' ? 'good' : 'plain',
      icon: turn.value.state === 'open' ? 'bi bi-unlock-fill' : 'bi bi-person-plus',
      text: turn.value.text,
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

/* ---- A lecture's details ---- */

const detailsOpen = ref(false)
const selectedLecture = ref(null)

function openSitting(sitting) {
  const lecture =
    sitting?.session ?? sessions.value.find((row) => `${row.id}` === `${sitting?.sessionId}`)
  if (!lecture) return
  selectedLecture.value = lecture
  detailsOpen.value = true
}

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
  describe: (session) =>
    [session.section_name, session.room_name, session.instructor_name].filter(Boolean).join(' · '),
})

const feed = useCalendarFeed()
const canSubscribe = computed(() => authStore.hasPermission('calendar.view'))

function subscribe() {
  exportOpen.value = false
  feed.show()
}
</script>
