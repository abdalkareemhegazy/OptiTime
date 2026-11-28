<template>
  <transition name="gp">
    <button
      v-if="visible"
      type="button"
      class="gp"
      :class="{ 'is-ready': ready }"
      :style="{ '--p': progress }"
      @click="open"
    >
      <span class="gp__dial" aria-hidden="true">
        <i v-if="ready" class="bi bi-check-lg"></i>
        <i v-else class="bi bi-cpu gp__cpu"></i>
      </span>
      <span class="gp__text">
        <b>{{ label }}</b>
        <small v-if="!ready">{{ progress }}%</small>
      </span>
      <span v-if="ready" class="gp__cta">
        {{ t('nav.generation.open') }}
        <i class="bi bi-arrow-right gp__arrow" aria-hidden="true"></i>
      </span>
    </button>
  </transition>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { useCoordinatorScheduleStore } from '@/features/coordinator-schedule/model/stores/coordinatorSchedule.store'
import { useLoadingStore } from '@/store/loading.store'

/**
 * Generation runs on the server, so it follows the user around the app:
 * progress while it runs, then a shortcut to review the result.
 * Hidden on the schedule page, which shows its own solver view.
 */
const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const loadingStore = useLoadingStore()
const scheduleStore = useCoordinatorScheduleStore()

const SCHEDULE_ROUTE = 'coordinator-weekly-schedule'

const running = computed(
  () => loadingStore.generationState.active && loadingStore.generationState.inline,
)
const ready = computed(
  () => !running.value && scheduleStore.reviewPending && Boolean(scheduleStore.generatedDraft),
)
const visible = computed(() => route.name !== SCHEDULE_ROUTE && (running.value || ready.value))
const progress = computed(() => Math.round(Number(loadingStore.generationState.progress) || 0))

const label = computed(() => {
  if (ready.value) return t('nav.generation.ready')
  return loadingStore.generationState.status === 'queued'
    ? t('nav.generation.queued')
    : t('nav.generation.running')
})

function open() {
  router.push({ name: SCHEDULE_ROUTE })
}
</script>

<style scoped>
.gp {
  position: fixed;
  bottom: 20px;
  inset-inline-end: 20px;
  z-index: 55;
  display: flex;
  align-items: center;
  gap: 11px;
  padding: 8px 16px 8px 8px;
  padding-inline: 8px 16px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, var(--ot-surface) 92%, transparent);
  backdrop-filter: blur(16px) saturate(160%);
  -webkit-backdrop-filter: blur(16px) saturate(160%);
  box-shadow: var(--ot-shadow-xl);
  font: inherit;
  color: var(--ot-text);
  text-align: start;
  cursor: pointer;
  transition:
    transform var(--ot-d-base) var(--ot-ease-spring),
    border-color var(--ot-d-base) var(--ot-ease);
}

.gp:hover {
  transform: translateY(-2px);
  border-color: var(--ot-brand-300);
}

.gp:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring), var(--ot-shadow-xl);
}

/* Progress dial: a conic ring filling with the job's real progress. */
.gp__dial {
  position: relative;
  display: grid;
  place-items: center;
  width: 38px;
  height: 38px;
  flex-shrink: 0;
  border-radius: 50%;
  background: conic-gradient(var(--ot-brand-500) calc(var(--p) * 1%), var(--ot-surface-3) 0);
  transition: background var(--ot-d-slow) var(--ot-ease);
}

.gp__dial::before {
  content: '';
  position: absolute;
  inset: 4px;
  border-radius: 50%;
  background: var(--ot-surface);
}

.gp__dial i {
  position: relative;
  font-size: 15px;
  color: var(--ot-brand-600);
}

.gp__cpu {
  animation: pulse 1.4s var(--ot-ease) infinite;
}

@keyframes pulse {
  50% {
    transform: scale(1.18);
    opacity: 0.6;
  }
}

.gp__text {
  display: grid;
  /* An implicit auto column is sized to the widest child and never shrinks. */
  grid-template-columns: minmax(0, 1fr);
  gap: 1px;
  min-width: 0;
}

.gp__text b {
  font-size: var(--ot-t-sm);
  font-weight: 800;
  white-space: nowrap;
}

.gp__text small {
  font-size: 0.7rem;
  font-weight: 700;
  color: var(--ot-text-muted);
  font-variant-numeric: tabular-nums;
}

.gp.is-ready {
  border-color: color-mix(in srgb, var(--ot-emerald) 45%, var(--ot-border));
}

.gp.is-ready .gp__dial {
  background: linear-gradient(140deg, var(--ot-emerald), #059669);
  animation: pop 700ms var(--ot-ease-spring);
}

.gp.is-ready .gp__dial::before {
  display: none;
}

.gp.is-ready .gp__dial i {
  color: #fff;
}

@keyframes pop {
  0% {
    transform: scale(0.6);
  }
  60% {
    transform: scale(1.12);
  }
  100% {
    transform: none;
  }
}

.gp__cta {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  margin-inline-start: 4px;
  padding: 5px 11px;
  border-radius: var(--ot-r-pill);
  background: linear-gradient(120deg, var(--ot-brand-500), var(--ot-brand-700));
  color: #fff;
  font-size: var(--ot-t-xs);
  font-weight: 800;
}

.gp__arrow {
  transition: transform var(--ot-d-base) var(--ot-ease-spring);
}

html[dir='rtl'] .gp__arrow {
  transform: scaleX(-1);
}

.gp:hover .gp__arrow {
  transform: translateX(3px);
}

html[dir='rtl'] .gp:hover .gp__arrow {
  transform: scaleX(-1) translateX(3px);
}

.gp-enter-active {
  transition:
    opacity var(--ot-d-base) var(--ot-ease),
    translate var(--ot-d-slow) var(--ot-ease-spring);
}

.gp-leave-active {
  transition:
    opacity var(--ot-d-fast) var(--ot-ease),
    translate var(--ot-d-base) var(--ot-ease);
}

.gp-enter-from,
.gp-leave-to {
  opacity: 0;
  translate: 0 20px;
}

@media (max-width: 560px) {
  .gp {
    inset-inline: 12px;
    justify-content: flex-start;
  }

  .gp__cta {
    margin-inline-start: auto;
  }
}
</style>
