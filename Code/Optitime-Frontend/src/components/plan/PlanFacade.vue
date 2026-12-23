<template>
  <span
    class="facade"
    :style="{ '--units': breadthOf(floors), '--storeys': above.length, '--tint': place.tint }"
  >
    <span class="facade__house" :style="flight(place)">
      <span class="facade__sign" dir="ltr">{{ place.code || '—' }}</span>
      <PlanStorey
        v-for="floor in above"
        :key="floor.level"
        class="facade__floor"
        :floor="floor"
        :place="place"
        :style="{ '--up': floor.level }"
      >
        <span v-if="floor.level" class="facade__level">{{ number(floor.level) }}</span>
        <span v-else class="facade__door"></span>
      </PlanStorey>
    </span>

    <span class="plan-ground">
      <PlanStorey
        v-for="floor in below"
        :key="floor.level"
        class="facade__cellar"
        :floor="floor"
        :place="place"
      />
    </span>
  </span>
</template>

<script setup>
import { computed } from 'vue'
import PlanStorey from '@/components/plan/PlanStorey.vue'
import { number } from '@/lib/formats'
import { breadthOf } from '@/lib/plan/building'
import { usePlanSurface } from '@/lib/plan/usePlanSurface'

/**
 * A building's walls from outside: its floors over one another from the door
 * up, a window for each room, its code on the roof, and the ground it stands
 * on with what is dug under it.
 */
const props = defineProps({
  place: { type: Object, required: true },
  /** From the roof down, as `floorsOf` gives them. */
  floors: { type: Array, required: true },
})

const { flight } = usePlanSurface()

const above = computed(() => props.floors.filter((floor) => floor.level >= 0))
const below = computed(() => props.floors.filter((floor) => floor.level < 0))
</script>

<style scoped>
.facade {
  /* As many windows abreast as its fullest floor has, beside the stairs and inside the plot. */
  --win: clamp(3px, calc((100cqi - var(--beside)) / var(--units) - var(--win-gap)), 13px);
  --win-gap: 4px;
  --beside: 9.5rem;
  --storey: min(1.25rem, calc(34rem / var(--storeys)));
  /* From wall to wall, on every floor of it: an empty building is as wide as a small one. */
  --across: calc(var(--units) * (var(--win) + var(--win-gap)) + var(--ot-s-4));

  display: grid;
  justify-items: center;
  inline-size: 100%;
}

.facade__house {
  position: relative;
  display: grid;
  min-inline-size: calc(var(--across) + var(--ot-s-6));
  margin-inline: var(--ot-s-5);
  transition:
    transform var(--ot-d-slow) var(--ot-ease-out),
    box-shadow var(--ot-d-fast) var(--ot-ease);
  transform-origin: bottom;
}

/* Its code stands on the roof, in the colour of the faculty it houses. */
.facade__sign {
  justify-self: center;
  padding: var(--ot-s-half) var(--ot-s-2);
  border-radius: var(--ot-r-xs) var(--ot-r-xs) 0 0;
  background: color-mix(in srgb, var(--tint) 88%, black);
  font: 700 var(--ot-t-2xs) / 1.5 var(--ot-font-en);
  color: var(--ot-on-brand);
}

.facade__floor {
  padding-inline-end: var(--ot-s-2);
  border-inline: var(--plan-line) solid var(--plan-ink);
  border-block-end: 1px solid color-mix(in srgb, var(--plan-ink) 22%, transparent);
  background: var(--ot-surface);
}

/* The roof, over its walls. */
.facade__sign + .facade__floor {
  border-block-start: var(--plan-line) solid var(--plan-ink);
}

/* The stairs: each floor's number, and the door they begin at. */
.facade__level,
.facade__door {
  flex: none;
  inline-size: var(--ot-s-6);
  text-align: center;
}

.facade__level {
  font: 600 var(--ot-t-2xs) / 1 var(--ot-font-en);
  color: var(--ot-text-faint);
}

.facade__door {
  align-self: end;
  block-size: 78%;
  background: linear-gradient(var(--plan-ink), var(--plan-ink)) center bottom / var(--ot-s-2) 100%
    no-repeat;
  transition: background-size var(--ot-d-base) var(--ot-ease-out);
}

/* Under the ground, which the plot draws. */
.facade__cellar {
  min-inline-size: var(--across);
  padding-inline: var(--ot-s-2);
  border: var(--plan-line) solid var(--plan-ink);
  border-block-start: 0;
  background: var(--ot-surface-3);
}

@container register (max-width: 560px) {
  .facade {
    --win-gap: 3px;
    --beside: 6rem;
  }

  .facade__house {
    margin-inline: var(--ot-s-1);
  }
}

/* ---- As the front it is on is closed, drawn, or pressed ---- */

.front.is-shut .facade__floor {
  background: var(--ot-surface-3);
}

/* Being drawn: dashed, and it grows with the floors it is given. */
.front.is-drawn .facade__floor {
  border-inline-style: dashed;
  border-color: var(--ot-brand-600);
  background: color-mix(in srgb, var(--ot-brand-50) 70%, var(--ot-surface));
  animation: ot-settle var(--ot-d-base) var(--ot-ease-out) both;
}

.front.is-drawn .facade__sign {
  background: var(--ot-brand-600);
}

/* Its door opens to the hand that would go in. */
@media (hover: hover) {
  .front:not(:disabled):hover .facade__floor {
    background: var(--ot-brand-50);
  }

  .front:not(:disabled):hover .facade__door {
    background-size: var(--ot-s-4) 100%;
  }
}

.front:not(:disabled):active .facade__house {
  transform: scale(0.99);
}

.front:focus-visible .facade__house {
  border-radius: var(--ot-r-xs);
  box-shadow: var(--ot-ring);
}

/* ---- The first time it is seen, it is built: floor over floor, the roof last ---- */

.is-rising .facade__floor,
.is-rising .facade__sign {
  animation: ot-rise var(--ot-d-stage) var(--ot-ease-out) both;
  animation-delay: calc((var(--order, 0) * 1.6 + min(var(--up, 14), 14) * 0.7) * var(--ot-stagger));
}
</style>
