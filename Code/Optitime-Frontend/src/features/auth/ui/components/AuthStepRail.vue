<template>
  <ol class="rail" :aria-label="t(labelKey)" :style="{ '--steps': steps.length }">
    <li
      v-for="(step, index) in steps"
      :key="step.key"
      class="rail__step"
      :class="{ 'is-done': index < active, 'is-current': index === active }"
      :aria-current="index === active ? 'step' : undefined"
    >
      <span class="rail__node" aria-hidden="true">
        <i :class="index < active ? 'bi bi-check-lg' : step.icon"></i>
      </span>
      <span class="rail__label">{{ t(step.labelKey) }}</span>
    </li>
  </ol>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

/** Where the person is in a few steps: equal columns, a line from each to the next. */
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

const active = computed(() =>
  Math.max(
    0,
    props.steps.findIndex((step) => step.key === props.current),
  ),
)
</script>

<style scoped>
.rail {
  --node: var(--ot-control-sm);

  display: grid;
  grid-template-columns: repeat(var(--steps), minmax(0, 1fr));
  margin: 0;
  padding: 0;
  list-style: none;
}

.rail__step {
  position: relative;
  display: grid;
  justify-items: center;
  gap: var(--ot-s-2);
}

/* The line to the next step, from the edge of one circle to the edge of the other. */
.rail__step:not(:last-child)::before,
.rail__step:not(:last-child)::after {
  content: '';
  position: absolute;
  inset-block-start: calc(var(--node) / 2 - 1px);
  inset-inline-start: calc(50% + var(--node) / 2 + var(--ot-s-2));
  inline-size: calc(100% - var(--node) - var(--ot-s-4));
  block-size: 2px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-border);
}

.rail__step:not(:last-child)::after {
  background: var(--ot-success);
  transform: scaleX(0);
  transform-origin: right;
  transition: transform var(--ot-d-stage) var(--ot-ease-out);
}

html[dir='ltr'] .rail__step:not(:last-child)::after {
  transform-origin: left;
}

.rail__step.is-done::after {
  transform: scaleX(1) !important;
}

.rail__node {
  display: grid;
  place-items: center;
  inline-size: var(--node);
  block-size: var(--node);
  border: 1px solid var(--ot-border-strong);
  border-radius: 50%;
  background: var(--ot-surface);
  font-size: var(--ot-t-sm);
  line-height: 1;
  color: var(--ot-text-faint);
  transition:
    background-color var(--ot-d-base) var(--ot-ease),
    border-color var(--ot-d-base) var(--ot-ease),
    color var(--ot-d-base) var(--ot-ease),
    box-shadow var(--ot-d-slow) var(--ot-ease-out);
}

.is-current .rail__node {
  border-color: var(--ot-brand-600);
  background: var(--ot-brand-600);
  color: var(--ot-on-brand);
  box-shadow: 0 0 0 4px var(--ot-brand-100);
}

.is-done .rail__node {
  border-color: var(--ot-success);
  background: var(--ot-success-wash);
  color: var(--ot-success);
}

.rail__label {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  line-height: var(--ot-lh-snug);
  color: var(--ot-text-faint);
  text-align: center;
}

.is-current .rail__label {
  color: var(--ot-text);
}
</style>
