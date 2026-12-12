<template>
  <div class="lu">
    <ReportTotals :items="totalItems" />

    <p v-if="!rooms.length" class="lu__none">
      <i class="bi bi-eyedropper" aria-hidden="true"></i>
      {{ t(`${KEY}.labs.noLabs`) }}
    </p>

    <ul v-else class="rows">
      <li v-for="(room, index) in rooms" :key="room.id" class="row" :style="{ '--i': index }">
        <span class="row__name">{{ room.name }}</span>
        <span class="row__meter" :class="`is-${room.tone}`">
          <span class="row__fill" :style="{ '--w': `${percent(room.rate)}%` }"></span>
        </span>
        <span class="row__rate" dir="ltr">{{ percent(room.rate) }}<small>%</small></span>
        <span class="row__facts">
          <span class="row__fact">
            <span dir="ltr">{{ hours(room.hours) }}</span>
            {{ t(`${KEY}.labs.hours`) }}
          </span>
          <span class="row__fact">
            <span dir="ltr">{{ room.capacity }}</span>
            {{ t(`${KEY}.labs.seats`) }}
          </span>
          <span v-if="room.nonLabSessions" class="row__fact is-warn">
            <span dir="ltr">{{ room.nonLabSessions }}</span>
            {{ t(`${KEY}.labs.nonLab`) }}
          </span>
        </span>
      </li>
    </ul>

    <!-- Lab courses timetabled into rooms that are not labs: the report never
         used to look, and a lab course in a lecture hall cannot be taught. -->
    <section v-if="misplaced.length" class="miss">
      <h3 class="miss__title">
        <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
        {{ t(`${KEY}.labs.misplacedTitle`) }}
      </h3>
      <p class="miss__hint">{{ t(`${KEY}.labs.misplacedHint`) }}</p>
      <ul class="miss__list">
        <li v-for="(row, index) in misplaced" :key="row.id" class="mrow" :style="{ '--i': index }">
          <span class="mrow__code">
            {{ row.code }}
            <small>{{ row.course }}</small>
          </span>
          <span class="mrow__meta">
            <span v-if="row.section">{{ t(`${KEY}.labs.section`, { name: row.section }) }}</span>
            <span>{{ t(`common.days.${dayKey(row.day)}`) }}</span>
            <!-- Isolated, or the two clock runs read end-first in Arabic. -->
            <span dir="ltr">{{ row.start }}–{{ row.end }}</span>
            <span class="mrow__room">{{ row.room }}</span>
          </span>
        </li>
      </ul>
    </section>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import ReportTotals from '@/features/management-reports/ui/components/ReportTotals.vue'
import { dayKey, hours, percent } from '@/features/management-reports/lib/managementWeek'

const KEY = 'pages.managementReports'

const props = defineProps({
  rooms: { type: Array, default: () => [] },
  totals: { type: Object, default: null },
  misplaced: { type: Array, default: () => [] },
})

const { t } = useI18n()

const totalItems = computed(() => {
  const totals = props.totals ?? {}
  return [
    {
      key: 'rate',
      label: t(`${KEY}.labs.totals.rate`),
      value: `${percent(totals.rate)}%`,
      hint: `${hours(totals.lab_hours)} / ${hours(totals.available_hours)}`,
    },
    {
      key: 'rooms',
      label: t(`${KEY}.labs.totals.rooms`),
      value: `${totals.lab_rooms ?? 0}`,
      hint: t(`${KEY}.labs.totals.courses`, { count: totals.lab_courses ?? 0 }),
    },
    {
      key: 'misplaced',
      label: t(`${KEY}.labs.totals.misplaced`),
      value: `${totals.misplaced ?? 0}`,
      warn: Boolean(totals.misplaced),
    },
    {
      key: 'outsiders',
      label: t(`${KEY}.labs.totals.outsiders`),
      value: `${totals.outsiders ?? 0}`,
      hint: t(`${KEY}.labs.totals.outsidersHint`),
    },
  ]
})
</script>

<style scoped>
.lu {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 14px;
}

.lu__none {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  margin: 0;
  padding: 34px 16px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
}

.rows {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  margin: 0;
  padding: 0;
  list-style: none;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
  overflow: hidden;
}

.row {
  display: grid;
  grid-template-columns: minmax(0, 1.4fr) minmax(90px, 1fr) auto;
  grid-template-areas: 'name meter rate' 'facts facts facts';
  align-items: center;
  gap: 6px 14px;
  padding: 12px 16px;
  border-top: 1px solid var(--ot-border-soft);
  animation: row-in 460ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--i) * 45ms);
}

.row:first-child {
  border-top: none;
}

@keyframes row-in {
  from {
    opacity: 0;
    transform: translateY(6px);
  }
}

.row__name {
  grid-area: name;
  min-width: 0;
  font-size: var(--ot-t-sm);
  font-weight: 800;
  color: var(--ot-text);
}

.row__meter {
  grid-area: meter;
  height: 8px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  overflow: hidden;
}

.row__fill {
  display: block;
  width: var(--w);
  height: 100%;
  border-radius: var(--ot-r-pill);
  background: linear-gradient(90deg, var(--ot-cyan-soft), var(--ot-cyan));
  animation: fill-in 760ms var(--ot-ease-out) backwards;
}

@keyframes fill-in {
  from {
    width: 0;
  }
}

.row__meter.is-tight .row__fill {
  background: linear-gradient(90deg, var(--ot-amber), #f59e0b);
}

.row__meter.is-idle .row__fill {
  background: var(--ot-border-strong);
}

.row__rate {
  grid-area: rate;
  min-width: 44px;
  font-size: var(--ot-t-sm);
  font-weight: 800;
  text-align: end;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.row__rate small {
  font-size: 0.7em;
  color: var(--ot-text-faint);
}

.row__facts {
  grid-area: facts;
  display: flex;
  flex-wrap: wrap;
  gap: 3px 16px;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.row__fact span {
  font-weight: 800;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.row__fact.is-warn,
.row__fact.is-warn span {
  color: #92400e;
}

/* ---- Lab work in the wrong room ----------------------------------------- */

.miss {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 8px;
  padding: 14px 16px;
  border: 1px solid color-mix(in srgb, var(--ot-amber) 32%, transparent);
  border-radius: var(--ot-r-md);
  background: color-mix(in srgb, var(--ot-amber) 6%, var(--ot-surface));
}

.miss__title {
  display: flex;
  align-items: center;
  gap: 7px;
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 800;
  color: #92400e;
}

.miss__hint {
  margin: 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.miss__list {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  margin: 0;
  padding: 0;
  list-style: none;
}

.mrow {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 4px 14px;
  padding: 8px 0;
  border-top: 1px solid color-mix(in srgb, var(--ot-amber) 22%, transparent);
  animation: row-in 420ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--i) * 45ms);
}

.mrow:first-child {
  border-top: none;
}

.mrow__code {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 4px 8px;
  font-size: var(--ot-t-sm);
  font-weight: 800;
  color: var(--ot-text);
}

.mrow__code small {
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: var(--ot-text-muted);
}

.mrow__meta {
  display: flex;
  flex-wrap: wrap;
  gap: 3px 12px;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.mrow__room {
  font-weight: 800;
  color: #92400e;
}

@media (max-width: 640px) {
  .row {
    grid-template-columns: minmax(0, 1fr) auto;
    grid-template-areas: 'name rate' 'meter meter' 'facts facts';
  }
}

@media (prefers-reduced-motion: reduce) {
  .row,
  .row__fill,
  .mrow {
    animation: none;
  }
}
</style>
