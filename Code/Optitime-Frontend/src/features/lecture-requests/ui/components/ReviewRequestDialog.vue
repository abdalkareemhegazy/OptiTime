<template>
  <AppDialog :open="Boolean(row)" :title="t(`${KEY}.dialog.title`)" @close="$emit('close')">
    <div v-if="row" class="rv">
      <!-- What is being decided -->
      <div class="rv__about">
        <span class="rv__type" :class="`rv__type--${row.type}`">
          {{ t(`${KEY}.types.${row.type}`) }}
        </span>
        <p class="rv__course">{{ course }}</p>
        <p class="rv__meta">
          {{ row.instructor_name || t(`${KEY}.row.someone`) }}
          <span aria-hidden="true">·</span>
          {{ t(`${KEY}.row.requestedFor`, { date }) }}
          <span v-if="row.reason" class="reason-chip">
            <i :class="REASON_ICONS[row.reason]" aria-hidden="true"></i>
            {{ t(`pages.instructorWeeklySchedule.requests.reasons.${row.reason}`) }}
          </span>
        </p>
        <p v-if="row.proposal" class="proposal">
          <span>
            <i class="bi bi-clock" aria-hidden="true"></i>
            <b dir="ltr">{{ row.proposal.time }}</b>
          </span>
          <span>
            <i class="bi bi-door-open" aria-hidden="true"></i>
            {{ row.proposal.room || t(`${KEY}.row.anyRoom`) }}
          </span>
        </p>
        <p v-if="row.note" class="rv__note">{{ row.note }}</p>
      </div>

      <!-- The decision -->
      <div class="rv__choice" role="radiogroup" :aria-label="t(`${KEY}.dialog.decision`)">
        <button
          v-for="choice in CHOICES"
          :key="choice"
          type="button"
          class="pick"
          :class="[`pick--${choice}`, { 'is-on': draft.status === choice }]"
          role="radio"
          :aria-checked="draft.status === choice ? 'true' : 'false'"
          :disabled="saving"
          @click="$emit('update:status', choice)"
        >
          <i
            :class="choice === 'approved' ? 'bi bi-check2-circle' : 'bi bi-x-octagon'"
            aria-hidden="true"
          ></i>
          {{ t(`${KEY}.statuses.${choice}`) }}
        </button>
      </div>

      <label class="rv__field">
        <span class="rv__label">{{ t(`${KEY}.dialog.note`) }}</span>
        <textarea
          class="rv__input"
          rows="3"
          :disabled="saving"
          :placeholder="t(`${KEY}.dialog.notePlaceholder`)"
          :value="draft.review_note"
          @input="$emit('update:note', $event.target.value)"
        ></textarea>
        <span class="rv__hint">{{ t(`${KEY}.dialog.noteHint`) }}</span>
      </label>

      <p v-if="serverError" class="rv__error">
        <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
        {{ serverError }}
      </p>

      <div class="rv__actions">
        <AppActionButton :disabled="saving" variant="quiet" @click="$emit('close')">
          {{ t('common.actions.cancel') }}
        </AppActionButton>
        <AppActionButton
          :icon="draft.status === 'approved' ? 'bi bi-check2' : 'bi bi-x-lg'"
          :loading="saving"
          :variant="draft.status === 'approved' ? 'primary' : 'danger'"
          @click="$emit('submit')"
        >
          {{ saving ? t(`${KEY}.dialog.saving`) : t(`${KEY}.dialog.confirm.${draft.status}`) }}
        </AppActionButton>
      </div>
    </div>
  </AppDialog>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import AppActionButton from '@/components/common/AppActionButton.vue'
import AppDialog from '@/components/common/AppDialog.vue'

const KEY = 'pages.coordinatorLectureRequests'

const REASON_ICONS = {
  illness: 'bi bi-thermometer-half',
  official_duty: 'bi bi-briefcase',
  conference: 'bi bi-easel',
  family: 'bi bi-house-heart',
  other: 'bi bi-three-dots',
}

/** A waiting request is being answered, so only the two answers are offered. */
const CHOICES = ['approved', 'rejected']

defineProps({
  /** The request being decided, or null when the dialog is closed. */
  row: { type: Object, default: null },
  draft: { type: Object, default: () => ({ status: 'approved', review_note: '' }) },
  course: { type: String, default: '' },
  date: { type: String, default: '' },
  saving: { type: Boolean, default: false },
  serverError: { type: String, default: '' },
})

defineEmits(['close', 'update:status', 'update:note', 'submit'])

const { t } = useI18n()
</script>

<style scoped>
/* What a make-up proposes, and why a lecture is missed. */
.proposal {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px 10px;
  margin: 0;
  padding: 6px 10px;
  border-radius: var(--ot-r-md);
  background: color-mix(in srgb, var(--ot-brand-500) 7%, transparent);
  font-size: 0.78rem;
  font-weight: 700;
  color: var(--ot-brand-700, #4a32cf);
}

.proposal span {
  display: inline-flex;
  align-items: center;
  gap: 5px;
}

.proposal b {
  font-variant-numeric: tabular-nums;
}

.reason-chip {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  padding: 1px 8px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-2);
  border: 1px solid var(--ot-border);
  font-size: 0.68rem;
  font-weight: 800;
  color: var(--ot-text-soft);
}

.rv {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 16px;
}

/* ---- What is being decided ------------------------------------------------------ */

.rv__about {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 5px;
  padding: 14px 16px;
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface-2);
}

.rv__type {
  justify-self: start;
  padding: 2px 10px;
  border-radius: var(--ot-r-pill);
  font-size: 0.62rem;
  font-weight: 800;
}

.rv__type--apology {
  background: color-mix(in srgb, var(--ot-amber) 18%, transparent);
  color: #92400e;
}

.rv__type--makeup {
  background: color-mix(in srgb, var(--ot-cyan) 18%, transparent);
  color: #0e7490;
}

.rv__course {
  margin: 2px 0 0;
  font-size: var(--ot-t-md);
  font-weight: 800;
  color: var(--ot-text);
}

.rv__meta {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin: 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.rv__note {
  margin: 6px 0 0;
  padding-inline-start: 10px;
  border-inline-start: 2px solid var(--ot-border);
  font-size: var(--ot-t-xs);
  color: var(--ot-text);
  line-height: 1.6;
}

/* ---- The two answers ------------------------------------------------------------- */

.rv__choice {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 10px;
}

.pick {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  height: 46px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-sm);
  font-weight: 800;
  color: var(--ot-text-muted);
  cursor: pointer;
  transition:
    border-color var(--ot-d-fast) var(--ot-ease),
    background var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-fast) var(--ot-ease-spring);
}

.pick:hover:not(:disabled) {
  transform: translateY(-1px);
}

.pick:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.pick:disabled {
  cursor: not-allowed;
  opacity: 0.6;
}

.pick--approved.is-on {
  border-color: transparent;
  background: color-mix(in srgb, var(--ot-emerald) 16%, transparent);
  color: #047857;
}

.pick--rejected.is-on {
  border-color: transparent;
  background: color-mix(in srgb, var(--ot-danger) 13%, transparent);
  color: #be123c;
}

/* ---- The note --------------------------------------------------------------------- */

.rv__field {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 6px;
}

.rv__label {
  font-size: var(--ot-t-xs);
  font-weight: 800;
  color: var(--ot-text);
}

.rv__input {
  width: 100%;
  padding: 10px 13px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-sm);
  color: var(--ot-text);
  resize: vertical;
}

.rv__input:focus-visible {
  outline: none;
  border-color: var(--ot-border-strong);
  box-shadow: var(--ot-ring);
}

.rv__hint {
  font-size: 0.64rem;
  color: var(--ot-text-faint);
}

.rv__error {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  margin: 0;
  padding: 10px 13px;
  border: 1px solid color-mix(in srgb, var(--ot-danger) 28%, transparent);
  border-radius: var(--ot-r-md);
  background: color-mix(in srgb, var(--ot-danger) 7%, var(--ot-surface));
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: #be123c;
}

.rv__actions {
  display: flex;
  align-items: center;
  justify-content: flex-end;
  gap: 9px;
}

@media (max-width: 480px) {
  .rv__choice {
    grid-template-columns: minmax(0, 1fr);
  }

  .rv__actions {
    flex-direction: column-reverse;
    align-items: stretch;
  }
}

@media (prefers-reduced-motion: reduce) {
  .pick:hover:not(:disabled) {
    transform: none;
  }
}
</style>
