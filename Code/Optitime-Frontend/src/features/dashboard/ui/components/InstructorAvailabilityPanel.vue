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
    </div>

    <template v-else>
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

const KEY = 'pages.dashboard.instructor'

const props = defineProps({
  /** What this teacher has said about when they can teach. */
  availability: { type: Object, required: true },
})

const { t } = useI18n()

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
  background: linear-gradient(140deg, #d1fae5, #6ee7b7);
}

.av__cell.is-closed {
  background: repeating-linear-gradient(135deg, #fecaca 0 4px, #fee2e2 4px 8px);
}

.av__line {
  margin: 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.av__line strong {
  color: var(--ot-text);
  font-weight: 800;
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
  font-weight: 900;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.av__facts span {
  font-size: 0.62rem;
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
  width: 62px;
  height: 46px;
  perspective: 460px;
  margin-bottom: 4px;
}

.av__sheet {
  position: absolute;
  inset-block-start: 4px;
  inset-inline-start: 12px;
  width: 36px;
  height: 36px;
  border-radius: 9px;
  transform: rotateX(52deg) rotateZ(-30deg) translateZ(var(--z, 0));
  animation: sheet-in 760ms var(--ot-ease-out) backwards;
}

.av__sheet--a {
  --z: 0px;
  background: linear-gradient(135deg, #e0e7ff, #a5b4fc);
}

.av__sheet--b {
  --z: 11px;
  background: linear-gradient(135deg, #f1f5f9, #cbd5e1);
  animation-delay: 110ms;
}

@keyframes sheet-in {
  from {
    opacity: 0;
    transform: rotateX(52deg) rotateZ(-30deg) translateZ(0);
  }
}

.av__none-title {
  margin: 4px 0 0;
  font-size: var(--ot-t-sm);
  font-weight: 800;
  color: var(--ot-text);
}

.av__none-text {
  margin: 0;
  max-width: 34ch;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
  line-height: 1.55;
}

@media (prefers-reduced-motion: reduce) {
  .av__sheet {
    animation: none;
  }
}
</style>
