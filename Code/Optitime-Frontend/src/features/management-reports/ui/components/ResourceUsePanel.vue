<template>
  <div class="rs">
    <ReportTotals :items="totalItems" />

    <p class="rs__hint">{{ t(`${KEY}.resources.hint`) }}</p>

    <ul class="rows">
      <li
        v-for="(row, index) in resources"
        :key="row.id"
        class="row"
        :class="{ 'is-unused': row.rooms === 0 }"
        :style="{ '--i': index }"
      >
        <span class="row__head">
          <span class="row__name">{{ row.name }}</span>
          <span class="chips">
            <span v-if="row.status !== 'available'" class="chip is-off">
              {{ statusLabel(row.status) }}
            </span>
            <span v-if="row.location" class="chip">{{ row.location }}</span>
            <span v-if="row.rooms === 0" class="chip is-warn">
              {{ t(`${KEY}.resources.unused`) }}
            </span>
          </span>
        </span>

        <span class="row__meter">
          <span class="row__fill" :style="{ '--w': `${percent(row.share)}%` }"></span>
        </span>

        <span class="row__share" dir="ltr">{{ percent(row.share) }}<small>%</small></span>

        <span class="row__facts">
          <span class="row__fact">
            <span dir="ltr">{{ row.quantity }}</span>
            {{ t(`${KEY}.resources.quantity`) }}
          </span>
          <span class="row__fact">
            <span dir="ltr">{{ row.rooms }}</span>
            {{ t(`${KEY}.resources.rooms`) }}
          </span>
          <span class="row__fact">
            <span dir="ltr">{{ hours(row.hours) }}</span>
            {{ t(`${KEY}.resources.hours`) }}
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
  resources: { type: Array, default: () => [] },
  totals: { type: Object, default: null },
})

const { t } = useI18n()

/** A closed set, so a raw column value never reaches the reader. */
function statusLabel(status) {
  const known = ['available', 'maintenance', 'unavailable']
  return t(`${KEY}.resourceStatuses.${known.includes(status) ? status : 'available'}`)
}

const totalItems = computed(() => {
  const totals = props.totals ?? {}
  return [
    {
      key: 'resources',
      label: t(`${KEY}.resources.totals.resources`),
      value: `${totals.resources ?? 0}`,
      hint: t(`${KEY}.resources.totals.quantity`, { count: totals.quantity ?? 0 }),
    },
    {
      key: 'equipped',
      label: t(`${KEY}.resources.totals.equipped`),
      value: `${totals.rooms_equipped ?? 0} / ${totals.rooms_total ?? 0}`,
      hint: totals.rooms_bare
        ? t(`${KEY}.resources.totals.bare`, { count: totals.rooms_bare })
        : '',
      warn: Boolean(totals.rooms_bare),
    },
    {
      key: 'unused',
      label: t(`${KEY}.resources.totals.unused`),
      value: `${totals.unused ?? 0}`,
      warn: Boolean(totals.unused),
    },
    {
      key: 'unavailable',
      label: t(`${KEY}.resources.totals.unavailable`),
      value: `${totals.unavailable ?? 0}`,
      warn: Boolean(totals.unavailable),
    },
  ]
})
</script>

<style scoped>
.rs {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 14px;
}

.rs__hint {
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
  grid-template-areas: 'head meter share' 'facts facts facts';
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

.row.is-unused {
  background: color-mix(in srgb, var(--ot-amber) 5%, transparent);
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
  background: linear-gradient(90deg, var(--ot-emerald), var(--ot-cyan));
  animation: fill-in 760ms var(--ot-ease-out) backwards;
}

@keyframes fill-in {
  from {
    width: 0;
  }
}

.row__share {
  grid-area: share;
  min-width: 44px;
  font-size: var(--ot-t-sm);
  font-weight: 800;
  text-align: end;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.row__share small {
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
    grid-template-areas: 'head share' 'meter meter' 'facts facts';
  }
}

@media (prefers-reduced-motion: reduce) {
  .row,
  .row__fill {
    animation: none;
  }
}
</style>
