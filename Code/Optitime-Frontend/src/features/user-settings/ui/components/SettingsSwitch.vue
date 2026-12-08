<template>
  <button
    type="button"
    class="sw"
    :class="{ 'is-on': modelValue, 'is-loading': loading }"
    role="switch"
    :aria-checked="modelValue ? 'true' : 'false'"
    :aria-label="label"
    :disabled="disabled || loading"
    @click="$emit('update:modelValue', !modelValue)"
  >
    <span class="sw__knob">
      <i class="bi bi-check-lg sw__tick" aria-hidden="true"></i>
    </span>
  </button>
</template>

<script setup>
defineProps({
  modelValue: { type: Boolean, default: false },
  label: { type: String, required: true },
  disabled: { type: Boolean, default: false },
  loading: { type: Boolean, default: false },
})

defineEmits(['update:modelValue'])
</script>

<style scoped>
.sw {
  position: relative;
  flex-shrink: 0;
  width: 48px;
  height: 28px;
  padding: 0;
  border: none;
  border-radius: var(--ot-r-pill);
  background: var(--ot-border-strong);
  cursor: pointer;
  overflow: hidden;
  transition:
    background var(--ot-d-base) var(--ot-ease),
    box-shadow var(--ot-d-base) var(--ot-ease);
}

.sw::before {
  content: '';
  position: absolute;
  inset: 0;
  background: linear-gradient(120deg, var(--ot-brand-500), var(--ot-violet));
  opacity: 0;
  transition: opacity var(--ot-d-base) var(--ot-ease);
}

.sw.is-on::before {
  opacity: 1;
}

.sw.is-on {
  box-shadow: 0 4px 14px -4px rgba(109, 94, 252, 0.55);
}

.sw:disabled {
  cursor: not-allowed;
  opacity: 0.55;
}

.sw:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.sw__knob {
  position: absolute;
  top: 3px;
  inset-inline-start: 3px;
  display: grid;
  place-items: center;
  width: 22px;
  height: 22px;
  border-radius: var(--ot-r-pill);
  background: #fff;
  box-shadow: 0 2px 6px rgba(20, 22, 46, 0.22);
  transition:
    transform var(--ot-d-slow) var(--ot-ease-spring),
    width var(--ot-d-base) var(--ot-ease-spring);
}

.sw.is-on .sw__knob {
  transform: translateX(20px);
}

html[dir='rtl'] .sw.is-on .sw__knob {
  transform: translateX(-20px);
}

/* Squash on press: the knob stretches toward where it is about to travel. */
.sw:active:not(:disabled) .sw__knob {
  width: 27px;
}

.sw.is-on:active:not(:disabled) .sw__knob {
  transform: translateX(15px);
}

html[dir='rtl'] .sw.is-on:active:not(:disabled) .sw__knob {
  transform: translateX(-15px);
}

.sw__tick {
  font-size: 12px;
  color: var(--ot-brand-600);
  opacity: 0;
  transform: scale(0.3) rotate(-30deg);
  transition:
    opacity var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-spring);
}

.sw.is-on .sw__tick {
  opacity: 1;
  transform: scale(1) rotate(0);
}

/* Shimmer while the stored value is still loading. */
.sw.is-loading {
  background: linear-gradient(
    90deg,
    var(--ot-surface-3) 0%,
    var(--ot-border) 50%,
    var(--ot-surface-3) 100%
  );
  background-size: 200% 100%;
  animation: sw-shimmer 1.2s linear infinite;
  opacity: 1;
}

.sw.is-loading .sw__knob {
  opacity: 0;
}

@keyframes sw-shimmer {
  to {
    background-position: -200% 0;
  }
}

@media (hover: none) {
  .sw {
    width: 52px;
    height: 30px;
  }

  .sw__knob {
    width: 24px;
    height: 24px;
  }
}
</style>
