<template>
  <li class="mr" :class="[`mr--${row.status}`, { 'is-waiting': row.pending }]">
    <span class="mr__type" :class="`mr__type--${row.type}`">
      <i :class="TYPE_ICONS[row.type]" aria-hidden="true"></i>
      {{ t(`${KEY}.types.${row.type}`) }}
    </span>

    <div class="mr__body">
      <p class="mr__head">
        <span class="mr__course">{{ course }}</span>
        <span v-if="row.section_label" class="mr__section">{{ row.section_label }}</span>
        <span v-if="row.reason" class="reason-chip">
          <i :class="REASON_ICONS[row.reason]" aria-hidden="true"></i>
          {{ t(`pages.instructorWeeklySchedule.requests.reasons.${row.reason}`) }}
        </span>
      </p>

      <!-- Which lecture this is about, which the list never used to say -->
      <p class="mr__lecture">
        <i class="bi bi-calendar3-week" aria-hidden="true"></i>
        <template v-if="lecture.known">
          <span v-if="lecture.day">{{ lecture.day }}</span>
          <!-- Isolated, or the two clock runs are shown end-first in Arabic. -->
          <span v-if="lecture.time" dir="ltr">{{ lecture.time }}</span>
          <span v-if="lecture.room">{{ lecture.room }}</span>
        </template>
        <template v-else>{{ t(`${KEY}.row.noLecture`) }}</template>
      </p>

      <p class="mr__asked">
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

      <p v-if="row.note" class="mr__note">
        <i class="bi bi-chat-left-text" aria-hidden="true"></i>
        {{ row.note }}
      </p>

      <!-- What the coordinator said back: the reason a refusal makes sense -->
      <p v-if="row.reviewed && row.reviewNote" class="mr__reply">
        <i class="bi bi-reply" aria-hidden="true"></i>
        {{ row.reviewNote }}
      </p>

      <!-- Covered: a substitute teaches the lecture that day (Phase 6, step 9). -->
      <p v-if="row.status === 'covered' && row.cover?.substitute" class="mr__cover">
        <i class="bi bi-person-check" aria-hidden="true"></i>
        {{ t(`${KEY}.row.coveredBy`, { name: localName(row.cover.substitute) }) }}
      </p>
    </div>

    <div class="mr__side">
      <span class="mr__status" :class="`mr__status--${row.status}`">
        <i :class="STATUS_ICONS[row.status]" aria-hidden="true"></i>
        {{ t(`${KEY}.statuses.${row.status}`) }}
      </span>

      <span v-if="row.reviewed && reviewed" class="mr__when">
        {{ t(`${KEY}.row.reviewed`, { date: reviewed }) }}
      </span>

      <div v-if="row.pending && (canEdit || canDelete)" class="mr__acts">
        <button v-if="canEdit" type="button" class="act" @click="$emit('edit', row)">
          <i class="bi bi-pencil" aria-hidden="true"></i>
          {{ t(`${KEY}.row.edit`) }}
        </button>
        <button v-if="canDelete" type="button" class="act act--no" @click="$emit('delete', row)">
          <i class="bi bi-trash3" aria-hidden="true"></i>
          {{ t(`${KEY}.row.withdraw`) }}
        </button>
      </div>

      <!-- A decided request cannot be changed, and the row says so rather than
           showing buttons that would only be refused. -->
      <span v-else-if="row.reviewed" class="mr__locked">{{ t(`${KEY}.row.locked`) }}</span>
      <span v-else class="mr__waiting">{{ t(`${KEY}.row.awaiting`) }}</span>
    </div>
  </li>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import { STATUS_ICONS, TYPE_ICONS } from '@/features/lecture-requests/lib/lectureRequests'
import { localName } from '@/lib/names'

const KEY = 'pages.instructorLectureRequests'

const REASON_ICONS = {
  illness: 'bi bi-thermometer-half',
  official_duty: 'bi bi-briefcase',
  conference: 'bi bi-easel',
  family: 'bi bi-house-heart',
  other: 'bi bi-three-dots',
}

defineProps({
  /** A decorated request of the reader's own. */
  row: { type: Object, required: true },
  /** The course, already in the reader's language. */
  course: { type: String, default: '' },
  /** The date being asked for. */
  date: { type: String, default: '' },
  /** The lecture itself: day, hours and room. */
  lecture: { type: Object, default: () => ({}) },
  reviewed: { type: String, default: '' },
  canEdit: { type: Boolean, default: false },
  canDelete: { type: Boolean, default: false },
})

defineEmits(['edit', 'delete'])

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
.mr {
  display: flex;
  align-items: flex-start;
  gap: 14px;
  padding: 14px 18px;
  border-top: 1px solid var(--ot-border-soft);
}

.mr:first-child {
  border-top: none;
}

/* The ones still waiting are the ones a teacher can still act on. */
.mr.is-waiting {
  background: color-mix(in srgb, var(--ot-amber) 4%, transparent);
}

.mr:not(.is-waiting) .mr__body {
  opacity: 0.78;
}

.mr__type {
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

.mr__type i {
  font-size: 10px;
}

.mr__type--apology {
  background: color-mix(in srgb, var(--ot-amber) 18%, transparent);
  color: #92400e;
}

.mr__type--makeup {
  background: color-mix(in srgb, var(--ot-cyan) 18%, transparent);
  color: #0e7490;
}

.mr__body {
  flex: 1;
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 4px;
  min-width: 0;
}

.mr__head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  margin: 0;
}

.mr__course {
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text);
}

.mr__section {
  padding: 1px 8px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
  font-size: var(--ot-t-2xs);
  font-weight: 600;
}

.mr__lecture,
.mr__asked {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px;
  margin: 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.mr__lecture i,
.mr__asked i {
  font-size: 11px;
  color: var(--ot-text-faint);
}

.mr__note,
.mr__reply {
  display: flex;
  align-items: flex-start;
  gap: 7px;
  margin: 2px 0 0;
  font-size: var(--ot-t-xs);
  line-height: var(--ot-lh-snug);
  color: var(--ot-text-muted);
}

.mr__note i,
.mr__reply i {
  flex: none;
  margin-top: 2px;
  font-size: 11px;
  color: var(--ot-text-faint);
}

.mr__reply {
  padding-inline-start: 10px;
  border-inline-start: 2px solid var(--ot-border);
  color: var(--ot-text);
}

.mr__side {
  flex: none;
  display: grid;
  justify-items: end;
  gap: 7px;
  min-width: 0;
}

.mr__status {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 3px 11px;
  border-radius: var(--ot-r-pill);
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  white-space: nowrap;
}

.mr__status i {
  font-size: 11px;
}

.mr__status--pending {
  background: color-mix(in srgb, var(--ot-amber) 16%, transparent);
  color: #92400e;
}

.mr__status--approved {
  background: color-mix(in srgb, var(--ot-emerald) 16%, transparent);
  color: #047857;
}

.mr__status--covered {
  background: color-mix(in srgb, var(--ot-emerald) 16%, transparent);
  color: #047857;
}

.mr__cover {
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

.mr__status--rejected {
  background: color-mix(in srgb, var(--ot-danger) 14%, transparent);
  color: #be123c;
}

.mr__when,
.mr__waiting,
.mr__locked {
  font-size: var(--ot-t-2xs);
  color: var(--ot-text-faint);
  white-space: nowrap;
}

.mr__acts {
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
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    border-color var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-fast) var(--ot-ease-spring);
}

.act i {
  font-size: 11px;
}

.act:hover {
  transform: translateY(-1px);
  border-color: var(--ot-border-strong);
  color: var(--ot-text);
}

.act:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.act--no {
  border-color: color-mix(in srgb, var(--ot-danger) 30%, transparent);
  color: #be123c;
}

.act--no:hover {
  background: color-mix(in srgb, var(--ot-danger) 8%, transparent);
  border-color: var(--ot-danger);
  color: #be123c;
}

@media (max-width: 720px) {
  .mr {
    flex-wrap: wrap;
    padding: 14px;
  }

  .mr__side {
    width: 100%;
    justify-items: start;
  }

  .mr__acts {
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
