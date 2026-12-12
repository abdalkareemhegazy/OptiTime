<template>
  <div class="readiness">
    <div class="readiness__score">
      <div class="gauge" :style="{ '--pct': score, '--tint': tone }">
        <div class="gauge__ring"></div>
        <div class="gauge__core">
          <span class="gauge__value"
            ><AppCountUp :value="score" :delay="260" /><small>%</small></span
          >
          <span class="gauge__label">{{ t('pages.dashboard.readiness.score') }}</span>
        </div>
      </div>

      <span class="readiness__verdict" :class="allPassing ? 'is-ok' : 'is-warn'">
        <i :class="allPassing ? 'bi bi-check-circle-fill' : 'bi bi-exclamation-triangle-fill'"></i>
        {{
          allPassing
            ? t('pages.dashboard.readiness.ready')
            : t('pages.dashboard.readiness.attention')
        }}
      </span>
    </div>

    <ul class="checks">
      <li
        v-for="(check, index) in checks"
        :key="check.key"
        class="check"
        :class="{ 'is-fail': !check.ok }"
        :style="{ '--i': index }"
      >
        <span class="check__mark">
          <i :class="check.ok ? 'bi bi-check-lg' : 'bi bi-x-lg'" aria-hidden="true"></i>
        </span>
        <span class="check__label">{{ t(`pages.dashboard.readiness.checks.${check.key}`) }}</span>
        <span class="check__count">{{ check.count }}</span>
      </li>
    </ul>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppCountUp from '@/components/common/AppCountUp.vue'

const props = defineProps({
  checks: { type: Array, default: () => [] },
  score: { type: Number, default: 0 },
})

const { t } = useI18n()

const allPassing = computed(() => props.checks.length > 0 && props.checks.every((c) => c.ok))

const tone = computed(() => {
  if (props.score >= 100) return 'var(--ot-emerald)'
  if (props.score >= 70) return 'var(--ot-brand-500)'
  if (props.score >= 40) return 'var(--ot-amber)'
  return 'var(--ot-danger)'
})
</script>

<style scoped>
.readiness {
  display: grid;
  grid-template-columns: auto minmax(0, 1fr);
  gap: clamp(16px, 2vw, 28px);
  align-items: center;
}

/* ---- Gauge -------------------------------------------------------------- */

.readiness__score {
  display: grid;
  justify-items: center;
  gap: var(--ot-s-3);
}

.gauge {
  position: relative;
  display: grid;
  place-items: center;
  width: 128px;
  height: 128px;
}

.gauge__ring {
  position: absolute;
  inset: 0;
  border-radius: 50%;
  background: conic-gradient(
    var(--tint) calc(var(--pct) * 1%),
    var(--ot-surface-3) calc(var(--pct) * 1%)
  );
  mask: radial-gradient(circle, transparent 62%, #000 63%);
  -webkit-mask: radial-gradient(circle, transparent 62%, #000 63%);
  animation: gauge-in 900ms var(--ot-ease-out) both 160ms;
  transition: background var(--ot-d-slow) var(--ot-ease-out);
}

@keyframes gauge-in {
  0% {
    opacity: 0;
    transform: scale(0.85) rotate(-40deg);
  }
  100% {
    opacity: 1;
    transform: scale(1) rotate(0);
  }
}

.gauge__core {
  display: grid;
  place-items: center;
  gap: 1px;
}

.gauge__value {
  font-size: 1.55rem;
  font-weight: 800;
  letter-spacing: -0.03em;
  color: var(--ot-text);
  line-height: 1;
}

.gauge__value small {
  font-size: 0.8rem;
  color: var(--ot-text-faint);
  margin-inline-start: 1px;
}

.gauge__label {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-faint);
}

.readiness__verdict {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 5px 12px;
  border-radius: var(--ot-r-pill);
  font-size: var(--ot-t-xs);
  font-weight: 700;
  white-space: nowrap;
}

.readiness__verdict.is-ok {
  background: rgba(52, 211, 153, 0.15);
  color: #047857;
}

.readiness__verdict.is-warn {
  background: rgba(251, 191, 36, 0.18);
  color: #b45309;
}

/* ---- Checks -------------------------------------------------------------- */

.checks {
  display: grid;
  gap: 6px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.check {
  display: flex;
  align-items: center;
  gap: var(--ot-s-3);
  padding: 7px 10px;
  border-radius: var(--ot-r-sm);
  background: var(--ot-surface-2);
  transition: background var(--ot-d-base) var(--ot-ease);
  animation: check-in 540ms var(--ot-ease-out) both calc(200ms + var(--i) * 55ms);
}

.check:hover {
  background: var(--ot-surface-3);
}

@keyframes check-in {
  0% {
    opacity: 0;
    transform: translateX(-10px);
  }
  100% {
    opacity: 1;
    transform: translateX(0);
  }
}

html[dir='rtl'] .check {
  animation-name: check-in-rtl;
}

@keyframes check-in-rtl {
  0% {
    opacity: 0;
    transform: translateX(10px);
  }
  100% {
    opacity: 1;
    transform: translateX(0);
  }
}

.check__mark {
  display: grid;
  place-items: center;
  width: 20px;
  height: 20px;
  flex-shrink: 0;
  border-radius: 6px;
  background: rgba(52, 211, 153, 0.16);
  color: #047857;
  font-size: 11px;
}

.check.is-fail .check__mark {
  background: rgba(251, 113, 133, 0.16);
  color: #b91c1c;
}

.check__label {
  flex: 1;
  min-width: 0;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.check.is-fail .check__label {
  color: var(--ot-text);
  font-weight: 700;
}

.check__count {
  font-size: var(--ot-t-xs);
  font-weight: 800;
  color: var(--ot-text-faint);
  font-variant-numeric: tabular-nums;
}

.check.is-fail .check__count {
  color: #b91c1c;
}

@media (max-width: 640px) {
  .readiness {
    grid-template-columns: minmax(0, 1fr);
    justify-items: center;
  }

  .checks {
    width: 100%;
  }
}

@media (prefers-reduced-motion: reduce) {
  .gauge__ring,
  .check {
    animation: none;
  }
}
</style>
