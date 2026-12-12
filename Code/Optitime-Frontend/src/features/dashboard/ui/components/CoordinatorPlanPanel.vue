<template>
  <div class="pl">
    <template v-if="plan">
      <div class="pl__state" :class="`pl__state--${plan.status}`">
        <!-- The timetable as a stack of weeks, standing up -->
        <span class="pl__rig" aria-hidden="true">
          <span class="pl__sheet pl__sheet--a"></span>
          <span class="pl__sheet pl__sheet--b"></span>
          <span class="pl__sheet pl__sheet--c"></span>
        </span>

        <span class="pl__words">
          <b class="pl__label">{{ t(`${KEY}.plan.status.${plan.status}`) }}</b>
          <span class="pl__hint">{{ t(`${KEY}.plan.hint.${plan.status}`) }}</span>
        </span>
      </div>

      <ul class="pl__facts">
        <li>
          <strong>{{ plan.sessions }}</strong>
          <span>{{ t(`${KEY}.plan.sessions`) }}</span>
        </li>
        <li>
          <strong>{{ plans.published }}</strong>
          <span>{{ t(`${KEY}.plan.published`) }}</span>
        </li>
        <li>
          <strong>{{ plans.drafts }}</strong>
          <span>{{ t(`${KEY}.plan.drafts`) }}</span>
        </li>
      </ul>
    </template>

    <div v-else class="pl__none">
      <span class="pl__none-icon"><i class="bi bi-calendar-plus" aria-hidden="true"></i></span>
      <p class="pl__none-title">{{ t(`${KEY}.plan.noneTitle`) }}</p>
      <p class="pl__none-text">{{ t(`${KEY}.plan.noneText`) }}</p>
    </div>
  </div>
</template>

<script setup>
import { useI18n } from 'vue-i18n'

const KEY = 'pages.dashboard.coordinator'

defineProps({
  /** The latest timetable for the current term, or null when there is none. */
  plan: { type: Object, default: null },
  plans: { type: Object, default: () => ({ total: 0, published: 0, drafts: 0 }) },
})

const { t } = useI18n()
</script>

<style scoped>
.pl {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 14px;
}

.pl__state {
  display: flex;
  align-items: center;
  gap: 16px;
  padding: 14px 16px;
  border-radius: var(--ot-r-lg);
  background: color-mix(in srgb, var(--ot-amber) 8%, var(--ot-surface));
  border: 1px solid color-mix(in srgb, var(--ot-amber) 26%, transparent);
}

.pl__state--published {
  background: color-mix(in srgb, var(--ot-emerald) 8%, var(--ot-surface));
  border-color: color-mix(in srgb, var(--ot-emerald) 26%, transparent);
}

/* ---- Three weeks stacked in depth --------------------------------------------- */

.pl__rig {
  position: relative;
  flex: none;
  width: 54px;
  height: 46px;
  perspective: 480px;
  transform-style: preserve-3d;
}

.pl__sheet {
  position: absolute;
  inset-block-start: 6px;
  inset-inline-start: 8px;
  width: 34px;
  height: 34px;
  border-radius: 8px;
  transform: rotateX(52deg) rotateZ(-32deg) translateZ(var(--z, 0));
  animation: sheet-in 760ms var(--ot-ease-out) backwards;
}

.pl__sheet--a {
  --z: 0px;
  background: linear-gradient(135deg, #fde68a, #fbbf24);
}

.pl__sheet--b {
  --z: 9px;
  background: linear-gradient(135deg, #fef3c7, #fcd34d);
  animation-delay: 90ms;
}

.pl__sheet--c {
  --z: 18px;
  background: linear-gradient(135deg, #fffbeb, #fde68a);
  animation-delay: 180ms;
}

.pl__state--published .pl__sheet--a {
  background: linear-gradient(135deg, #6ee7b7, #059669);
}

.pl__state--published .pl__sheet--b {
  background: linear-gradient(135deg, #a7f3d0, #34d399);
}

.pl__state--published .pl__sheet--c {
  background: linear-gradient(135deg, #d1fae5, #6ee7b7);
}

@keyframes sheet-in {
  from {
    opacity: 0;
    transform: rotateX(52deg) rotateZ(-32deg) translateZ(0);
  }
}

.pl__words {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 3px;
  min-width: 0;
}

.pl__label {
  font-size: var(--ot-t-md);
  font-weight: 900;
  color: var(--ot-text);
}

.pl__hint {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
  line-height: 1.5;
}

/* ---- Counts --------------------------------------------------------------------- */

.pl__facts {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 1px;
  margin: 0;
  padding: 0;
  list-style: none;
  border-radius: var(--ot-r-md);
  background: var(--ot-border-soft);
  overflow: hidden;
}

.pl__facts li {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 1px;
  padding: 9px 12px;
  background: var(--ot-surface);
}

.pl__facts strong {
  font-size: var(--ot-t-md);
  font-weight: 900;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.pl__facts span {
  font-size: 0.62rem;
  color: var(--ot-text-faint);
}

/* ---- Nothing yet ------------------------------------------------------------------ */

.pl__none {
  display: grid;
  justify-items: center;
  gap: 6px;
  padding: 22px 16px;
  text-align: center;
}

.pl__none-icon {
  display: grid;
  place-items: center;
  width: 46px;
  height: 46px;
  border-radius: 50%;
  background: var(--ot-surface-3);
  color: var(--ot-text-faint);
  font-size: 18px;
}

.pl__none-title {
  margin: 4px 0 0;
  font-size: var(--ot-t-sm);
  font-weight: 800;
  color: var(--ot-text);
}

.pl__none-text {
  margin: 0;
  max-width: 34ch;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
  line-height: 1.55;
}

@media (prefers-reduced-motion: reduce) {
  .pl__sheet {
    animation: none;
  }
}
</style>
