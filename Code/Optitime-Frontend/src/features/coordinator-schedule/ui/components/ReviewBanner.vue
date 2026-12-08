<template>
  <section class="rv" aria-live="polite">
    <span class="rv__glow" aria-hidden="true"></span>

    <header class="rv__head">
      <span class="rv__icon" aria-hidden="true"><i class="bi bi-stars"></i></span>
      <div class="rv__text">
        <h2 class="rv__title">{{ t('pages.coordinatorWeeklySchedule.review.title') }}</h2>
        <p class="rv__subtitle">{{ t('pages.coordinatorWeeklySchedule.review.subtitle') }}</p>
      </div>

      <div
        class="rv__compare"
        role="radiogroup"
        :aria-label="t('pages.coordinatorWeeklySchedule.review.compare')"
      >
        <span
          class="rv__pill"
          :class="{ 'is-second': showing === 'current' }"
          aria-hidden="true"
        ></span>
        <button
          type="button"
          role="radio"
          class="rv__opt"
          :class="{ 'is-active': showing === 'generated' }"
          :aria-checked="showing === 'generated' ? 'true' : 'false'"
          @click="$emit('update:showing', 'generated')"
        >
          <i class="bi bi-stars" aria-hidden="true"></i>
          {{ t('pages.coordinatorWeeklySchedule.review.generated') }}
        </button>
        <button
          type="button"
          role="radio"
          class="rv__opt"
          :class="{ 'is-active': showing === 'current' }"
          :aria-checked="showing === 'current' ? 'true' : 'false'"
          @click="$emit('update:showing', 'current')"
        >
          <i class="bi bi-file-earmark-text" aria-hidden="true"></i>
          {{ t('pages.coordinatorWeeklySchedule.review.current') }}
        </button>
      </div>

      <div class="rv__actions">
        <AppActionButton
          :disabled="busy"
          icon="bi bi-x-lg"
          variant="quiet"
          @click="$emit('discard')"
        >
          {{ t('pages.coordinatorWeeklySchedule.actions.discard') }}
        </AppActionButton>
        <AppActionButton
          v-if="canPublish"
          :disabled="!publishable"
          icon="bi bi-send-check"
          :loading="busy"
          variant="primary"
          @click="$emit('publish')"
        >
          {{
            busy
              ? t('pages.coordinatorWeeklySchedule.actions.publishing')
              : t('pages.coordinatorWeeklySchedule.actions.confirmGenerated')
          }}
        </AppActionButton>
      </div>
    </header>

    <dl class="rv__metrics">
      <div
        v-for="(metric, index) in metrics"
        :key="metric.key"
        class="rv__metric"
        :class="metric.tone ? `tone-${metric.tone}` : ''"
        :style="{ '--m': index }"
      >
        <dt class="rv__label">{{ metric.label }}</dt>
        <dd class="rv__value">
          <i v-if="metric.icon" :class="metric.icon" aria-hidden="true"></i>
          {{ metric.value }}
        </dd>
      </div>
    </dl>
  </section>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import AppActionButton from '@/components/common/AppActionButton.vue'

defineProps({
  /** [{ key, label, value, tone?: 'good'|'bad', icon? }] */
  metrics: { type: Array, default: () => [] },
  showing: { type: String, default: 'generated' },
  canPublish: { type: Boolean, default: false },
  publishable: { type: Boolean, default: true },
  busy: { type: Boolean, default: false },
})

defineEmits(['update:showing', 'publish', 'discard'])

const { t } = useI18n()
</script>

<style scoped>
.rv {
  position: relative;
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface);
  border: 1.5px solid color-mix(in srgb, var(--ot-brand-500) 40%, var(--ot-border));
  box-shadow:
    0 0 0 5px color-mix(in srgb, var(--ot-brand-500) 8%, transparent),
    var(--ot-shadow-md);
  overflow: hidden;
  animation: rv-in 700ms var(--ot-ease-spring) both;
}

@keyframes rv-in {
  0% {
    opacity: 0;
    transform: translateY(-12px) scale(0.98);
  }
  100% {
    opacity: 1;
    transform: none;
  }
}

.rv__glow {
  position: absolute;
  inset: -40% -10% auto auto;
  width: 360px;
  height: 260px;
  border-radius: 50%;
  background: radial-gradient(
    circle,
    color-mix(in srgb, var(--ot-violet) 22%, transparent),
    transparent 65%
  );
  filter: blur(30px);
  pointer-events: none;
  animation: drift 9s var(--ot-ease) infinite alternate;
}

@keyframes drift {
  100% {
    transform: translate3d(-60px, 30px, 0) scale(1.15);
  }
}

.rv__head {
  position: relative;
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 14px 18px;
  padding: 18px 22px;
}

.rv__icon {
  display: grid;
  place-items: center;
  width: 44px;
  height: 44px;
  flex-shrink: 0;
  border-radius: 14px;
  background: linear-gradient(140deg, var(--ot-brand-500), var(--ot-violet));
  color: #fff;
  font-size: 19px;
  box-shadow: var(--ot-shadow-glow-soft);
  animation: sparkle 2.6s var(--ot-ease) infinite;
}

@keyframes sparkle {
  50% {
    transform: rotate(-8deg) scale(1.06);
  }
}

.rv__text {
  flex: 1;
  min-width: 200px;
}

.rv__title {
  margin: 0;
  font-size: var(--ot-t-md);
  font-weight: 800;
  letter-spacing: -0.02em;
  color: var(--ot-text);
}

.rv__subtitle {
  margin: 2px 0 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

/* Generated / current switch */
.rv__compare {
  position: relative;
  display: inline-grid;
  grid-template-columns: 1fr 1fr;
  padding: 3px;
  border-radius: 12px;
  background: var(--ot-surface-3);
  border: 1px solid var(--ot-border);
}

.rv__pill {
  position: absolute;
  top: 3px;
  bottom: 3px;
  inset-inline-start: 3px;
  width: calc(50% - 3px);
  border-radius: 9px;
  background: var(--ot-surface);
  box-shadow:
    0 1px 2px rgba(20, 22, 46, 0.08),
    0 4px 12px -4px rgba(76, 64, 196, 0.3);
  transition: transform var(--ot-d-slow) var(--ot-ease-spring);
}

.rv__pill.is-second {
  transform: translateX(100%);
}

html[dir='rtl'] .rv__pill.is-second {
  transform: translateX(-100%);
}

.rv__opt {
  position: relative;
  z-index: 1;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  height: 34px;
  padding: 0 14px;
  border: none;
  border-radius: 9px;
  background: transparent;
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 800;
  color: var(--ot-text-muted);
  white-space: nowrap;
  cursor: pointer;
  transition: color var(--ot-d-base) var(--ot-ease);
}

.rv__opt.is-active {
  color: var(--ot-brand-700);
}

.rv__opt:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.rv__actions {
  display: flex;
  gap: 8px;
}

/* Metrics: equal cells divided by hairlines */
.rv__metrics {
  position: relative;
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(128px, 1fr));
  margin: 0;
  border-top: 1px solid var(--ot-border-soft);
}

.rv__metric {
  display: grid;
  gap: 3px;
  padding: 12px 18px;
  border-inline-start: 1px solid var(--ot-border-soft);
  animation: metric-in 520ms var(--ot-ease-out) backwards;
  animation-delay: calc(240ms + var(--m) * 60ms);
}

.rv__metric:first-child {
  border-inline-start: none;
}

@keyframes metric-in {
  0% {
    opacity: 0;
    transform: translateY(8px);
  }
  100% {
    opacity: 1;
    transform: none;
  }
}

.rv__label {
  font-size: 0.62rem;
  font-weight: 800;
  letter-spacing: 0.1em;
  text-transform: uppercase;
  color: var(--ot-text-faint);
}

.rv__value {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  margin: 0;
  font-size: var(--ot-t-md);
  font-weight: 800;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.rv__metric.tone-good .rv__value {
  color: #047857;
}

.rv__metric.tone-bad .rv__value {
  color: #be123c;
}

@media (max-width: 720px) {
  .rv__head {
    padding: 16px;
  }

  .rv__compare,
  .rv__actions {
    width: 100%;
  }

  .rv__actions {
    justify-content: flex-end;
  }
}
</style>
