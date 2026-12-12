<template>
  <div class="ru">
    <ReportTotals :items="totalItems" />

    <p class="ru__scale">{{ t(`${KEY}.rooms.scale`, { hours: hours(perRoom) }) }}</p>

    <ul class="rows">
      <li v-for="(room, index) in rooms" :key="room.id" class="row" :style="{ '--i': index }">
        <span class="row__head">
          <span class="row__name">{{ room.name }}</span>
          <span class="chips">
            <span class="chip" :class="`is-${room.type}`">{{ typeLabel(room.type) }}</span>
            <span v-if="room.status !== 'available'" class="chip is-off">
              {{ statusLabel(room.status) }}
            </span>
            <span v-if="room.overCapacity" class="chip is-warn">
              {{ t(`${KEY}.rooms.tooSmall`, { count: room.overCapacity }) }}
            </span>
          </span>
        </span>

        <span class="row__meter" :class="`is-${room.tone}`">
          <span class="row__fill" :style="{ '--w': `${percent(room.rate)}%` }"></span>
        </span>

        <span class="row__rate" dir="ltr">{{ percent(room.rate) }}<small>%</small></span>

        <span class="row__facts">
          <span class="row__fact">
            <span dir="ltr">{{ hours(room.hours) }}</span>
            {{ t(`${KEY}.rooms.hours`) }}
          </span>
          <span class="row__fact">
            <span dir="ltr">{{ room.daysUsed }}/{{ room.daysOpen }}</span>
            {{ t(`${KEY}.rooms.days`) }}
          </span>
          <span class="row__fact">
            <span dir="ltr">{{ room.capacity }}</span>
            {{ t(`${KEY}.rooms.seats`) }}
          </span>
        </span>
      </li>
    </ul>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import ReportTotals from '@/features/management-reports/ui/components/ReportTotals.vue'
import { hours, percent } from '@/features/management-reports/lib/managementWeek'

const KEY = 'pages.managementReports'

const props = defineProps({
  rooms: { type: Array, default: () => [] },
  totals: { type: Object, default: null },
  /** Hours a single room could be booked for in a full teaching week. */
  perRoom: { type: Number, default: 0 },
})

const { t } = useI18n()

/** A closed set, so a raw column value never reaches the reader. */
function typeLabel(type) {
  const known = ['class', 'lab', 'hall']
  return t(`${KEY}.roomTypes.${known.includes(type) ? type : 'class'}`)
}

function statusLabel(status) {
  const known = ['available', 'maintenance', 'unavailable']
  return t(`${KEY}.roomStatuses.${known.includes(status) ? status : 'available'}`)
}

const totalItems = computed(() => {
  const totals = props.totals ?? {}
  return [
    {
      key: 'rate',
      label: t(`${KEY}.rooms.totals.rate`),
      value: `${percent(totals.occupancy_rate)}%`,
      hint: t(`${KEY}.rooms.totals.rateHint`),
    },
    {
      key: 'hours',
      label: t(`${KEY}.rooms.totals.hours`),
      value: `${hours(totals.booked_hours)} / ${hours(totals.available_hours)}`,
    },
    {
      key: 'used',
      label: t(`${KEY}.rooms.totals.used`),
      value: `${totals.used_rooms ?? 0} / ${totals.total_rooms ?? 0}`,
      hint: totals.idle_rooms ? t(`${KEY}.rooms.totals.idle`, { count: totals.idle_rooms }) : '',
      warn: Boolean(totals.idle_rooms),
    },
    {
      key: 'tight',
      label: t(`${KEY}.rooms.totals.tooSmall`),
      value: `${totals.over_capacity ?? 0}`,
      warn: Boolean(totals.over_capacity),
    },
  ]
})
</script>

<style scoped>
.ru {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 14px;
}

.ru__scale {
  margin: 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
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
  grid-template-areas: 'head meter rate' 'facts facts facts';
  align-items: center;
  gap: 6px 14px;
  padding: 12px 16px;
  border-top: 1px solid var(--ot-border-soft);
  animation: row-in 460ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--i) * 40ms);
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

.row__head {
  grid-area: head;
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 4px;
  min-width: 0;
}

.row__name {
  font-size: var(--ot-t-sm);
  font-weight: 800;
  color: var(--ot-text);
}

.chips {
  display: flex;
  flex-wrap: wrap;
  gap: 5px;
}

.chip {
  padding: 2px 8px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  font-size: 0.6rem;
  font-weight: 800;
  color: var(--ot-text-muted);
}

.chip.is-lab {
  background: color-mix(in srgb, var(--ot-cyan) 16%, transparent);
  color: #0e7490;
}

.chip.is-hall {
  background: color-mix(in srgb, var(--ot-violet) 15%, transparent);
  color: #7e22ce;
}

.chip.is-off {
  background: color-mix(in srgb, var(--ot-danger) 16%, transparent);
  color: #9f1239;
}

.chip.is-warn {
  background: color-mix(in srgb, var(--ot-amber) 20%, transparent);
  color: #92400e;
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
  background: linear-gradient(90deg, var(--ot-brand-400), var(--ot-brand-600));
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

@media (max-width: 640px) {
  .row {
    grid-template-columns: minmax(0, 1fr) auto;
    grid-template-areas: 'head rate' 'meter meter' 'facts facts';
  }
}

@media (prefers-reduced-motion: reduce) {
  .row,
  .row__fill {
    animation: none;
  }
}
</style>
