<template>
  <div class="cp">
    <p v-if="!findings.length" class="cp__clear">
      <i class="bi bi-shield-check" aria-hidden="true"></i>
      {{ t(`${KEY}.compliance.clear`, { count: totals?.checked ?? 0 }) }}
    </p>

    <template v-else>
      <ReportTotals :items="totalItems" />

      <section v-for="(group, gi) in findings" :key="group.type" class="grp" :style="{ '--g': gi }">
        <header class="grp__head">
          <span class="grp__icon"><i :class="iconFor(group.type)" aria-hidden="true"></i></span>
          <span class="grp__text">
            <h3 class="grp__title">{{ label(group.type, 'title') }}</h3>
            <p class="grp__hint">{{ label(group.type, 'hint') }}</p>
          </span>
          <span class="grp__count" dir="ltr">{{ group.count }}</span>
        </header>

        <ul class="vlist">
          <li
            v-for="(row, index) in group.rows"
            :key="`${row.type}-${row.day}-${row.start}-${index}`"
            class="vrow"
            :style="{ '--i': index }"
          >
            <span class="vrow__when">
              <span class="vrow__day">{{ t(`common.days.${dayKey(row.day)}`) }}</span>
              <!-- Isolated, or the two clock runs read end-first in Arabic. -->
              <span class="vrow__time" dir="ltr">{{ row.start }}–{{ row.end }}</span>
            </span>

            <span class="vrow__subject">{{ subjectOf(row) }}</span>

            <ul class="vrow__sessions">
              <li v-for="session in row.sessions" :key="session.id" class="sess">
                <span class="sess__code">{{ session.code }}</span>
                <span class="sess__course">{{ session.course }}</span>
                <span v-if="session.section" class="sess__part">
                  {{ t(`${KEY}.compliance.section`, { name: session.section }) }}
                </span>
                <span v-if="session.room" class="sess__part">{{ session.room }}</span>
                <span v-if="session.instructor" class="sess__part">{{ session.instructor }}</span>
                <span class="sess__part" dir="ltr">{{ session.start }}–{{ session.end }}</span>
              </li>
            </ul>
          </li>
        </ul>
      </section>
    </template>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import ReportTotals from '@/features/management-reports/ui/components/ReportTotals.vue'
import { dayKey } from '@/features/management-reports/lib/managementWeek'

const KEY = 'pages.managementReports'

/** Every kind the sweep can report; anything else is named generically. */
const KNOWN = ['room_overlap', 'instructor_overlap', 'over_capacity', 'off_frame', 'flagged']

const ICONS = Object.freeze({
  room_overlap: 'bi bi-door-closed',
  instructor_overlap: 'bi bi-person-exclamation',
  over_capacity: 'bi bi-people',
  off_frame: 'bi bi-calendar-x',
  flagged: 'bi bi-flag',
})

const props = defineProps({
  /** Violations grouped by kind, the commonest first. */
  findings: { type: Array, default: () => [] },
  totals: { type: Object, default: null },
})

const { t } = useI18n()

function iconFor(type) {
  return ICONS[type] ?? 'bi bi-exclamation-diamond'
}

function label(type, part) {
  return t(`${KEY}.compliance.types.${KNOWN.includes(type) ? type : 'unknown'}.${part}`)
}

/**
 * What clashed, said rather than numbered.
 *
 * The report used to answer with the ids of the two rows involved, which tells
 * a reader nothing at all about their own timetable.
 */
function subjectOf(row) {
  if (row.subject.kind === 'capacity') {
    return t(`${KEY}.compliance.subjects.capacity`, {
      needed: row.subject.needed ?? 0,
      available: row.subject.available ?? 0,
    })
  }
  if (row.subject.kind === 'frame') {
    return t(`${KEY}.compliance.subjects.frame`, { frame: row.subject.name })
  }
  if (row.subject.kind === 'flag') {
    return t(`${KEY}.compliance.subjects.flag`)
  }
  if (row.subject.kind === 'instructor') {
    return t(`${KEY}.compliance.subjects.instructor`, { name: row.subject.name })
  }
  return t(`${KEY}.compliance.subjects.room`, { name: row.subject.name })
}

const totalItems = computed(() => {
  const totals = props.totals ?? {}
  const byType = totals.by_type ?? {}
  const worst = Object.keys(byType)[0] ?? ''
  return [
    {
      key: 'violations',
      label: t(`${KEY}.compliance.totals.violations`),
      value: `${totals.violations ?? 0}`,
      warn: Boolean(totals.violations),
    },
    {
      key: 'checked',
      label: t(`${KEY}.compliance.totals.checked`),
      value: `${totals.checked ?? 0}`,
    },
    {
      key: 'kinds',
      label: t(`${KEY}.compliance.totals.kinds`),
      value: `${Object.keys(byType).length}`,
    },
    {
      key: 'worst',
      label: t(`${KEY}.compliance.totals.worst`),
      value: worst ? label(worst, 'title') : '—',
      text: true,
    },
  ]
})
</script>

<style scoped>
.cp {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 14px;
}

.cp__clear {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 9px;
  margin: 0;
  padding: 44px 18px;
  border: 1px solid color-mix(in srgb, var(--ot-emerald) 28%, transparent);
  border-radius: var(--ot-r-md);
  background: color-mix(in srgb, var(--ot-emerald) 7%, var(--ot-surface));
  font-size: var(--ot-t-sm);
  font-weight: 700;
  color: #047857;
  text-align: center;
}

.grp {
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
  overflow: hidden;
  animation: grp-in 500ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--g) * 70ms);
}

@keyframes grp-in {
  from {
    opacity: 0;
    transform: translateY(8px);
  }
}

.grp__head {
  display: flex;
  align-items: center;
  gap: 11px;
  padding: 13px 16px;
  background: color-mix(in srgb, var(--ot-amber) 6%, transparent);
  border-bottom: 1px solid var(--ot-border-soft);
}

.grp__icon {
  flex: none;
  display: grid;
  place-items: center;
  width: 32px;
  height: 32px;
  border-radius: var(--ot-r-sm);
  background: color-mix(in srgb, var(--ot-amber) 18%, transparent);
  color: #92400e;
  font-size: 14px;
}

.grp__text {
  flex: 1 1 auto;
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 1px;
  min-width: 0;
}

.grp__title {
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 800;
  color: var(--ot-text);
}

.grp__hint {
  margin: 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.grp__count {
  flex: none;
  min-width: 32px;
  padding: 3px 10px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, var(--ot-amber) 22%, transparent);
  font-size: var(--ot-t-xs);
  font-weight: 800;
  text-align: center;
  color: #92400e;
  font-variant-numeric: tabular-nums;
}

.vlist {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  margin: 0;
  padding: 0;
  list-style: none;
}

.vrow {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 6px;
  padding: 12px 16px;
  border-top: 1px solid var(--ot-border-soft);
  animation: row-in 440ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--i) * 45ms);
}

.vrow:first-child {
  border-top: none;
}

@keyframes row-in {
  from {
    opacity: 0;
    transform: translateY(6px);
  }
}

.vrow__when {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 3px 10px;
}

.vrow__day {
  font-size: var(--ot-t-sm);
  font-weight: 800;
  color: var(--ot-text);
}

.vrow__time {
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: var(--ot-text-muted);
  font-variant-numeric: tabular-nums;
}

.vrow__subject {
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: #92400e;
}

.vrow__sessions {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 4px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.sess {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 3px 10px;
  padding: 7px 11px;
  border-radius: var(--ot-r-sm);
  background: var(--ot-surface-3);
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.sess__code {
  font-weight: 800;
  color: var(--ot-text);
}

.sess__course {
  font-weight: 700;
  color: var(--ot-text);
}

.sess__part {
  font-variant-numeric: tabular-nums;
}

@media (prefers-reduced-motion: reduce) {
  .grp,
  .vrow {
    animation: none;
  }
}
</style>
