<template>
  <div class="av">
    <!-- Nothing said yet: a real state, and the one worth acting on -->
    <div v-if="availability.untouched" class="av__none">
      <span class="av__rig" aria-hidden="true">
        <span class="av__sheet av__sheet--a"></span>
        <span class="av__sheet av__sheet--b"></span>
      </span>
      <p class="av__none-title">{{ t(`${KEY}.availability.untouchedTitle`) }}</p>
      <p class="av__none-text">{{ t(`${KEY}.availability.untouchedText`) }}</p>
      <p v-if="termName" class="av__term">
        {{ t(`${KEY}.availability.forTerm`, { term: termName }) }}
      </p>
    </div>

    <template v-else>
      <!-- Where the week for the term being collected stands -->
      <p v-if="availability.status" class="av__state" :class="`is-${availability.status}`">
        <i
          :class="
            availability.status === 'submitted' ? 'bi bi-check2-circle' : 'bi bi-pencil-square'
          "
          aria-hidden="true"
        ></i>
        {{
          t(
            `${KEY}.availability.${availability.status === 'submitted' ? 'statusSubmitted' : 'statusDraft'}`,
            { term: termName },
          )
        }}
      </p>

      <!-- How much of the week is still open to be scheduled -->
      <div class="av__meter" role="img" :aria-label="summary">
        <span
          v-for="n in Math.min(availability.openHoursPerWeek, 60)"
          :key="n"
          class="av__cell"
          :class="{ 'is-closed': n > availability.free }"
        ></span>
      </div>

      <p class="av__line">
        <strong>{{ t(`${KEY}.availability.free`, { count: availability.free }) }}</strong>
        {{ t(`${KEY}.availability.ofWeek`, { total: availability.openHoursPerWeek }) }}
      </p>

      <ul class="av__facts">
        <li>
          <strong>{{ availability.unavailable }}</strong>
          <span>{{ t(`${KEY}.availability.unavailable`) }}</span>
        </li>
        <li>
          <strong>{{ availability.preferred }}</strong>
          <span>{{ t(`${KEY}.availability.preferred`) }}</span>
        </li>
      </ul>
    </template>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { localName } from '@/lib/names'

const KEY = 'pages.dashboard.instructor'

const props = defineProps({
  /** What this teacher has said about when they can teach. */
  availability: { type: Object, required: true },
})

const { t } = useI18n()

const termName = computed(() => localName(props.availability.term))

const summary = computed(() =>
  t(`${KEY}.availability.summary`, {
    free: props.availability.free,
    total: props.availability.openHoursPerWeek,
  }),
)
</script>

<style scoped>
.av {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 12px;
}

/* ---- The week as a field of places ------------------------------------------------ */

.av__meter {
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
}

.av__cell {
  width: 13px;
  height: 13px;
  border-radius: 4px;
  background: var(--ot-success-wash);
}

.av__cell.is-closed {
  background: repeating-linear-gradient(
    135deg,
    var(--ot-danger-wash) 0 4px,
    var(--ot-surface) 4px 8px
  );
}

.av__term {
  margin: 0;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-faint);
}

.av__state {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  justify-self: start;
  margin: 0;
  padding: 4px 10px;
  border-radius: var(--ot-r-pill);
  font-size: var(--ot-t-xs);
  font-weight: 600;
}

.av__state.is-submitted {
  background: color-mix(in srgb, var(--ot-emerald) 14%, transparent);
  color: var(--ot-success);
}

.av__state.is-draft {
  background: color-mix(in srgb, var(--ot-amber) 18%, transparent);
  color: var(--ot-warning);
}

.av__line {
  margin: 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.av__line strong {
  color: var(--ot-text);
  font-weight: 600;
  margin-inline-end: 4px;
}

.av__facts {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 1px;
  margin: 0;
  padding: 0;
  list-style: none;
  border-radius: var(--ot-r-md);
  background: var(--ot-border-soft);
  overflow: hidden;
}

.av__facts li {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 1px;
  padding: 9px 12px;
  background: var(--ot-surface);
}

.av__facts strong {
  font-size: var(--ot-t-md);
  font-weight: 700;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.av__facts span {
  font-size: var(--ot-t-2xs);
  color: var(--ot-text-faint);
}

/* ---- Nothing said yet ---------------------------------------------------------------- */

.av__none {
  display: grid;
  justify-items: center;
  gap: 6px;
  padding: 16px 12px 8px;
  text-align: center;
}

.av__rig {
  position: relative;
  inline-size: 58px;
  block-size: 46px;
  margin-block-end: var(--ot-s-1);
}

.av__sheet {
  position: absolute;
  inset-block-start: var(--ot-s-1);
  inset-inline-start: var(--ot-s-3);
  inline-size: 32px;
  block-size: 38px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-xs);
  background:
    repeating-linear-gradient(to bottom, transparent 0 6px, var(--ot-border-soft) 6px 7px) 0
      var(--ot-s-2) / 100% 100% no-repeat,
    var(--ot-surface);
  box-shadow: var(--ot-shadow-xs);
  transform: rotate(var(--r, 0deg)) translateX(var(--dx, 0));
  animation: sheet-fan var(--ot-d-stage) var(--ot-ease-out) backwards;
}

.av__sheet--a {
  --r: -7deg;
  --dx: -3px;
}

.av__sheet--b {
  --r: 5deg;
  --dx: 4px;
  background:
    linear-gradient(var(--ot-brand-500), var(--ot-brand-500)) var(--ot-s-1) var(--ot-s-1) /
      calc(100% - var(--ot-s-2)) var(--ot-rule) no-repeat,
    repeating-linear-gradient(to bottom, transparent 0 6px, var(--ot-border-soft) 6px 7px) 0
      var(--ot-s-3) / 100% 100% no-repeat,
    var(--ot-surface);
  animation-delay: 90ms;
}

@keyframes sheet-fan {
  from {
    opacity: 0;
    transform: translateY(8px) rotate(0deg);
  }
}

.av__none-title {
  margin: 4px 0 0;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text);
}

.av__none-text {
  margin: 0;
  max-width: 34ch;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
  line-height: var(--ot-lh-snug);
}

@media (prefers-reduced-motion: reduce) {
  .av__sheet {
    animation: none;
  }
}
</style>
