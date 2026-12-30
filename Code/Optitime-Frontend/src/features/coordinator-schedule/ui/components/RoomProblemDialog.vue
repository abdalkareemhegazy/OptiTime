<template>
  <AppDialog :open="open" :title="t(`${KEY}.title`)" @close="$emit('close')">
    <div v-if="lecture" class="rp">
      <RequestLectureCard :day-label="lectureDayLabel" :lecture="lecture" />

      <!-- Which sitting: today's while it is on, or one still to come -->
      <fieldset class="rp__group">
        <legend class="rp__label">
          <i class="bi bi-calendar-event" aria-hidden="true"></i>
          {{ t(`${KEY}.which`) }}
        </legend>
        <div v-if="sittings.length" class="rp__chips" role="radiogroup">
          <button
            v-for="date in sittings"
            :key="date"
            type="button"
            role="radio"
            class="chip"
            :class="{ 'is-on': sessionDate === date }"
            :aria-checked="sessionDate === date ? 'true' : 'false'"
            @click="sessionDate = date"
          >
            <span v-if="date === today" class="chip__live" aria-hidden="true"></span>
            {{ date === today ? t(`${KEY}.today`) : sayDate(date) }}
          </button>
        </div>
        <p v-else class="rp__none">{{ t(`${KEY}.noSittings`) }}</p>
      </fieldset>

      <!-- What is wrong, in a tap -->
      <fieldset class="rp__group">
        <legend class="rp__label">
          <i class="bi bi-tools" aria-hidden="true"></i>
          {{ t(`${KEY}.what`) }}
        </legend>
        <div class="rp__kinds" role="radiogroup">
          <button
            v-for="kind in KINDS"
            :key="kind.code"
            type="button"
            role="radio"
            class="kind"
            :class="{ 'is-on': category === kind.code }"
            :aria-checked="category === kind.code ? 'true' : 'false'"
            @click="pick(kind.code)"
          >
            <i :class="kind.icon" aria-hidden="true"></i>
            <span>{{ t(`${KEY}.kinds.${kind.code}`) }}</span>
          </button>
        </div>
      </fieldset>

      <label class="rp__group">
        <span class="rp__label">
          <i class="bi bi-pencil" aria-hidden="true"></i>
          {{ t(`${KEY}.titleLabel`) }}
        </span>
        <input
          v-model="title"
          class="rp__input"
          maxlength="200"
          type="text"
          :placeholder="t(`${KEY}.titlePlaceholder`)"
        />
      </label>

      <label class="rp__group">
        <span class="rp__label">
          <i class="bi bi-chat-left-text" aria-hidden="true"></i>
          {{ t(`${KEY}.detailsLabel`) }}
        </span>
        <textarea
          v-model="description"
          class="rp__input rp__area"
          maxlength="2000"
          rows="2"
          :placeholder="t(`${KEY}.detailsPlaceholder`)"
        ></textarea>
      </label>

      <!-- The question that decides how loud this is -->
      <fieldset class="rp__group">
        <legend class="rp__label">
          <i class="bi bi-question-circle" aria-hidden="true"></i>
          {{ t(`${KEY}.canTeach`) }}
        </legend>
        <div class="rp__answers" role="radiogroup">
          <button
            type="button"
            role="radio"
            class="answer answer--stop"
            :class="{ 'is-on': cannotTeach === true }"
            :aria-checked="cannotTeach === true ? 'true' : 'false'"
            @click="cannotTeach = true"
          >
            <span class="answer__icon"><i class="bi bi-sign-stop" aria-hidden="true"></i></span>
            <span class="answer__text">
              <b>{{ t(`${KEY}.cannot`) }}</b>
              <small>{{ t(`${KEY}.cannotHint`) }}</small>
            </span>
          </button>
          <button
            type="button"
            role="radio"
            class="answer answer--go"
            :class="{ 'is-on': cannotTeach === false }"
            :aria-checked="cannotTeach === false ? 'true' : 'false'"
            @click="cannotTeach = false"
          >
            <span class="answer__icon"><i class="bi bi-check2-circle" aria-hidden="true"></i></span>
            <span class="answer__text">
              <b>{{ t(`${KEY}.can`) }}</b>
              <small>{{ t(`${KEY}.canHint`) }}</small>
            </span>
          </button>
        </div>
      </fieldset>

      <p v-if="existing" class="rp__known" role="note">
        <i class="bi bi-info-circle" aria-hidden="true"></i>
        {{ t(`${KEY}.already`, { reference: existing.reference }) }}
      </p>
      <p v-else-if="problem" class="rp__problem" role="alert">
        <i class="bi bi-exclamation-circle" aria-hidden="true"></i>
        {{ problem }}
      </p>

      <div class="rp__actions">
        <AppButton type="button" @click="$emit('close')">
          {{ t('common.actions.cancel') }}
        </AppButton>
        <AppButton
          :variant="cannotTeach === true ? 'destroy' : 'primary'"
          type="button"
          :disabled="!canSubmit || busy"
          :icon="cannotTeach === true ? 'bi bi-broadcast' : 'bi bi-send'"
          @click="submit"
        >
          {{ cannotTeach === true ? t(`${KEY}.sendUrgent`) : t(`${KEY}.send`) }}
        </AppButton>
      </div>
    </div>
  </AppDialog>
</template>

<script setup>
/**
 * A problem with the room of a lecture, told by the teacher standing in it.
 *
 * It opens on the lecture and today's sitting when the lecture is on today,
 * asks what is wrong with one tap (which fills in the words, to be changed if
 * need be), and then the one question that matters: can the lecture go on
 * here? "No" alerts the coordinator urgently and the lecture waits for their
 * decision; "yes" only reports the fault.
 */
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppDialog from '@/components/common/AppDialog.vue'
import { comingSittings, weekdayOf } from '@/features/coordinator-schedule/lib/requestDates'
import RequestLectureCard from '@/features/coordinator-schedule/ui/components/RequestLectureCard.vue'
import { toMinutes, toYmd } from '@/lib/clock'
import { sayDate } from '@/lib/formats'

const KEY = 'pages.instructorWeeklySchedule.roomProblem'

/** The faults a teacher meets most, first. */
const KINDS = [
  { code: 'av', icon: 'bi bi-projector' },
  { code: 'electrical', icon: 'bi bi-lightning-charge' },
  { code: 'hvac', icon: 'bi bi-thermometer-half' },
  { code: 'it', icon: 'bi bi-pc-display' },
  { code: 'furniture', icon: 'bi bi-easel' },
  { code: 'cleaning', icon: 'bi bi-stars' },
  { code: 'structure', icon: 'bi bi-door-closed' },
  { code: 'plumbing', icon: 'bi bi-droplet' },
  { code: 'safety', icon: 'bi bi-shield-exclamation' },
  { code: 'other', icon: 'bi bi-three-dots' },
]

const SITTINGS_SHOWN = 5

const props = defineProps({
  open: { type: Boolean, default: false },
  lecture: { type: Object, default: null },
  lectureDayLabel: { type: String, default: '' },
  semester: { type: Object, default: null },
  /** The teacher's reports on this lecture, to say when one is already in. */
  reports: { type: Array, default: () => [] },
  /** Dates this lecture is not held: an approved apology, a cancelled sitting. */
  calledOff: { type: Array, default: () => [] },
  busy: { type: Boolean, default: false },
})

const emit = defineEmits(['close', 'submit'])
const { t } = useI18n()

const sessionDate = ref('')
const category = ref('')
const title = ref('')
const description = ref('')
const cannotTeach = ref(null)
// The words a tap filled in, so a later tap may replace them but never the
// teacher's own.
const filled = ref('')

const today = computed(() => toYmd())

/** Today's sitting while it is on or still to start, then the coming ones. */
const sittings = computed(() => {
  const lecture = props.lecture
  if (!lecture?.day) return []
  const all = comingSittings(lecture.day, props.semester, {
    now: new Date(Date.now() - 24 * 60 * 60 * 1000),
    limit: SITTINGS_SHOWN + 6,
    weeks: lecture.week_pattern,
  })
  const now = new Date()
  const ended =
    weekdayOf(now) === lecture.day &&
    now.getHours() * 60 + now.getMinutes() >= toMinutes(lecture.end)
  const off = new Set([
    ...props.calledOff,
    ...props.reports.filter((report) => report.decision === 'cancelled').map((r) => r.session_date),
  ])
  return all
    .filter((date) => !(date === today.value && ended) && !off.has(date))
    .slice(0, SITTINGS_SHOWN)
})

/** A report on that sitting already in the coordinator's hands. */
const existing = computed(
  () =>
    props.reports.find(
      (report) =>
        report.session_date === sessionDate.value &&
        ['open', 'in_progress'].includes(report.status),
    ) ?? null,
)

const problem = computed(() => {
  if (!sessionDate.value || !category.value) return ''
  if (!title.value.trim()) return t(`${KEY}.errors.titleRequired`)
  if (cannotTeach.value === null) return t(`${KEY}.errors.answerRequired`)
  return ''
})

const canSubmit = computed(
  () =>
    Boolean(sessionDate.value && category.value && title.value.trim()) &&
    cannotTeach.value !== null &&
    !existing.value,
)

function pick(code) {
  category.value = code
  if (!title.value.trim() || title.value === filled.value) {
    filled.value = t(`${KEY}.phrases.${code}`)
    title.value = filled.value
  }
}

watch(
  () => props.open,
  (isOpen) => {
    if (!isOpen) return
    sessionDate.value = sittings.value[0] ?? ''
    category.value = ''
    title.value = ''
    filled.value = ''
    description.value = ''
    cannotTeach.value = null
  },
)

function submit() {
  if (!canSubmit.value || props.busy) return
  emit('submit', {
    session_date: sessionDate.value,
    category: category.value,
    title: title.value.trim(),
    description: description.value.trim() || null,
    cannot_teach: cannotTeach.value === true,
  })
}
</script>

<style scoped>
.rp {
  display: flex;
  flex-direction: column;
  gap: 16px;
}

.rp > * {
  flex: none;
}

.rp__group {
  display: flex;
  flex-direction: column;
  gap: 8px;
  min-width: 0;
  margin: 0;
  padding: 0;
  border: 0;
}

.rp__label {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 0;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text);
}

.rp__chips {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.chip {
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
  transition:
    border-color var(--ot-d-fast) var(--ot-ease),
    background var(--ot-d-fast) var(--ot-ease);
}

.chip:hover {
  border-color: var(--ot-brand-500);
}

.chip.is-on {
  border-color: transparent;
  background: linear-gradient(120deg, var(--ot-brand-500), var(--ot-violet));
  color: #fff;
  box-shadow: 0 6px 14px -8px rgba(109, 94, 252, 0.8);
}

.chip:focus-visible,
.kind:focus-visible,
.answer:focus-visible {
  outline: 2px solid var(--ot-brand-500);
  outline-offset: 2px;
}

.chip__live {
  width: 7px;
  height: 7px;
  border-radius: 50%;
  background: var(--ot-danger);
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--ot-danger) 20%, transparent);
}

.chip.is-on .chip__live {
  background: #fff;
}

.rp__none {
  margin: 0;
  padding: 10px 12px;
  border-radius: var(--ot-r-md);
  background: var(--ot-surface-2);
  font-size: var(--ot-t-sm);
  color: var(--ot-text-soft);
}

/* Ten kinds: five across on a wide dialog, as many as fit on a phone. */
.rp__kinds {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(96px, 1fr));
  gap: 6px;
}

.kind {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 5px;
  min-width: 0;
  padding: 10px 6px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
  color: var(--ot-text);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  line-height: var(--ot-lh-tight);
  text-align: center;
  cursor: pointer;
  transition:
    border-color var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-fast) var(--ot-ease-spring),
    background var(--ot-d-fast) var(--ot-ease);
}

.kind i {
  font-size: 18px;
  color: var(--ot-text-muted);
}

.kind:hover {
  border-color: var(--ot-brand-500);
  transform: translateY(-1px);
}

.kind.is-on {
  border-color: var(--ot-brand-500);
  background: color-mix(in srgb, var(--ot-brand-500) 9%, var(--ot-surface));
}

.kind.is-on i {
  color: var(--ot-brand-500);
}

/* The height of the app's other fields, the text centred in it with room for
   Arabic letters above and below the line. */
.rp__input {
  width: 100%;
  height: 44px;
  box-sizing: border-box;
  padding: 0 12px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
  color: var(--ot-text);
  font: inherit;
  font-size: var(--ot-t-sm);
}

.rp__area {
  height: auto;
  padding: 9px 12px;
  line-height: var(--ot-lh-base);
  resize: vertical;
}

.rp__input:focus {
  outline: none;
  border-color: var(--ot-brand-500);
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--ot-brand-500) 18%, transparent);
}

.rp__answers {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 220px), 1fr));
  gap: 8px;
}

.answer {
  --tone: var(--ot-emerald);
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
    border-color var(--ot-d-fast) var(--ot-ease),
    box-shadow var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-spring);
}

.answer--stop {
  --tone: var(--ot-danger);
}

.answer:hover {
  transform: translateY(-2px);
  border-color: color-mix(in srgb, var(--tone) 50%, var(--ot-border));
}

.answer.is-on {
  border-color: var(--tone);
  background: color-mix(in srgb, var(--tone) 7%, var(--ot-surface));
  box-shadow: 0 12px 22px -16px color-mix(in srgb, var(--tone) 80%, transparent);
}

.answer__icon {
  display: grid;
  place-items: center;
  flex: none;
  width: 38px;
  height: 38px;
  border-radius: 12px;
  background: color-mix(in srgb, var(--tone) 13%, transparent);
  color: color-mix(in srgb, var(--tone) 85%, #000);
  font-size: 17px;
}

.answer__text {
  display: flex;
  flex-direction: column;
  gap: 2px;
  min-width: 0;
}

.answer__text b {
  font-size: var(--ot-t-sm);
  font-weight: 600;
}

.answer__text small {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-soft);
  line-height: var(--ot-lh-snug);
}

.rp__known,
.rp__problem {
  display: flex;
  align-items: center;
  gap: 6px;
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 600;
}

.rp__known {
  padding: 10px 12px;
  border-radius: var(--ot-r-md);
  background: color-mix(in srgb, var(--ot-brand-500) 8%, transparent);
  color: var(--ot-brand-700, #4a32cf);
}

.rp__problem {
  color: #be123c;
}

.rp__actions {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: 8px;
  padding-top: 4px;
}

/* A phone zooms into any field under 16px; this one is typed into in a hurry. */
@media (max-width: 520px) {
  .rp__input {
    font-size: 16px;
  }
}

@media (prefers-reduced-motion: reduce) {
  .kind,
  .answer {
    transition: none;
  }
}
</style>
