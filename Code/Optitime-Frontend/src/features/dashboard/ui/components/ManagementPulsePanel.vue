<template>
  <div class="mp">
    <div class="mp__rings">
      <figure v-for="(ring, index) in rings" :key="ring.key" class="rig" :style="{ '--i': index }">
        <div class="rig__stage" aria-hidden="true">
          <div
            class="rig__ring"
            :class="`is-${ring.tone}`"
            :style="{ '--p': `${ring.value}%`, '--tint': ring.tint }"
          >
            <span class="rig__face">
              <!-- Isolated: the figure and its sign are one run, and RTL would
                   otherwise put the per-cent sign in front of the number. -->
              <span class="rig__value" dir="ltr">{{ ring.value }}<small>%</small></span>
              <span class="rig__caption">{{ ring.caption }}</span>
            </span>
          </div>
          <span class="rig__shadow"></span>
        </div>
        <figcaption class="rig__label">
          {{ ring.label }}
          <span class="rig__note" dir="ltr">{{ ring.note }}</span>
        </figcaption>
      </figure>
    </div>

    <dl class="mp__facts">
      <div v-for="fact in facts" :key="fact.key" class="fact">
        <dt class="fact__label">{{ fact.label }}</dt>
        <dd class="fact__value" :class="{ 'is-quiet': fact.quiet }">
          <span dir="ltr">{{ fact.value }}</span>
          <small v-if="fact.hint">{{ fact.hint }}</small>
        </dd>
      </div>
    </dl>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { hours, percent, toneFor } from '@/features/management-reports/lib/managementWeek'

const KEY = 'pages.dashboard.management'

const props = defineProps({
  /** The normalized overview: occupancy, labs, totals, frame. */
  view: { type: Object, required: true },
})

const { t } = useI18n()

const rings = computed(() => [
  {
    key: 'rooms',
    value: percent(props.view.occupancy.rate),
    tone: toneFor(props.view.occupancy.rate),
    tint: 'var(--ot-brand-500)',
    label: t(`${KEY}.pulse.rooms`),
    caption: t(`${KEY}.pulse.ofTheWeek`),
    note: `${hours(props.view.occupancy.bookedHours)} / ${hours(props.view.occupancy.availableHours)}`,
  },
  {
    key: 'labs',
    value: percent(props.view.labs.rate),
    tone: toneFor(props.view.labs.rate),
    tint: 'var(--ot-cyan)',
    label: t(`${KEY}.pulse.labs`),
    caption: t(`${KEY}.pulse.ofTheWeek`),
    note: `${hours(props.view.labs.hours)} / ${hours(props.view.labs.availableHours)}`,
  },
])

const facts = computed(() => [
  {
    key: 'rooms',
    label: t(`${KEY}.pulse.roomsInUse`),
    value: `${props.view.occupancy.usedRooms}/${props.view.occupancy.totalRooms}`,
    hint: props.view.occupancy.idleRooms
      ? t(`${KEY}.pulse.idleRooms`, { count: props.view.occupancy.idleRooms })
      : '',
    quiet: props.view.occupancy.usedRooms === 0,
  },
  {
    key: 'day',
    label: t(`${KEY}.pulse.teachingDay`),
    value: `${props.view.frame.dayStart}–${props.view.frame.dayEnd}`,
    hint: t(`${KEY}.pulse.openDays`, { count: props.view.frame.days.length }),
  },
  {
    key: 'sections',
    label: t(`${KEY}.pulse.sections`),
    value: `${props.view.totals.sections}`,
    hint: t(`${KEY}.pulse.seats`, { count: props.view.totals.seats }),
  },
  {
    key: 'hours',
    label: t(`${KEY}.pulse.weeklyHours`),
    value: hours(props.view.totals.weeklyHours),
    hint: t(`${KEY}.pulse.acrossSessions`, { count: props.view.totals.sessions }),
  },
])
</script>

<style scoped>
.mp {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 18px;
}

/* ---- The two rings, standing on a tilted plane -------------------------- */

.mp__rings {
  display: flex;
  flex-wrap: wrap;
  justify-content: center;
  gap: 26px;
  padding-block: 6px 2px;
}

.rig {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  justify-items: center;
  gap: 10px;
  margin: 0;
  animation: rig-in 620ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--i) * 110ms);
}

@keyframes rig-in {
  from {
    opacity: 0;
    transform: translateY(12px) scale(0.94);
  }
}

.rig__stage {
  position: relative;
  perspective: 620px;
}

.rig__ring {
  position: relative;
  display: grid;
  place-items: center;
  width: 124px;
  height: 124px;
  border-radius: 50%;
  transform: rotateX(18deg);
  transform-style: preserve-3d;
  background: conic-gradient(
    var(--tint) var(--p),
    color-mix(in srgb, var(--ot-border) 70%, transparent) 0
  );
  box-shadow:
    0 12px 26px color-mix(in srgb, var(--tint) 22%, transparent),
    inset 0 0 0 1px color-mix(in srgb, var(--tint) 20%, transparent);
}

/* A slow sheen across the filled arc, rather than registering `--p` as an
   animatable property: `--p` is used by other components and registering it
   here would change how it parses for all of them. */
.rig__ring::before {
  content: '';
  position: absolute;
  inset: -2px;
  border-radius: 50%;
  background: conic-gradient(
    from 0deg,
    transparent 0 62%,
    color-mix(in srgb, #fff 70%, transparent) 72%,
    transparent 82% 100%
  );
  opacity: 0.55;
  animation: ring-sheen 5.5s linear infinite;
}

@keyframes ring-sheen {
  to {
    transform: rotate(1turn);
  }
}

.rig__ring::after {
  content: '';
  position: absolute;
  inset: 11px;
  border-radius: 50%;
  background: var(--ot-surface);
  box-shadow: inset 0 2px 8px rgba(30, 33, 92, 0.07);
}

.rig__ring.is-tight {
  box-shadow:
    0 12px 26px color-mix(in srgb, var(--ot-amber) 30%, transparent),
    inset 0 0 0 1px color-mix(in srgb, var(--ot-amber) 30%, transparent);
}

.rig__face {
  position: relative;
  z-index: 1;
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  justify-items: center;
  gap: 1px;
  transform: translateZ(18px);
}

.rig__value {
  font-size: var(--ot-t-lg);
  font-weight: 800;
  line-height: 1;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.rig__value small {
  font-size: 0.6em;
  font-weight: 700;
  color: var(--ot-text-faint);
}

.rig__caption {
  font-size: 0.6rem;
  font-weight: 700;
  color: var(--ot-text-faint);
}

.rig__shadow {
  position: absolute;
  inset-inline: 14px;
  bottom: -9px;
  height: 14px;
  border-radius: 50%;
  background: radial-gradient(ellipse at center, rgba(30, 33, 92, 0.18), transparent 70%);
  filter: blur(3px);
}

.rig__label {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  justify-items: center;
  gap: 2px;
  font-size: var(--ot-t-xs);
  font-weight: 800;
  color: var(--ot-text);
}

.rig__note {
  font-size: 0.62rem;
  font-weight: 700;
  color: var(--ot-text-faint);
  font-variant-numeric: tabular-nums;
}

/* ---- The readings beside them ------------------------------------------- */

/* Two by two, declared rather than auto-fitted: an auto-fit track count
   changes with the width, and the hairlines below have to know which cell
   starts a row or one row ends with a rule hanging off it. */
.mp__facts {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 0;
  margin: 0;
}

.fact {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 2px;
  padding: 11px 14px;
  border-top: 1px solid var(--ot-border-soft);
  border-inline-start: 1px solid var(--ot-border-soft);
}

.fact:nth-child(odd) {
  border-inline-start: none;
}

.fact__label {
  font-size: 0.62rem;
  font-weight: 700;
  color: var(--ot-text-faint);
}

.fact__value {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 2px 7px;
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 800;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.fact__value.is-quiet {
  color: var(--ot-text-faint);
}

.fact__value small {
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: var(--ot-text-muted);
  font-variant-numeric: normal;
}

@media (max-width: 720px) {
  .rig__ring {
    width: 108px;
    height: 108px;
  }

  .mp__facts {
    grid-template-columns: minmax(0, 1fr);
  }

  .fact {
    border-inline-start: none;
  }
}

@media (prefers-reduced-motion: reduce) {
  .rig,
  .rig__ring::before {
    animation: none;
  }
}
</style>
