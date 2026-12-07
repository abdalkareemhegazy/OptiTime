<template>
  <div class="week" :class="`is-${state}`">
    <div class="week__numbers">
      <span class="week__booked">{{ t(`${KEY}.booked`, { count: format(bookedHours) }) }}</span>
      <span class="week__of">{{ t(`${KEY}.ofSlots`, { total: format(hoursPerWeek) }) }}</span>
    </div>

    <!-- The teaching week as a strip of hours, filled where lectures sit. -->
    <div
      v-if="wholeHours > 0 && wholeHours <= STRIP_LIMIT"
      class="week__strip"
      role="img"
      :aria-label="label"
    >
      <span
        v-for="hour in wholeHours"
        :key="hour"
        class="slot"
        :class="{ 'is-taken': hour <= bookedHours }"
        :style="{ '--p': hour }"
      ></span>
    </div>

    <div v-else class="week__track" role="img" :aria-label="label">
      <span class="week__fill" :style="{ '--w': `${percent}%` }"></span>
    </div>

    <p class="week__note">
      <i :class="icon" aria-hidden="true"></i>
      {{ note }}
    </p>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

const KEY = 'pages.roomsManagement.week'
/** Beyond this many slots the strip stops being countable and a bar is clearer. */
const STRIP_LIMIT = 45

const STATE_ICONS = {
  busy: 'bi bi-thermometer-high',
  open: 'bi bi-calendar2-check',
  empty: 'bi bi-calendar2-x',
  offline: 'bi bi-slash-circle',
  tooSmall: 'bi bi-arrows-angle-contract',
}

const props = defineProps({
  bookedHours: { type: Number, default: 0 },
  hoursPerWeek: { type: Number, default: 0 },
  freeHours: { type: Number, default: 0 },
  percent: { type: Number, default: 0 },
  state: { type: String, default: 'empty' },
  /** The largest section in the system, named when this room is too small for it. */
  largestSection: { type: Number, default: 0 },
})

const { t, locale } = useI18n()

function format(value) {
  return new Intl.NumberFormat(locale.value === 'ar' ? 'ar-EG-u-nu-latn' : 'en-US').format(
    Number(value) || 0,
  )
}

const icon = computed(() => STATE_ICONS[props.state] ?? STATE_ICONS.empty)

/** The strip draws one block an hour, so a part hour does not earn a block. */
const wholeHours = computed(() => Math.floor(props.hoursPerWeek))

const note = computed(() => {
  if (props.state === 'open' || props.state === 'busy') {
    return t(`${KEY}.states.${props.state}`, { count: format(props.freeHours) })
  }
  if (props.state === 'tooSmall') {
    return t(`${KEY}.states.tooSmall`, { count: format(props.largestSection) })
  }
  return t(`${KEY}.states.${props.state}`)
})

const label = computed(() =>
  t(`${KEY}.aria`, { booked: format(props.bookedHours), total: format(props.hoursPerWeek) }),
)
</script>

<style scoped>
.week {
  --tone: var(--ot-brand-500);
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 5px;
  min-width: 0;
}

.week.is-busy {
  --tone: var(--ot-amber);
}

.week.is-open {
  --tone: var(--ot-emerald);
}

.week.is-empty {
  --tone: var(--ot-cyan);
}

.week.is-offline {
  --tone: var(--ot-text-faint);
}

.week.is-tooSmall {
  --tone: var(--ot-danger);
}

.week__numbers {
  display: flex;
  align-items: baseline;
  gap: 5px;
  font-variant-numeric: tabular-nums;
}

.week__booked {
  font-size: var(--ot-t-sm);
  font-weight: 800;
  color: var(--ot-text);
}

.week__of {
  font-size: 0.68rem;
  font-weight: 700;
  color: var(--ot-text-faint);
}

/* ---- The week as countable slots ----------------------------------------------- */

.week__strip {
  display: flex;
  flex-wrap: wrap;
  gap: 2px;
}

.slot {
  width: 7px;
  height: 9px;
  border-radius: 2px;
  background: color-mix(in srgb, var(--tone) 17%, var(--ot-surface-3));
  animation: slot-in 300ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--p) * 12ms);
}

.slot.is-taken {
  background: var(--tone);
}

@keyframes slot-in {
  from {
    opacity: 0;
    transform: scaleY(0.4);
  }
}

/* ---- A week too long to count -------------------------------------------------- */

.week__track {
  position: relative;
  height: 8px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, var(--tone) 15%, var(--ot-surface-3));
  overflow: hidden;
}

.week__fill {
  position: absolute;
  inset-block: 0;
  inset-inline-start: 0;
  width: var(--w);
  border-radius: inherit;
  background: linear-gradient(90deg, color-mix(in srgb, var(--tone) 60%, #fff), var(--tone));
  transition: width var(--ot-d-slow) var(--ot-ease-out);
  animation: fill 850ms var(--ot-ease-out) backwards;
}

@keyframes fill {
  from {
    width: 0;
  }
}

.week__note {
  display: flex;
  align-items: center;
  gap: 6px;
  margin: 0;
  font-size: 0.68rem;
  font-weight: 700;
  color: color-mix(in srgb, var(--tone) 78%, #000);
}

.week.is-offline .week__note {
  color: var(--ot-text-faint);
}

.week__note i {
  font-size: 10px;
}

@media (prefers-reduced-motion: reduce) {
  .slot,
  .week__fill {
    animation: none;
  }
}
</style>
