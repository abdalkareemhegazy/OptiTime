<template>
  <AppDialog :open="open" :title="t(`${KEY}.apology.title`)" @close="$emit('close')">
    <div v-if="lecture" class="rq">
      <RequestLectureCard :day-label="lectureDayLabel" :lecture="lecture" />

      <!-- Which sitting: the dates the lecture actually meets, not a free date
           that is then refused for falling on the wrong weekday. -->
      <fieldset class="rq__group">
        <legend class="rq__label">
          <i class="bi bi-calendar-event" aria-hidden="true"></i>
          {{ t(`${KEY}.apology.which`) }}
        </legend>
        <div v-if="sittings.length" class="rq__dates" role="radiogroup">
          <button
            v-for="(date, index) in shownSittings"
            :key="date"
            type="button"
            role="radio"
            class="chip"
            :class="{ 'is-on': requestDate === date }"
            :aria-checked="requestDate === date ? 'true' : 'false'"
            @click="requestDate = date"
          >
            <span class="chip__main">{{ sayDate(date) }}</span>
            <small v-if="index === 0" class="chip__tag">{{ t(`${KEY}.apology.next`) }}</small>
          </button>
          <button
            v-if="sittings.length > shownSittings.length"
            type="button"
            class="chip chip--more"
            @click="showAll = true"
          >
            {{ t(`${KEY}.apology.more`, { count: sittings.length - shownSittings.length }) }}
          </button>
        </div>
        <p v-else class="rq__none">{{ t(`${KEY}.apology.noSittings`) }}</p>
      </fieldset>

      <!-- Why, in a word the coordinator can count, and in their own words. -->
      <fieldset class="rq__group">
        <legend class="rq__label">
          <i class="bi bi-chat-square-text" aria-hidden="true"></i>
          {{ t(`${KEY}.fields.reasonKind`) }}
        </legend>
        <div class="rq__reasons" role="radiogroup">
          <button
            v-for="reason in REASONS"
            :key="reason.code"
            type="button"
            role="radio"
            class="reason"
            :class="{ 'is-on': reasonCode === reason.code }"
            :aria-checked="reasonCode === reason.code ? 'true' : 'false'"
            @click="reasonCode = reason.code"
          >
            <i :class="reason.icon" aria-hidden="true"></i>
            {{ t(`${KEY}.reasons.${reason.code}`) }}
          </button>
        </div>
      </fieldset>

      <label class="rq__group">
        <span class="rq__label">
          <i class="bi bi-pencil" aria-hidden="true"></i>
          {{
            reasonCode === 'other'
              ? t(`${KEY}.fields.noteRequired`)
              : t(`${KEY}.fields.noteOptional`)
          }}
        </span>
        <textarea
          v-model="note"
          class="rq__note"
          rows="3"
          :placeholder="t(`${KEY}.apology.reasonPlaceholder`)"
        ></textarea>
      </label>

      <!-- An apology usually wants a make-up; offer to go straight on to it. -->
      <label class="rq__follow">
        <input v-model="thenMakeup" type="checkbox" />
        <span>{{ t(`${KEY}.apology.thenMakeup`) }}</span>
      </label>

      <p v-if="problem" class="rq__problem" role="alert">
        <i class="bi bi-exclamation-circle" aria-hidden="true"></i>
        {{ problem }}
      </p>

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
 * Asking not to give one sitting of a lecture.
 *
 * It opens on the lecture itself, offers the dates it actually meets from
 * tomorrow to the end of term, asks why in one of a few words — so the
 * coordinator can see at a glance that three teachers are at the same
 * conference — and offers to go straight on to the make-up.
 */
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppDialog from '@/components/common/AppDialog.vue'
import { comingSittings } from '@/features/coordinator-schedule/lib/requestDates'
import RequestLectureCard from '@/features/coordinator-schedule/ui/components/RequestLectureCard.vue'
import { sayDate } from '@/lib/formats'

const KEY = 'pages.instructorWeeklySchedule.requests'

const REASONS = [
  { code: 'illness', icon: 'bi bi-thermometer-half' },
  { code: 'official_duty', icon: 'bi bi-briefcase' },
  { code: 'conference', icon: 'bi bi-easel' },
  { code: 'family', icon: 'bi bi-house-heart' },
  { code: 'other', icon: 'bi bi-three-dots' },
]

const props = defineProps({
  open: { type: Boolean, default: false },
  lecture: { type: Object, default: null },
  lectureDayLabel: { type: String, default: '' },
  /** { start_date, end_date } — the dates a request may fall within. */
  semester: { type: Object, default: null },
  busy: { type: Boolean, default: false },
})

const emit = defineEmits(['close', 'submit'])
const { t } = useI18n()

const requestDate = ref('')
const reasonCode = ref('')
const note = ref('')
const thenMakeup = ref(false)
const showAll = ref(false)

// A lecture held every other week sits in its own weeks only (Phase 6, step 6).
const sittings = computed(() =>
  props.lecture
    ? comingSittings(props.lecture.day, props.semester, { weeks: props.lecture.week_pattern })
    : [],
)
const shownSittings = computed(() => (showAll.value ? sittings.value : sittings.value.slice(0, 6)))

/** What is still missing, said once, under the form rather than on every field. */
const problem = computed(() => {
  if (!requestDate.value || !reasonCode.value) return ''
  if (reasonCode.value === 'other' && !note.value.trim()) return t(`${KEY}.errors.reasonRequired`)
  return ''
})

const canSubmit = computed(
  () =>
    Boolean(requestDate.value && reasonCode.value) &&
    !(reasonCode.value === 'other' && !note.value.trim()),
)

watch(
  () => props.open,
  (isOpen) => {
    if (!isOpen) return
    requestDate.value = sittings.value[0] ?? ''
    reasonCode.value = ''
    note.value = ''
    thenMakeup.value = false
    showAll.value = false
  },
)

function submit() {
  if (!canSubmit.value || props.busy) return
  emit('submit', {
    requested_date: requestDate.value,
    reason_code: reasonCode.value,
    note: note.value.trim(),
    then_makeup: thenMakeup.value,
  })
}
</script>

<style scoped>
.rq {
  display: grid;
  gap: 16px;
}

.rq__group {
  display: grid;
  gap: 8px;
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

.rq__dates,
.rq__reasons {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.chip,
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
  transition:
    border-color var(--ot-d-fast) var(--ot-ease),
    background var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease);
}

.chip:hover,
.reason:hover {
  border-color: var(--ot-brand-500);
}

.chip.is-on,
.reason.is-on {
  border-color: transparent;
  background: linear-gradient(120deg, var(--ot-brand-500), var(--ot-violet));
  color: #fff;
  box-shadow: 0 6px 14px -8px rgba(109, 94, 252, 0.8);
}

.chip:focus-visible,
.reason:focus-visible {
  outline: 2px solid var(--ot-brand-500);
  outline-offset: 2px;
}

.chip__tag {
  padding: 0 6px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, currentColor 16%, transparent);
  font-size: var(--ot-t-2xs);
}

.chip--more {
  border-style: dashed;
  color: var(--ot-text-soft);
}

.rq__none {
  margin: 0;
  padding: 10px 12px;
  border-radius: var(--ot-r-md);
  background: var(--ot-surface-2);
  font-size: var(--ot-t-sm);
  color: var(--ot-text-soft);
}

.rq__note {
  width: 100%;
  box-sizing: border-box;
  padding: 10px 12px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
  color: var(--ot-text);
  font: inherit;
  font-size: var(--ot-t-sm);
  resize: vertical;
}

.rq__note:focus {
  outline: none;
  border-color: var(--ot-brand-500);
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--ot-brand-500) 18%, transparent);
}

.rq__follow {
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 10px 12px;
  border-radius: var(--ot-r-md);
  background: color-mix(in srgb, var(--ot-brand-500) 7%, transparent);
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-brand-700, #4a32cf);
  cursor: pointer;
}

.rq__problem {
  display: flex;
  align-items: center;
  gap: 6px;
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: #be123c;
}

.rq__actions {
  display: flex;
  justify-content: flex-end;
  gap: 8px;
  padding-top: 4px;
}
</style>
