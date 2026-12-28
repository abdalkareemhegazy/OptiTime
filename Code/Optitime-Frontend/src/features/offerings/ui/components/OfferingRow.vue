<template>
  <li
    class="or"
    :class="[`is-${row.status}`, { 'is-attention': row.attention }]"
    :style="{ '--i': Math.min(index, 14) }"
  >
    <span class="or__code" dir="ltr">{{ row.code }}</span>

    <div class="or__course">
      <p class="or__name">
        <!-- Stretched over the row, so it opens from anywhere. -->
        <button type="button" class="or__open" @click="$emit('open')">
          {{ row.courseName }}
        </button>
      </p>
      <span class="or__meta">
        <span v-if="row.departmentName">{{ row.departmentName }}</span>
        <span v-if="row.course?.level" class="or__level">
          {{ t(`${KEY}.row.year`, { year: row.course.level }) }}
        </span>
      </span>
    </div>

    <div class="or__status">
      <span class="or__chip" :class="`is-${row.status}`">
        <i :class="STATUS_ICONS[row.status]" aria-hidden="true"></i>
        {{ t(`${KEY}.status.${row.status}`) }}
      </span>
      <small v-if="shownSource(row)" class="or__source">
        <i :class="SOURCE_ICONS[row.source] ?? SOURCE_ICONS.manual" aria-hidden="true"></i>
        {{ t(`${KEY}.source.${row.source}`) }}
      </small>
    </div>

    <div class="or__students">
      <span class="or__count">
        <strong>{{ row.expected }}</strong>
        <small>{{ t(`${KEY}.row.expected`) }}</small>
      </span>
      <span
        v-if="row.estimate && row.expected"
        class="or__bar"
        role="img"
        :aria-label="t(`${KEY}.row.barLabel`, { plan: row.planStudents, returning: row.returning })"
      >
        <span class="or__fill is-plan" :style="{ '--w': share(row.planStudents) }"></span>
        <span class="or__fill is-returning" :style="{ '--w': share(row.returning) }"></span>
      </span>
    </div>

    <div class="or__sections">
      <span
        v-for="kind in KINDS"
        :key="kind"
        class="or__pill"
        :class="[
          `is-${kind}`,
          { 'is-short': row.missing[kind] > 0, 'is-zero': !row.planned[kind] },
        ]"
        :title="
          row.missing[kind] > 0
            ? t(`${KEY}.row.missing`, { count: row.missing[kind], existing: row.existing[kind] })
            : ''
        "
      >
        <i :class="kind === 'theory' ? 'bi bi-easel' : 'bi bi-pc-display'" aria-hidden="true"></i>
        {{ t(`${KEY}.kinds.${kind}`) }}
        <b>{{ row.planned[kind] }}</b>
      </span>
    </div>

    <div class="or__flags">
      <span v-for="flag in shownFlags" :key="flag" class="or__flag" :class="`is-${flag}`">
        <i :class="FLAG_ICONS[flag]" aria-hidden="true"></i>
        {{ t(`${KEY}.flags.${flag}`) }}
      </span>
      <span v-if="row.notes" class="or__flag is-note" :title="t(`${KEY}.row.hasNotes`)">
        <i class="bi bi-chat-left-text" aria-hidden="true"></i>
      </span>
    </div>
  </li>
</template>

<script setup>
/**
 * One course offered in the term: where its figures stand, the students it
 * is expected to draw (from the plans, and returning after a failure), the
 * sections planned for it, and what is worth a look.
 */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  FLAG_ICONS,
  KEY,
  shownSource,
  SOURCE_ICONS,
  STATUS_ICONS,
} from '@/features/offerings/lib/offerings'

const KINDS = ['theory', 'lab']

const props = defineProps({
  row: { type: Object, required: true },
  index: { type: Number, default: 0 },
})

defineEmits(['open'])

const { t } = useI18n()

// The source already says "from the catalogue" and "returning students" show in the bar.
const shownFlags = computed(() =>
  props.row.flags.filter((flag) => !['catalogue', 'repeaters'].includes(flag)),
)

function share(part) {
  const total = props.row.expected
  return total > 0 ? `${Math.round((Math.min(part, total) / total) * 100)}%` : '0%'
}
</script>

<style scoped>
.or {
  position: relative;
  display: grid;
  grid-template-columns:
    74px minmax(170px, 1.6fr) minmax(110px, 0.8fr) minmax(120px, 0.9fr) minmax(140px, 1fr)
    minmax(110px, 1fr);
  align-items: center;
  gap: 12px;
  padding: 11px 18px;
  border-top: 1px solid var(--ot-border-soft);
  transition: background var(--ot-d-fast) var(--ot-ease);
  animation: ot-settle 420ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--i) * 26ms);
}

.or:first-child {
  border-top: none;
}

.or:hover {
  background: color-mix(in srgb, var(--ot-brand-500) 4%, var(--ot-surface));
}

.or.is-attention::before {
  content: '';
  position: absolute;
  inset-block: 0;
  inset-inline-start: 0;
  width: 3px;
  background: var(--ot-amber);
}

.or.is-cancelled {
  opacity: 0.62;
}

.or__code {
  display: grid;
  place-items: center;
  height: 34px;
  padding: 0 8px;
  border-radius: 10px;
  background: linear-gradient(135deg, #eef2ff, #e0e7ff);
  color: #3730a3;
  font-family: ui-monospace, 'SFMono-Regular', Menlo, Consolas, monospace;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  letter-spacing: var(--ot-track-wide);
  white-space: nowrap;
}

.or.is-confirmed .or__code {
  background: linear-gradient(135deg, #ecfdf5, #d1fae5);
  color: #047857;
}

.or.is-cancelled .or__code {
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
  text-decoration: line-through;
}

.or__course {
  display: grid;
  gap: 2px;
  min-width: 0;
}

.or__name {
  margin: 0;
  min-width: 0;
}

.or__open {
  max-width: 100%;
  padding: 0;
  border: none;
  background: none;
  font: inherit;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text);
  text-align: start;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
  cursor: pointer;
}

.or__open::after {
  content: '';
  position: absolute;
  inset: 0;
  z-index: 1;
}

.or__open:focus-visible {
  outline: none;
  text-decoration: underline;
}

.or__meta {
  display: flex;
  align-items: center;
  gap: 8px;
  min-width: 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.or__level {
  padding: 1px 7px;
  border-radius: 6px;
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
  font-size: var(--ot-t-2xs);
  font-weight: 600;
}

.or__status {
  display: grid;
  gap: 4px;
  justify-items: start;
  min-width: 0;
}

.or__chip {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  height: 24px;
  padding: 0 10px;
  border-radius: var(--ot-r-pill);
  font-size: var(--ot-t-xs);
  font-weight: 600;
  white-space: nowrap;
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
}

.or__chip.is-draft {
  background: color-mix(in srgb, var(--ot-amber) 18%, transparent);
  color: #92400e;
}

.or__chip.is-confirmed {
  background: color-mix(in srgb, var(--ot-emerald) 15%, transparent);
  color: #047857;
}

.or__source {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: var(--ot-text-faint);
  white-space: nowrap;
}

.or__students {
  display: grid;
  gap: 5px;
  min-width: 0;
}

.or__count {
  display: flex;
  align-items: baseline;
  gap: 6px;
  white-space: nowrap;
}

.or__count strong {
  font-size: var(--ot-t-lg);
  font-weight: 700;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.or__count small {
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: var(--ot-text-faint);
}

.or__bar {
  display: flex;
  height: 6px;
  border-radius: 99px;
  background: var(--ot-surface-3);
  overflow: hidden;
}

.or__fill {
  width: var(--w);
  transition: width var(--ot-d-slow) var(--ot-ease-out);
}

.or__fill.is-plan {
  background: linear-gradient(90deg, #818cf8, #4f46e5);
}

.or__fill.is-returning {
  background: linear-gradient(90deg, #fbbf24, #d97706);
}

.or__sections {
  display: flex;
  flex-wrap: wrap;
  gap: 5px;
  min-width: 0;
}

.or__pill {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  height: 26px;
  padding: 0 9px;
  border: 1px solid var(--ot-border);
  border-radius: 9px;
  background: var(--ot-surface);
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
  white-space: nowrap;
}

.or__pill b {
  font-weight: 700;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.or__pill.is-zero {
  opacity: 0.5;
}

.or__pill.is-short {
  border-color: color-mix(in srgb, var(--ot-amber) 55%, transparent);
  background: color-mix(in srgb, var(--ot-amber) 10%, var(--ot-surface));
  color: #92400e;
}

.or__flags {
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
  min-width: 0;
}

.or__flag {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  height: 22px;
  padding: 0 8px;
  border-radius: var(--ot-r-pill);
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  white-space: nowrap;
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
}

.or__flag.is-not_estimated,
.or__flag.is-gap,
.or__flag.is-no_students {
  background: color-mix(in srgb, var(--ot-amber) 18%, transparent);
  color: #92400e;
}

.or__flag.is-adjusted {
  background: color-mix(in srgb, var(--ot-violet) 13%, transparent);
  color: #6d28d9;
}

.or__flag.is-note {
  background: color-mix(in srgb, var(--ot-cyan) 14%, transparent);
  color: #0e7490;
}

@media (max-width: 1180px) {
  .or {
    grid-template-columns: 74px minmax(0, 1fr) auto;
    grid-template-areas:
      'code course status'
      '. students students'
      '. sections sections'
      '. flags flags';
    gap: 6px 12px;
  }

  .or__code {
    grid-area: code;
  }

  .or__course {
    grid-area: course;
  }

  .or__status {
    grid-area: status;
    justify-items: end;
  }

  .or__students {
    grid-area: students;
    grid-template-columns: auto minmax(0, 1fr);
    align-items: center;
    gap: 10px;
  }

  .or__sections {
    grid-area: sections;
  }

  .or__flags {
    grid-area: flags;
  }

  .or__flags:empty {
    display: none;
  }
}

@media (max-width: 420px) {
  .or {
    grid-template-columns: minmax(0, 1fr) auto;
    grid-template-areas:
      'code status'
      'course course'
      'students students'
      'sections sections'
      'flags flags';
    padding: 12px 14px;
  }

  .or__code {
    justify-self: start;
  }
}

@media (prefers-reduced-motion: reduce) {
  .or {
    animation: none;
  }
}
</style>
