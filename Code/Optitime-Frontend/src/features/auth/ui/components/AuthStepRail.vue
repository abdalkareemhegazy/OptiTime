<template>
  <ol class="rail" :aria-label="t(labelKey)">
    <li
      v-for="(step, index) in steps"
      :key="step.key"
      class="rail__step"
      :class="{
        'is-done': index < activeIndex,
        'is-current': index === activeIndex,
      }"
      :aria-current="index === activeIndex ? 'step' : undefined"
    >
      <span class="rail__node">
        <i v-if="index < activeIndex" class="bi bi-check-lg" aria-hidden="true"></i>
        <i v-else :class="step.icon" aria-hidden="true"></i>
        <span v-if="index === activeIndex" class="rail__halo" aria-hidden="true"></span>
      </span>

      <span class="rail__label">{{ t(step.labelKey) }}</span>

      <span v-if="index < steps.length - 1" class="rail__track" aria-hidden="true">
        <span class="rail__fill"></span>
      </span>
    </li>
  </ol>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

const props = defineProps({
  current: { type: String, required: true },
  /** `[{ key, icon, labelKey }]`; defaults to the password-recovery steps. */
  steps: {
    type: Array,
    default: () => [
      { key: 'email', icon: 'bi bi-envelope', labelKey: 'pages.forgotPassword.rail.email' },
      { key: 'code', icon: 'bi bi-shield-lock', labelKey: 'pages.forgotPassword.rail.code' },
      { key: 'reset', icon: 'bi bi-key', labelKey: 'pages.forgotPassword.rail.reset' },
    ],
  },
  labelKey: { type: String, default: 'pages.forgotPassword.rail.label' },
})

const { t } = useI18n()

const activeIndex = computed(() => {
  const index = props.steps.findIndex((step) => step.key === props.current)
  return index === -1 ? 0 : index
})
</script>

<style scoped>
.rail {
  display: flex;
  align-items: flex-start;
  gap: 0;
  margin: 0;
  padding: 0;
  list-style: none;
}

.rail__step {
  position: relative;
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: var(--ot-s-2);
  flex: 1;
  min-width: 0;
}

.rail__step:last-child {
  flex: 0 0 auto;
}

/* ---- Node ------------------------------------------------------------ */

.rail__node {
  position: relative;
  display: grid;
  place-items: center;
  width: 38px;
  height: 38px;
  border-radius: 50%;
  background: var(--ot-surface-3);
  border: 1.5px solid var(--ot-border);
  color: var(--ot-text-faint);
  font-size: 15px;
  transition:
    background var(--ot-d-base) var(--ot-ease),
    border-color var(--ot-d-base) var(--ot-ease),
    color var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-spring);
}

.rail__step.is-done .rail__node {
  background: color-mix(in srgb, var(--ot-emerald) 14%, #ffffff);
  border-color: color-mix(in srgb, var(--ot-emerald) 55%, transparent);
  color: #047857;
}

.rail__step.is-current .rail__node {
  background: linear-gradient(135deg, var(--ot-brand-500), var(--ot-brand-700));
  border-color: transparent;
  color: #fff;
  transform: scale(1.08);
  box-shadow: var(--ot-shadow-glow-soft);
}

.rail__halo {
  position: absolute;
  inset: -6px;
  border-radius: 50%;
  border: 1px solid var(--ot-brand-400);
  opacity: 0.5;
  animation: halo 2.4s var(--ot-ease) infinite;
}

@keyframes halo {
  0% {
    transform: scale(0.9);
    opacity: 0.55;
  }
  100% {
    transform: scale(1.35);
    opacity: 0;
  }
}

/* ---- Label ------------------------------------------------------------ */

.rail__label {
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: var(--ot-text-faint);
  text-align: center;
  transition: color var(--ot-d-base) var(--ot-ease);
}

.rail__step.is-current .rail__label {
  color: var(--ot-text);
}

.rail__step.is-done .rail__label {
  color: var(--ot-text-muted);
}

/* ---- Connector -------------------------------------------------------- */

.rail__track {
  position: absolute;
  top: 19px;
  inset-inline-start: calc(50% + 24px);
  width: calc(100% - 48px);
  height: 2px;
  border-radius: 2px;
  background: var(--ot-border);
  overflow: hidden;
}

.rail__fill {
  position: absolute;
  inset: 0;
  border-radius: inherit;
  background: linear-gradient(90deg, var(--ot-emerald), var(--ot-brand-400));
  transform: scaleX(0);
  transform-origin: left center;
  transition: transform var(--ot-d-slow) var(--ot-ease-out);
}

html[dir='rtl'] .rail__fill {
  transform-origin: right center;
}

.rail__step.is-done .rail__fill {
  transform: scaleX(1);
}

@media (prefers-reduced-motion: reduce) {
  .rail__halo {
    animation: none;
  }

  .rail__node,
  .rail__fill {
    transition: none;
  }
}
</style>
