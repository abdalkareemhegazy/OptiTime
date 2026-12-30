<template>
  <AppDialog :open="Boolean(row)" :title="t(`${KEY}.dialog.title`)" @close="$emit('close')">
    <div v-if="row" class="ed">
      <!-- What is being changed -->
      <div class="ed__about">
        <span class="ed__type" :class="`ed__type--${row.type}`">
          {{ t(`${KEY}.types.${row.type}`) }}
        </span>
        <p class="ed__course">{{ course }}</p>
        <p v-if="lecture.known" class="ed__meta">
          <span v-if="lecture.day">{{ lecture.day }}</span>
          <!-- Isolated, or the two clock runs are shown end-first in Arabic. -->
          <span v-if="lecture.time" dir="ltr">{{ lecture.time }}</span>
          <span v-if="lecture.room">{{ lecture.room }}</span>
        </p>
      </div>

      <p class="ed__hint">
        <i class="bi bi-info-circle" aria-hidden="true"></i>
        {{
          row.type === 'apology'
            ? t(`${KEY}.dialog.hintApology`, { day: lectureDayLabel || '—' })
            : t(`${KEY}.dialog.hintMakeup`)
        }}
      </p>

      <label class="ed__field">
        <span class="ed__label">{{ t(`${KEY}.dialog.date`) }}</span>
        <input
          class="ed__input"
          type="date"
          :disabled="saving"
          :value="draft.requested_date"
          @input="$emit('update:date', $event.target.value)"
        />
        <span v-if="dateError" class="ed__bad">{{ dateError }}</span>
      </label>

      <label class="ed__field">
        <span class="ed__label">{{ t(`${KEY}.dialog.note`) }}</span>
        <textarea
          class="ed__input ed__input--area"
          rows="3"
          :disabled="saving"
          :placeholder="t(`${KEY}.dialog.notePlaceholder`)"
          :value="draft.note"
          @input="$emit('update:note', $event.target.value)"
        ></textarea>
        <span v-if="noteError" class="ed__bad">{{ noteError }}</span>
      </label>

      <p v-if="serverError" class="ed__error">
        <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
        {{ serverError }}
      </p>

      <div class="ed__actions">
        <AppButton :disabled="saving" variant="quiet" @click="$emit('close')">
          {{ t('common.actions.cancel') }}
        </AppButton>
        <AppButton
          :disabled="!canSubmit"
          icon="bi bi-check2"
          :loading="saving"
          variant="primary"
          @click="$emit('submit')"
        >
          {{ saving ? t(`${KEY}.dialog.saving`) : t(`${KEY}.dialog.save`) }}
        </AppButton>
      </div>
    </div>
  </AppDialog>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppDialog from '@/components/common/AppDialog.vue'

const KEY = 'pages.instructorLectureRequests'

const DAY_TO_INDEX = Object.freeze({ sun: 0, mon: 1, tue: 2, wed: 3, thu: 4, fri: 5, sat: 6 })

const props = defineProps({
  /** The waiting request being changed, or null when the dialog is closed. */
  row: { type: Object, default: null },
  draft: { type: Object, default: () => ({ requested_date: '', note: '' }) },
  course: { type: String, default: '' },
  /** The lecture in words: day, hours, room. */
  lecture: { type: Object, default: () => ({}) },
  lectureDayLabel: { type: String, default: '' },
  saving: { type: Boolean, default: false },
  serverError: { type: String, default: '' },
})

defineEmits(['close', 'update:date', 'update:note', 'submit'])

const { t } = useI18n()

/**
 * The same rules the server keeps, checked here so the answer comes back
 * immediately rather than as a refused save. Editing had none of this: the
 * rules lived only in the dialogs that create a request.
 */
const dateError = computed(() => {
  const value = `${props.draft.requested_date || ''}`.trim()
  if (!value) return t(`${KEY}.errors.dateRequired`)

  const chosen = new Date(`${value}T00:00:00`)
  if (Number.isNaN(chosen.getTime())) return t(`${KEY}.errors.dateRequired`)

  const today = new Date()
  const midnight = new Date(today.getFullYear(), today.getMonth(), today.getDate())
  if (chosen <= midnight) return t(`${KEY}.errors.notFuture`)

  // A makeup is deliberately held on some other day; an apology is for a
  // particular sitting, so it has to land on that weekday.
  const expected = DAY_TO_INDEX[`${props.row?.lecture_day || ''}`.toLowerCase()]
  if (props.row?.type === 'apology' && expected !== undefined && chosen.getDay() !== expected) {
    return t(`${KEY}.errors.dayMismatch`, { day: props.lectureDayLabel || '—' })
  }
  return ''
})

const noteError = computed(() =>
  `${props.draft.note || ''}`.trim() ? '' : t(`${KEY}.errors.reasonRequired`),
)

const canSubmit = computed(() => !props.saving && !dateError.value && !noteError.value)
</script>

<style scoped>
.ed {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 15px;
}

.ed__about {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 5px;
  padding: 14px 16px;
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface-2);
}

.ed__type {
  justify-self: start;
  padding: 2px 10px;
  border-radius: var(--ot-r-pill);
  font-size: var(--ot-t-2xs);
  font-weight: 600;
}

.ed__type--apology {
  background: color-mix(in srgb, var(--ot-amber) 18%, transparent);
  color: #92400e;
}

.ed__type--makeup {
  background: color-mix(in srgb, var(--ot-cyan) 18%, transparent);
  color: #0e7490;
}

.ed__course {
  margin: 2px 0 0;
  font-size: var(--ot-t-md);
  font-weight: 600;
  color: var(--ot-text);
}

/* The day, the hours and the room are separate spans so the hours can be
   isolated; without a gap they ran together into one word. */
.ed__meta {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px 10px;
  margin: 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.ed__hint {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  margin: 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
  line-height: var(--ot-lh-snug);
}

.ed__hint i {
  flex: none;
  margin-top: 2px;
  font-size: 12px;
  color: var(--ot-text-faint);
}

.ed__field {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 6px;
}

.ed__label {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text);
}

.ed__input {
  width: 100%;
  padding: 10px 13px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-sm);
  color: var(--ot-text);
}

.ed__input--area {
  resize: vertical;
}

.ed__input:focus-visible {
  outline: none;
  border-color: var(--ot-border-strong);
  box-shadow: var(--ot-ring);
}

.ed__bad {
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: #be123c;
}

.ed__error {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  margin: 0;
  padding: 10px 13px;
  border: 1px solid color-mix(in srgb, var(--ot-danger) 28%, transparent);
  border-radius: var(--ot-r-md);
  background: color-mix(in srgb, var(--ot-danger) 7%, var(--ot-surface));
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: #be123c;
}

.ed__actions {
  display: flex;
  align-items: center;
  justify-content: flex-end;
  gap: 9px;
}

@media (max-width: 480px) {
  .ed__actions {
    flex-direction: column-reverse;
    align-items: stretch;
  }
}
</style>
