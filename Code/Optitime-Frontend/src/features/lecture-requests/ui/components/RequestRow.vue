<template>
  <li class="rr" :class="[`rr--${row.status}`, { 'is-waiting': row.pending }]">
    <span class="rr__type" :class="`rr__type--${row.type}`">
      <i :class="TYPE_ICONS[row.type]" aria-hidden="true"></i>
      {{ t(`${KEY}.types.${row.type}`) }}
    </span>

    <div class="rr__body">
      <p class="rr__head">
        <span class="rr__course">{{ course }}</span>
        <span v-if="row.section_label" class="rr__section">{{ row.section_label }}</span>
        <span v-if="row.reason" class="reason-chip">
          <i :class="REASON_ICONS[row.reason]" aria-hidden="true"></i>
          {{ t(`pages.instructorWeeklySchedule.requests.reasons.${row.reason}`) }}
        </span>
      </p>

      <p class="rr__who">
        <i class="bi bi-person" aria-hidden="true"></i>
        {{ row.instructor_name || t(`${KEY}.row.someone`) }}
        <span class="rr__sep" aria-hidden="true">·</span>
        <i class="bi bi-calendar-event" aria-hidden="true"></i>
        {{ t(`${KEY}.row.requestedFor`, { date }) }}
      </p>

      <!-- What the make-up proposes: its hours and where. -->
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

      <p v-if="row.note" class="rr__note">
        <i class="bi bi-chat-left-text" aria-hidden="true"></i>
        {{ row.note }}
      </p>

      <p v-if="row.reviewed && row.reviewNote" class="rr__reply">
        <i class="bi bi-reply" aria-hidden="true"></i>
        {{ row.reviewNote }}
      </p>

      <!-- Covered: who teaches the lecture now, or that nobody does any more (step 9). -->
      <p v-if="row.status === 'covered' && !row.coverLost" class="rr__cover">
        <i class="bi bi-person-check" aria-hidden="true"></i>
        {{ t(`${KEY}.row.coveredBy`, { name: localName(row.cover?.substitute) }) }}
      </p>
      <p v-else-if="row.coverLost" class="rr__cover is-lost">
        <i class="bi bi-person-exclamation" aria-hidden="true"></i>
        {{
          row.cover?.sitting_status === 'cancelled'
            ? t(`${KEY}.row.calledOff`)
            : t(`${KEY}.row.coverLost`)
        }}
      </p>

      <!-- An apology still to be decided: the teachers free to stand in. -->
      <ApologySubstitutes
        v-if="row.canCover && canReview"
        :assigning="assigning"
        :can-assign="true"
        compact
        :request-id="row.id"
        :state="subs"
        @assign="(id, name) => $emit('assign', row, id, name)"
        @more="$emit('review', row, 'approved')"
        @retry="$emit('retry', row)"
      />
    </div>

    <div class="rr__side">
      <span class="rr__status" :class="`rr__status--${row.status}`">
        <i :class="STATUS_ICONS[row.status]" aria-hidden="true"></i>
        {{ t(`${KEY}.statuses.${row.status}`) }}
      </span>

      <span v-if="row.reviewed && reviewed" class="rr__when">
        {{ t(`${KEY}.row.reviewed`, { date: reviewed }) }}
      </span>

      <div v-if="row.pending && canReview" class="rr__acts">
        <button type="button" class="act act--yes" @click="$emit('review', row, 'approved')">
          <i class="bi bi-check2" aria-hidden="true"></i>
          {{ row.type === 'apology' ? t(`${KEY}.row.approveApology`) : t(`${KEY}.row.approve`) }}
        </button>
        <button type="button" class="act act--no" @click="$emit('review', row, 'rejected')">
          <i class="bi bi-x-lg" aria-hidden="true"></i>
          {{ t(`${KEY}.row.reject`) }}
        </button>
      </div>

      <div
        v-else-if="row.coverLost && canReview && row.cover?.sitting_status !== 'cancelled'"
        class="rr__acts"
      >
        <button type="button" class="act act--no" @click="$emit('review', row, 'approved')">
          <i class="bi bi-x-octagon" aria-hidden="true"></i>
          {{ t(`${KEY}.row.callOff`) }}
        </button>
      </div>

      <span v-else-if="row.pending" class="rr__waiting">{{ t(`${KEY}.row.awaiting`) }}</span>
    </div>
  </li>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import { STATUS_ICONS, TYPE_ICONS } from '@/features/lecture-requests/lib/lectureRequests'
import ApologySubstitutes from '@/features/lecture-requests/ui/components/ApologySubstitutes.vue'
import { localName } from '@/lib/names'

const KEY = 'pages.coordinatorLectureRequests'

const REASON_ICONS = {
  illness: 'bi bi-thermometer-half',
  official_duty: 'bi bi-briefcase',
  conference: 'bi bi-easel',
  family: 'bi bi-house-heart',
  other: 'bi bi-three-dots',
}

defineProps({
  /** A decorated request. */
  row: { type: Object, required: true },
  /** The course, already in the reader's language. */
  course: { type: String, default: '' },
  date: { type: String, default: '' },
  reviewed: { type: String, default: '' },
  canReview: { type: Boolean, default: false },
  /** The substitutes offered for an apology: `{ loading, error, data }`. */
  subs: { type: Object, default: null },
  /** "request:teacher" being assigned. */
  assigning: { type: String, default: '' },
})

defineEmits(['review', 'assign', 'retry'])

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
  font-size: var(--ot-t-sm);
  font-weight: 600;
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
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-soft);
}

/* Rows share one anatomy, separated by hairlines rather than boxed one by one. */
.rr {
  display: flex;
  align-items: flex-start;
  gap: 14px;
  padding: 14px 18px;
  border-top: 1px solid var(--ot-border-soft);
}

.rr:first-child {
  border-top: none;
}

/* The ones still waiting are the work; the rest is the record of it. */
.rr.is-waiting {
  background: color-mix(in srgb, var(--ot-amber) 4%, transparent);
}

.rr:not(.is-waiting) .rr__body {
  opacity: 0.78;
}

/* ---- What kind of request ------------------------------------------------------ */

.rr__type {
  flex: none;
  display: inline-flex;
  align-items: center;
  gap: 5px;
  margin-top: 2px;
  padding: 3px 10px;
  border-radius: var(--ot-r-pill);
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  white-space: nowrap;
}

.rr__type i {
  font-size: 10px;
}

.rr__type--apology {
  background: color-mix(in srgb, var(--ot-amber) 18%, transparent);
  color: #92400e;
}

.rr__type--makeup {
  background: color-mix(in srgb, var(--ot-cyan) 18%, transparent);
  color: #0e7490;
}

/* ---- What was asked ------------------------------------------------------------- */

.rr__body {
  flex: 1;
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 4px;
  min-width: 0;
}

.rr__head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  margin: 0;
}

.rr__course {
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text);
}

.rr__section {
  padding: 1px 8px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
  font-size: var(--ot-t-2xs);
  font-weight: 600;
}

.rr__who {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px;
  margin: 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.rr__who i {
  font-size: 11px;
  color: var(--ot-text-faint);
}

.rr__sep {
  color: var(--ot-border-strong);
}

.rr__note,
.rr__reply {
  display: flex;
  align-items: flex-start;
  gap: 7px;
  margin: 2px 0 0;
  font-size: var(--ot-t-xs);
  line-height: var(--ot-lh-snug);
  color: var(--ot-text-muted);
}

.rr__note i,
.rr__reply i {
  flex: none;
  margin-top: 2px;
  font-size: 11px;
  color: var(--ot-text-faint);
}

.rr__reply {
  padding-inline-start: 10px;
  border-inline-start: 2px solid var(--ot-border);
  color: var(--ot-text);
}

/* ---- Where it stands ------------------------------------------------------------ */

.rr__side {
  flex: none;
  display: grid;
  justify-items: end;
  gap: 7px;
  min-width: 0;
}

.rr__status {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 3px 11px;
  border-radius: var(--ot-r-pill);
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  white-space: nowrap;
}

.rr__status i {
  font-size: 11px;
}

.rr__status--pending {
  background: color-mix(in srgb, var(--ot-amber) 16%, transparent);
  color: #92400e;
}

.rr__status--approved {
  background: color-mix(in srgb, var(--ot-emerald) 16%, transparent);
  color: #047857;
}

.rr__status--covered {
  background: color-mix(in srgb, #059669 12%, transparent);
  color: #047857;
}

.rr__cover {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  justify-self: start;
  margin: 0;
  padding: 3px 10px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, #059669 10%, transparent);
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: #047857;
}

.rr__cover.is-lost {
  background: color-mix(in srgb, #d97706 12%, transparent);
  color: #92400e;
}

.rr__status--rejected {
  background: color-mix(in srgb, var(--ot-danger) 14%, transparent);
  color: #be123c;
}

.rr__when,
.rr__waiting {
  font-size: var(--ot-t-2xs);
  color: var(--ot-text-faint);
  white-space: nowrap;
}

.rr__acts {
  display: flex;
  align-items: center;
  gap: 7px;
}

.act {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  height: 30px;
  padding: 0 12px;
  border: 1px solid transparent;
  border-radius: var(--ot-r-pill);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-fast) var(--ot-ease-spring);
}

.act i {
  font-size: 11px;
}

.act:hover {
  transform: translateY(-1px);
}

.act:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.act--yes {
  background: color-mix(in srgb, var(--ot-emerald) 14%, transparent);
  color: #047857;
}

.act--yes:hover {
  background: color-mix(in srgb, var(--ot-emerald) 22%, transparent);
}

.act--no {
  background: color-mix(in srgb, var(--ot-danger) 11%, transparent);
  color: #be123c;
}

.act--no:hover {
  background: color-mix(in srgb, var(--ot-danger) 18%, transparent);
}

@media (max-width: 720px) {
  .rr {
    flex-wrap: wrap;
    padding: 14px;
  }

  .rr__side {
    width: 100%;
    justify-items: start;
  }

  .rr__acts {
    width: 100%;
  }

  .act {
    flex: 1;
    justify-content: center;
  }
}

@media (prefers-reduced-motion: reduce) {
  .act:hover {
    transform: none;
  }
}
</style>
