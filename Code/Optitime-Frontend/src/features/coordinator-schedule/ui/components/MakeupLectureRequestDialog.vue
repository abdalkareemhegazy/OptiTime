<template>
  <AppDialog :open="open" :title="t(`${KEY}.makeup.title`)" @close="$emit('close')">
    <div v-if="lecture" class="rq">
      <RequestLectureCard :day-label="lectureDayLabel" :lecture="lecture" />

      <!-- When: a date in the term on a study day, a start the day allows,
           and the lecture's own length unless another is chosen. -->
      <div class="rq__when">
        <label class="rq__field">
          <span class="rq__label">
            <i class="bi bi-calendar-event" aria-hidden="true"></i>
            {{ t(`${KEY}.fields.requestedDate`) }}
          </span>
          <input
            v-model="requestDate"
            class="rq__input"
            type="date"
            :min="firstDate"
            :max="teachingSpan(semester).end || undefined"
          />
          <small class="rq__hint" :class="{ 'is-bad': dateIssue }">
            {{ dateIssue || dateLine }}
          </small>
        </label>

        <label class="rq__field">
          <span class="rq__label">
            <i class="bi bi-clock" aria-hidden="true"></i>
            {{ t(`${KEY}.fields.startsAt`) }}
          </span>
          <select v-model="start" class="rq__input" dir="ltr" :disabled="!startOptions.length">
            <option v-for="option in startOptions" :key="option" :value="option">
              {{ option }}
            </option>
          </select>
        </label>

        <label class="rq__field">
          <span class="rq__label">
            <i class="bi bi-hourglass-split" aria-hidden="true"></i>
            {{ t(`${KEY}.fields.length`) }}
          </span>
          <select v-model.number="minutes" class="rq__input" :disabled="!lengthOptions.length">
            <option v-for="option in lengthOptions" :key="option.value" :value="option.value">
              {{ option.label }}
            </option>
          </select>
        </label>
      </div>

      <!-- Where: the lecture's own room, or the coordinator's choice. -->
      <fieldset class="rq__group">
        <legend class="rq__label">
          <i class="bi bi-door-open" aria-hidden="true"></i>
          {{ t(`${KEY}.fields.room`) }}
        </legend>
        <div class="rq__rooms" role="radiogroup">
          <button
            v-if="lecture.room_id"
            type="button"
            role="radio"
            class="reason"
            :class="{ 'is-on': roomChoice === 'same' }"
            :aria-checked="roomChoice === 'same' ? 'true' : 'false'"
            @click="roomChoice = 'same'"
          >
            <i class="bi bi-geo-alt" aria-hidden="true"></i>
            {{ t(`${KEY}.makeup.sameRoom`, { room: lecture.room_name || '—' }) }}
          </button>
          <button
            type="button"
            role="radio"
            class="reason"
            :class="{ 'is-on': roomChoice === 'any' }"
            :aria-checked="roomChoice === 'any' ? 'true' : 'false'"
            @click="roomChoice = 'any'"
          >
            <i class="bi bi-shuffle" aria-hidden="true"></i>
            {{ t(`${KEY}.makeup.anyRoom`) }}
          </button>
        </div>
      </fieldset>

      <!-- Said before it is sent: the server would refuse it anyway. -->
      <p v-if="clash" class="rq__clash" role="alert">
        <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
        <span>
          {{ t(`${KEY}.makeup.clash`, { course: clash.course_name || clash.course_code }) }}
          <b dir="ltr">{{ clash.start }} – {{ clash.end }}</b>
        </span>
      </p>
      <p v-else-if="summary" class="rq__summary">
        <i class="bi bi-check2-circle" aria-hidden="true"></i>
        <span>{{ summary }}</span>
      </p>

      <label class="rq__group">
        <span class="rq__label">
          <i class="bi bi-pencil" aria-hidden="true"></i>
          {{ t(`${KEY}.fields.noteOptional`) }}
        </span>
        <textarea
          v-model="note"
          class="rq__note"
          rows="3"
          :placeholder="t(`${KEY}.makeup.reasonPlaceholder`)"
        ></textarea>
      </label>

      <div class="rq__actions">
        <AppButton type="button" @click="$emit('close')">
          {{ t('common.actions.cancel') }}
        </AppButton>
        <AppButton
          variant="primary"
          type="button"
          :disabled="!canSubmit || busy"
          icon="bi bi-send"
          @click="submit"
        >
          {{ t(`${KEY}.actions.submit`) }}
        </AppButton>
      </div>
    </div>
  </AppDialog>
</template>

<script setup>
/**
 * Proposing when a missed lecture is given instead.
 *
 * A make-up used to be a date and a sentence, and every one of them turned
 * into a conversation about when and where. It is now a proposal the
 * coordinator can approve as it stands: a date in the term on a study day, a
 * start the teaching day allows, the lecture's own length unless the teacher
 * chooses another, and the lecture's room or the coordinator's choice. A clash
 * with the teacher's own week is shown before it is sent.
 */
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppDialog from '@/components/common/AppDialog.vue'
import { dayIsOpen, durationLabel } from '@/features/coordinator-schedule/lib/scheduleBoard'
import {
  firstRequestDate,
  weekdayOf,
  examPauseOn,
  holidayOn,
  teachingSpan,
} from '@/features/coordinator-schedule/lib/requestDates'
import RequestLectureCard from '@/features/coordinator-schedule/ui/components/RequestLectureCard.vue'
import { fromYmd, toMinutes, toTime } from '@/lib/clock'
import { sayDate } from '@/lib/formats'

const KEY = 'pages.instructorWeeklySchedule.requests'

const props = defineProps({
  open: { type: Boolean, default: false },
  lecture: { type: Object, default: null },
  lectureDayLabel: { type: String, default: '' },
  /** { start_date, end_date } — the dates a request may fall within. */
  semester: { type: Object, default: null },
  /** [{ value, label }] — the study days. */
  days: { type: Array, default: () => [] },
  /** The grid's start times, each with whether a break closes it. */
  slots: { type: Array, default: () => [] },
  /** Open stretches per day; a day with none is open all day. */
  dayWindows: { type: Object, default: () => ({}) },
  /** The teacher's own week, to warn about a clash before sending. */
  ownSessions: { type: Array, default: () => [] },
  /** A date to start from — the sitting just apologised for, say. */
  initialDate: { type: String, default: '' },
  busy: { type: Boolean, default: false },
})

const emit = defineEmits(['close', 'submit'])
const { t, locale } = useI18n()

const requestDate = ref('')
const start = ref('')
const minutes = ref(60)
const roomChoice = ref('same')
const note = ref('')

const firstDate = computed(() => firstRequestDate())
const lectureMinutes = computed(() => {
  const from = toMinutes(props.lecture?.start)
  const to = toMinutes(props.lecture?.end)
  return Number.isFinite(from) && Number.isFinite(to) && to > from ? to - from : 60
})

const day = computed(() => weekdayOf(requestDate.value))
const isStudyDay = computed(() => props.days.some((item) => item.value === day.value))

/** What is wrong with the date, if anything; the date input alone cannot say. */
const dateIssue = computed(() => {
  if (!requestDate.value) return t(`${KEY}.errors.requestedDateRequired`)
  if (requestDate.value < firstDate.value) return t(`${KEY}.errors.requestedDateFuture`)
  const span = teachingSpan(props.semester)
  if (span.end && (requestDate.value > span.end || requestDate.value < span.start)) {
    return t(`${KEY}.errors.outsideTeaching`, { start: span.start, end: span.end })
  }
  if (!isStudyDay.value) return t(`${KEY}.makeup.notStudyDay`)
  const holiday = holidayOn(requestDate.value, props.semester)
  if (holiday) {
    return t(`${KEY}.errors.onHoliday`, {
      name: locale.value === 'ar' ? holiday.name_ar : holiday.name_en,
    })
  }
  const exams = examPauseOn(requestDate.value, props.semester)
  if (exams) {
    return t(`${KEY}.errors.duringExams`, {
      name: locale.value === 'ar' ? exams.name_ar : exams.name_en,
    })
  }
  return ''
})

const dateLine = computed(() => (requestDate.value ? sayDate(requestDate.value) : ''))

const step = computed(() => {
  const first = props.slots[0]
  const length = first ? toMinutes(first.end) - toMinutes(first.start) : 30
  return Number.isFinite(length) && length > 0 ? length : 30
})

/** Every time the chosen day allows a lecture to begin. */
const startOptions = computed(() => {
  if (!isStudyDay.value) return []
  return props.slots
    .filter((slot) => !slot.blocked)
    .map((slot) => slot.start)
    .filter((value) => {
      const from = toMinutes(value)
      return dayIsOpen(props.dayWindows, day.value, from, from + step.value)
    })
})

/** From the chosen start, how long the day lets a lecture run before a break or its end. */
const roomToRun = computed(() => {
  const from = toMinutes(start.value)
  if (!Number.isFinite(from)) return 0
  let reach = from
  const ordered = [...props.slots]
    .map((slot) => ({ ...slot, at: toMinutes(slot.start), until: toMinutes(slot.end) }))
    .sort((a, b) => a.at - b.at)
  for (const slot of ordered) {
    if (slot.at < reach) continue
    if (slot.at > reach || slot.blocked) break
    if (!dayIsOpen(props.dayWindows, day.value, from, slot.until)) break
    reach = slot.until
  }
  return reach - from
})

/** The lecture's own length first, then every other length that fits. */
const lengthOptions = computed(() => {
  const room = roomToRun.value
  if (room <= 0) return []
  const values = new Set()
  for (let value = step.value; value <= room; value += step.value) values.add(value)
  if (lectureMinutes.value <= room) values.add(lectureMinutes.value)
  return [...values]
    .sort((a, b) => a - b)
    .map((value) => ({
      value,
      label:
        value === lectureMinutes.value
          ? t(`${KEY}.makeup.ownLength`, { length: durationLabel(value, t) })
          : durationLabel(value, t),
    }))
})

const end = computed(() => toTime(toMinutes(start.value) + minutes.value))

/** Another of the teacher's lectures on that weekday, at the same time. */
const clash = computed(() => {
  if (!start.value || !isStudyDay.value) return null
  const from = toMinutes(start.value)
  const to = from + minutes.value
  return (
    props.ownSessions.find(
      (session) =>
        session.id !== props.lecture?.id &&
        session.day === day.value &&
        toMinutes(session.start) < to &&
        toMinutes(session.end) > from,
    ) ?? null
  )
})

const summary = computed(() => {
  if (dateIssue.value || !start.value) return ''
  // The range is isolated: inside an Arabic sentence the two clock runs would
  // otherwise be shown end first.
  return t(`${KEY}.makeup.summary`, {
    date: sayDate(requestDate.value),
    time: `\u2066${start.value} – ${end.value}\u2069`,
  })
})

const canSubmit = computed(
  () =>
    !dateIssue.value &&
    Boolean(start.value) &&
    lengthOptions.value.some((option) => option.value === minutes.value) &&
    !clash.value,
)

// A start the new day does not have moves to its first; a length that no
// longer fits comes down to the longest that does.
watch(startOptions, (options) => {
  if (!options.includes(start.value)) start.value = options[0] ?? ''
})
watch(lengthOptions, (options) => {
  if (!options.some((option) => option.value === minutes.value)) {
    const own = options.find((option) => option.value === lectureMinutes.value)
    minutes.value = own?.value ?? options[options.length - 1]?.value ?? 0
  }
})

watch(
  () => props.open,
  (isOpen) => {
    if (!isOpen) return
    const suggested = fromYmd(props.initialDate) ? props.initialDate : firstDate.value
    requestDate.value = suggested
    start.value = props.lecture?.start || ''
    minutes.value = lectureMinutes.value
    roomChoice.value = props.lecture?.room_id ? 'same' : 'any'
    note.value = ''
    if (!startOptions.value.includes(start.value)) start.value = startOptions.value[0] ?? ''
  },
)

function submit() {
  if (!canSubmit.value || props.busy) return
  emit('submit', {
    requested_date: requestDate.value,
    requested_start: start.value,
    requested_end: end.value,
    requested_room_id: roomChoice.value === 'same' ? props.lecture?.room_id || '' : '',
    note: note.value.trim(),
  })
}
</script>

<style scoped>
.rq {
  display: grid;
  gap: 16px;
}

.rq__when {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
  gap: 10px;
}

.rq__field,
.rq__group {
  display: grid;
  gap: 6px;
  min-width: 0;
  margin: 0;
  padding: 0;
  border: 0;
}

.rq__label {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 0;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text);
}

.rq__input,
.rq__note {
  width: 100%;
  box-sizing: border-box;
  padding: 9px 12px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
  color: var(--ot-text);
  font: inherit;
  font-size: var(--ot-t-sm);
}

.rq__note {
  resize: vertical;
}

.rq__input:focus,
.rq__note:focus {
  outline: none;
  border-color: var(--ot-brand-500);
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--ot-brand-500) 18%, transparent);
}

.rq__hint {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-soft);
}

.rq__hint.is-bad {
  color: #be123c;
}

.rq__rooms {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.reason {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 7px 12px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  color: var(--ot-text);
  font: inherit;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  cursor: pointer;
}

.reason.is-on {
  border-color: transparent;
  background: linear-gradient(120deg, var(--ot-brand-500), var(--ot-violet));
  color: #fff;
  box-shadow: 0 6px 14px -8px rgba(109, 94, 252, 0.8);
}

.reason:focus-visible {
  outline: 2px solid var(--ot-brand-500);
  outline-offset: 2px;
}

.rq__clash,
.rq__summary {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  margin: 0;
  padding: 10px 12px;
  border-radius: var(--ot-r-md);
  font-size: var(--ot-t-sm);
  font-weight: 600;
  line-height: var(--ot-lh-base);
}

.rq__clash {
  background: #fff1f2;
  color: #9f1239;
}

.rq__summary {
  background: color-mix(in srgb, #10b981 10%, transparent);
  color: #065f46;
}

.rq__clash b {
  font-variant-numeric: tabular-nums;
}

.rq__actions {
  display: flex;
  justify-content: flex-end;
  gap: 8px;
  padding-top: 4px;
}
</style>
