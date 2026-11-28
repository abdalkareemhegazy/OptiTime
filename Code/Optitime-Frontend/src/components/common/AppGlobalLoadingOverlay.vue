<template>
  <Transition name="ov">
    <div v-if="isLoading" class="ov" role="status" aria-live="polite" :aria-busy="true">
      <div class="ov__scrim"></div>

      <div class="ov__stack">
        <!-- Determinate ring while the solver reports real progress. -->
        <div v-if="isGenerating" class="ring" :style="{ '--pct': progress }">
          <div class="ring__track">
            <div class="ring__fill"></div>
            <div class="ring__core">
              <span class="ring__value">{{ progress }}<small>%</small></span>
              <span class="ring__state" :class="`ring__state--${statusKey}`">
                {{ t(`common.overlay.generation.statusLabels.${statusKey}`) }}
              </span>
            </div>
          </div>
        </div>

        <!-- Indeterminate orbit for ordinary requests. -->
        <div v-else class="orbit" aria-hidden="true">
          <span class="orbit__dot"></span>
          <span class="orbit__dot"></span>
          <span class="orbit__dot"></span>
          <span class="orbit__core"></span>
        </div>

        <h2 class="ov__title">{{ title }}</h2>
        <p class="ov__text">{{ subtitle }}</p>

        <div v-if="isGenerating" class="ov__meta">
          <div class="meta">
            <span class="meta__key">{{ t('common.overlay.generation.algorithm') }}</span>
            <span class="meta__val">{{ algorithmLabel }}</span>
          </div>
          <div class="meta">
            <span class="meta__key">{{ t('common.overlay.generation.jobId') }}</span>
            <span class="meta__val meta__val--mono">{{ shortJobId }}</span>
          </div>
        </div>

        <p v-if="isGenerating" class="ov__hint">
          <i class="bi bi-info-circle" aria-hidden="true"></i>
          {{ t('common.overlay.generation.hint') }}
        </p>
      </div>
    </div>
  </Transition>
</template>

<script setup>
import { computed } from 'vue'
import { storeToRefs } from 'pinia'
import { useI18n } from 'vue-i18n'
import { useLoadingStore } from '@/store/loading.store'

const { t } = useI18n()
const loadingStore = useLoadingStore()
const { isLoading, generationState, activeRequests } = storeToRefs(loadingStore)

const KNOWN_STATUSES = ['queued', 'running', 'completed', 'failed']

// Inline generation is shown by its own page (see loading.store).
const isGenerating = computed(() => generationState.value.active && !generationState.value.inline)
const progress = computed(() => Math.round(Number(generationState.value.progress) || 0))

const statusKey = computed(() => {
  const status = `${generationState.value.status || ''}`.toLowerCase()
  return KNOWN_STATUSES.includes(status) ? status : 'processing'
})

const algorithmLabel = computed(() => {
  const algorithm = `${generationState.value.algorithm || ''}`.toLowerCase()
  const key = `common.overlay.generation.algorithms.${algorithm}`
  const translated = t(key)
  return translated === key ? algorithm || '—' : translated
})

/** Full UUIDs overflow the layout and tell the user nothing. */
const shortJobId = computed(() => {
  const id = `${generationState.value.jobId || ''}`
  return id ? id.slice(0, 8) : '—'
})

const title = computed(() =>
  isGenerating.value ? t('common.overlay.generation.title') : t('common.overlay.title'),
)

const subtitle = computed(() => {
  if (isGenerating.value) {
    return (
      generationState.value.message || t(`common.overlay.generation.statuses.${statusKey.value}`)
    )
  }
  const count = activeRequests.value
  if (count > 1) return t('common.overlay.requests', { count })
  return t('common.overlay.subtitle')
})
</script>

<style scoped>
.ov {
  position: fixed;
  inset: 0;
  z-index: 3000;
  display: grid;
  place-items: center;
  padding: var(--ot-s-6);
}

.ov__scrim {
  position: absolute;
  inset: 0;
  background:
    radial-gradient(70% 60% at 50% 45%, rgba(24, 20, 68, 0.5) 0%, transparent 70%),
    rgba(9, 11, 32, 0.66);
  backdrop-filter: blur(14px) saturate(130%);
  -webkit-backdrop-filter: blur(14px) saturate(130%);
}

/* No panel: the loader and its copy float directly on the scrim. */
.ov__stack {
  position: relative;
  display: flex;
  flex-direction: column;
  align-items: center;
  width: min(94vw, 360px);
  text-align: center;
}

/* ---- Determinate ring ------------------------------------------------- */

.ring {
  display: grid;
  place-items: center;
  margin-bottom: var(--ot-s-6);
}

.ring__track {
  position: relative;
  width: 138px;
  height: 138px;
  border-radius: 50%;
  display: grid;
  place-items: center;
  background: rgba(255, 255, 255, 0.09);
}

.ring__fill {
  position: absolute;
  inset: 0;
  border-radius: 50%;
  background: conic-gradient(
    var(--ot-brand-400) 0%,
    var(--ot-cyan) calc(var(--pct) * 0.6%),
    var(--ot-brand-300) calc(var(--pct) * 1%),
    transparent calc(var(--pct) * 1%)
  );
  transition: background var(--ot-d-slow) var(--ot-ease-out);
  mask: radial-gradient(circle, transparent 58%, #000 59%);
  -webkit-mask: radial-gradient(circle, transparent 58%, #000 59%);
}

.ring__track::after {
  content: '';
  position: absolute;
  inset: -10px;
  border-radius: 50%;
  box-shadow: 0 0 40px rgba(109, 94, 252, 0.55);
  animation: halo 2.6s var(--ot-ease) infinite;
}

@keyframes halo {
  0%,
  100% {
    opacity: 0.35;
  }
  50% {
    opacity: 0.9;
  }
}

.ring__core {
  position: relative;
  z-index: 1;
  display: grid;
  place-items: center;
  gap: 3px;
}

.ring__value {
  font-size: 2rem;
  font-weight: 800;
  letter-spacing: -0.03em;
  color: #fff;
  font-variant-numeric: tabular-nums;
  line-height: 1;
}

.ring__value small {
  font-size: 0.9rem;
  font-weight: 700;
  color: rgba(255, 255, 255, 0.55);
  margin-inline-start: 1px;
}

.ring__state {
  font-size: 0.62rem;
  font-weight: 800;
  letter-spacing: 0.1em;
  text-transform: uppercase;
  color: var(--ot-cyan-soft);
}

.ring__state--failed {
  color: var(--ot-danger);
}

.ring__state--completed {
  color: var(--ot-emerald);
}

/* ---- Indeterminate orbit ------------------------------------------------ */

.orbit {
  position: relative;
  width: 78px;
  height: 78px;
  margin-bottom: var(--ot-s-6);
}

.orbit__dot {
  position: absolute;
  inset: 0;
  animation: orbit-spin 1.5s var(--ot-ease) infinite;
}

.orbit__dot::before {
  content: '';
  position: absolute;
  top: 0;
  left: 50%;
  width: 12px;
  height: 12px;
  margin-inline-start: -6px;
  border-radius: 50%;
  background: var(--ot-brand-300);
  box-shadow: 0 0 14px var(--ot-brand-400);
}

.orbit__dot:nth-child(2) {
  animation-delay: -0.18s;
}

.orbit__dot:nth-child(2)::before {
  background: var(--ot-cyan);
  box-shadow: 0 0 14px var(--ot-cyan);
  width: 10px;
  height: 10px;
  margin-inline-start: -5px;
}

.orbit__dot:nth-child(3) {
  animation-delay: -0.36s;
}

.orbit__dot:nth-child(3)::before {
  background: var(--ot-violet);
  box-shadow: 0 0 14px var(--ot-violet);
  width: 8px;
  height: 8px;
  margin-inline-start: -4px;
}

@keyframes orbit-spin {
  to {
    transform: rotate(360deg);
  }
}

.orbit__core {
  position: absolute;
  inset: 27px;
  border-radius: 50%;
  background: linear-gradient(140deg, var(--ot-brand-400), var(--ot-brand-700));
  box-shadow: 0 0 26px rgba(109, 94, 252, 0.7);
  animation: core-pulse 1.5s var(--ot-ease) infinite;
}

@keyframes core-pulse {
  0%,
  100% {
    transform: scale(0.85);
    opacity: 0.85;
  }
  50% {
    transform: scale(1);
    opacity: 1;
  }
}

/* ---- Copy ---------------------------------------------------------------- */

.ov__title {
  margin: 0 0 7px;
  font-size: var(--ot-t-lg);
  font-weight: 800;
  letter-spacing: -0.025em;
  color: #fff;
}

.ov__text {
  margin: 0;
  font-size: var(--ot-t-sm);
  line-height: var(--ot-lh-snug);
  color: rgba(255, 255, 255, 0.68);
}

/* ---- Meta ---------------------------------------------------------------- */

.ov__meta {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: var(--ot-s-2);
  width: 100%;
  margin-top: var(--ot-s-6);
}

.meta {
  display: flex;
  flex-direction: column;
  gap: 3px;
  padding: 10px 13px;
  border-radius: var(--ot-r-sm);
  background: rgba(255, 255, 255, 0.07);
  text-align: start;
}

.meta__key {
  font-size: 0.62rem;
  font-weight: 700;
  letter-spacing: 0.08em;
  text-transform: uppercase;
  color: rgba(255, 255, 255, 0.45);
}

.meta__val {
  font-size: var(--ot-t-sm);
  font-weight: 700;
  color: #fff;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.meta__val--mono {
  font-family: ui-monospace, 'SFMono-Regular', 'Cascadia Mono', monospace;
  font-size: var(--ot-t-xs);
  letter-spacing: 0.02em;
  direction: ltr;
  text-align: start;
}

.ov__hint {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  margin: var(--ot-s-4) 0 0;
  font-size: var(--ot-t-xs);
  color: rgba(255, 255, 255, 0.45);
}

/* ---- Transitions ---------------------------------------------------------- */

.ov-enter-active,
.ov-leave-active {
  transition: opacity var(--ot-d-base) var(--ot-ease);
}

.ov-enter-from,
.ov-leave-to {
  opacity: 0;
}

.ov-enter-active .ov__stack {
  animation: stack-in 520ms var(--ot-ease-spring);
}

@keyframes stack-in {
  0% {
    opacity: 0;
    transform: translateY(18px) scale(0.94);
  }
  100% {
    opacity: 1;
    transform: translateY(0) scale(1);
  }
}

@media (max-width: 480px) {
  .ring__track {
    width: 118px;
    height: 118px;
  }

  .ring__value {
    font-size: 1.7rem;
  }
}

@media (prefers-reduced-motion: reduce) {
  .ring__track::after,
  .orbit__core {
    animation: none;
  }

  .orbit__dot {
    animation-duration: 2.4s;
  }

  .ov-enter-active .ov__stack {
    animation: none;
  }
}
</style>
