<template>
  <div class="wk">
    <!-- One study day, drawn to scale; every study day has this shape. -->
    <div class="wk__strip" role="img" :aria-label="stripLabel">
      <span
        v-for="(slot, index) in shape.slots"
        :key="slot.start"
        class="wk__slot"
        :class="{ 'is-blocked': slot.blocked }"
        :style="{ '--i': index }"
        :title="`${slot.start} – ${slot.end}`"
      ></span>
      <p v-if="!shape.slots.length" class="wk__none">{{ t(`${KEY}.week.noSlots`) }}</p>
    </div>

    <ul class="wk__facts">
      <li v-for="fact in facts" :key="fact.key">
        <strong>{{ fact.value }}</strong>
        <span>{{ fact.label }}</span>
      </li>
    </ul>

    <!-- Does the week hold what has been planned into it -->
    <div v-if="capacity.needed > 0" class="wk__fit" :class="{ 'is-short': capacity.short }">
      <div class="wk__meter">
        <span class="wk__fill" :style="{ '--pct': `${fillPercent}%` }"></span>
      </div>
      <p class="wk__verdict">
        <i
          :class="capacity.short ? 'bi bi-exclamation-triangle-fill' : 'bi bi-check2-circle'"
          aria-hidden="true"
        ></i>
        <span>
          <strong>{{ t(`${KEY}.week.fits`, { placements: capacity.hours }) }}</strong>
          {{
            capacity.short
              ? t(`${KEY}.week.short`, { count: Math.round(capacity.needed - capacity.hours) })
              : t(`${KEY}.week.room`, { count: capacity.needed })
          }}
        </span>
      </p>
    </div>
    <p v-else class="wk__quiet">{{ t(`${KEY}.week.nothingPlanned`) }}</p>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

const KEY = 'pages.dashboard.coordinator'

const props = defineProps({
  /** The week shape: start times, days and the hours they make. */
  shape: { type: Object, required: true },
  /** teaching hours offered vs needed, from weekCapacity(). */
  capacity: { type: Object, required: true },
  roomsInService: { type: Number, default: 0 },
})

const { t } = useI18n()

const stripLabel = computed(() =>
  t(`${KEY}.week.stripLabel`, {
    open: props.shape.teachingHoursPerDay,
    blocked: props.shape.blockedStarts,
  }),
)

const facts = computed(() => [
  { key: 'perDay', value: props.shape.teachingHoursPerDay, label: t(`${KEY}.week.perDay`) },
  { key: 'days', value: props.shape.dayCount, label: t(`${KEY}.week.days`) },
  { key: 'perWeek', value: props.shape.teachingHoursPerWeek, label: t(`${KEY}.week.perWeek`) },
  { key: 'rooms', value: props.roomsInService, label: t(`${KEY}.week.rooms`) },
])

/** How full the week would be; past full it stays full and reads as short. */
const fillPercent = computed(() => {
  const { hours, needed } = props.capacity
  if (!hours) return needed > 0 ? 100 : 0
  return Math.max(2, Math.min(100, Math.round((needed / hours) * 100)))
})
</script>

<style scoped>
.wk {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 14px;
}

.wk__strip {
  display: flex;
  align-items: stretch;
  gap: 3px;
  min-height: 34px;
  padding: 5px;
  border-radius: var(--ot-r-md);
  background: var(--ot-surface-2);
  overflow: hidden;
}

.wk__slot {
  flex: 1;
  min-width: 0;
  border-radius: 5px;
  background: linear-gradient(140deg, #d1fae5, #6ee7b7);
  animation: slot-in 460ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--i) * 40ms);
}

.wk__slot.is-blocked {
  background: repeating-linear-gradient(135deg, #fde68a 0 5px, #fef3c7 5px 10px);
}

@keyframes slot-in {
  from {
    opacity: 0;
    transform: scaleY(0.4);
  }
}

.wk__none {
  margin: 0;
  padding: 6px 8px;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: #be123c;
}

/* ---- The counts the week makes ------------------------------------------------ */

.wk__facts {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 1px;
  margin: 0;
  padding: 0;
  list-style: none;
  border-radius: var(--ot-r-md);
  background: var(--ot-border-soft);
  overflow: hidden;
}

.wk__facts li {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 1px;
  padding: 9px 12px;
  background: var(--ot-surface);
}

.wk__facts strong {
  font-size: var(--ot-t-md);
  font-weight: 900;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.wk__facts span {
  font-size: 0.62rem;
  color: var(--ot-text-faint);
}

/* ---- Whether it all fits -------------------------------------------------------- */

.wk__meter {
  height: 8px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  overflow: hidden;
}

.wk__fill {
  display: block;
  height: 100%;
  width: var(--pct);
  border-radius: inherit;
  background: linear-gradient(90deg, var(--ot-emerald), #34d399);
  transform-origin: left center;
  animation: fill-grow 900ms var(--ot-ease-out) both 300ms;
}

html[dir='rtl'] .wk__fill {
  transform-origin: right center;
}

.wk__fit.is-short .wk__fill {
  background: linear-gradient(90deg, #f43f5e, #fb7185);
}

@keyframes fill-grow {
  from {
    transform: scaleX(0);
  }
}

.wk__verdict {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  margin: 9px 0 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
  line-height: 1.55;
}

.wk__verdict i {
  flex: none;
  margin-top: 1px;
  font-size: 13px;
  color: #047857;
}

.wk__fit.is-short .wk__verdict i {
  color: #be123c;
}

.wk__verdict strong {
  color: var(--ot-text);
  font-weight: 800;
  margin-inline-end: 4px;
}

.wk__quiet {
  margin: 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
}

@media (max-width: 560px) {
  .wk__facts {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

@media (prefers-reduced-motion: reduce) {
  .wk__slot,
  .wk__fill {
    animation: none;
  }
}
</style>
