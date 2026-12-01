<template>
  <button
    type="button"
    class="chip"
    :class="{ 'is-loading': loading }"
    :style="{ '--tint': role.tint }"
    :disabled="disabled"
    @click="$emit('select', role.value)"
  >
    <span class="chip__icon">
      <span v-if="loading" class="chip__spinner" aria-hidden="true"></span>
      <i v-else :class="role.icon" aria-hidden="true"></i>
    </span>
    <span class="chip__label">{{ role.label }}</span>
    <i class="bi bi-arrow-right-short chip__go" aria-hidden="true"></i>
  </button>
</template>

<script setup>
defineProps({
  role: { type: Object, required: true },
  loading: { type: Boolean, default: false },
  disabled: { type: Boolean, default: false },
})

defineEmits(['select'])
</script>

<style scoped>
.chip {
  position: relative;
  display: flex;
  align-items: center;
  gap: var(--ot-s-2);
  width: 100%;
  padding: 10px 12px;
  border-radius: var(--ot-r-sm);
  background: var(--ot-glass-strong);
  border: 1px solid var(--ot-border);
  box-shadow: var(--ot-shadow-sm);
  backdrop-filter: blur(12px);
  -webkit-backdrop-filter: blur(12px);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: var(--ot-text-muted);
  cursor: pointer;
  overflow: hidden;
  text-align: start;
  transition:
    transform var(--ot-d-base) var(--ot-ease-spring),
    border-color var(--ot-d-base) var(--ot-ease),
    background var(--ot-d-base) var(--ot-ease),
    color var(--ot-d-base) var(--ot-ease);
}

.chip::before {
  content: '';
  position: absolute;
  inset: 0;
  background: radial-gradient(
    120% 100% at 0% 50%,
    color-mix(in srgb, var(--tint) 22%, transparent),
    transparent 70%
  );
  opacity: 0;
  transition: opacity var(--ot-d-base) var(--ot-ease);
}

.chip:hover:not(:disabled) {
  transform: translateY(-2px);
  border-color: color-mix(in srgb, var(--tint) 55%, transparent);
  color: var(--ot-text);
  box-shadow: var(--ot-shadow-sm);
}

.chip:hover:not(:disabled)::before {
  opacity: 1;
}

.chip:active:not(:disabled) {
  transform: translateY(0) scale(0.985);
}

.chip:disabled {
  cursor: not-allowed;
  opacity: 0.5;
}

.chip:focus-visible {
  outline: 2px solid var(--ot-brand-500);
  outline-offset: 2px;
}

.chip__icon {
  position: relative;
  z-index: 1;
  display: grid;
  place-items: center;
  width: 26px;
  height: 26px;
  flex-shrink: 0;
  border-radius: var(--ot-r-xs);
  background: color-mix(in srgb, var(--tint) 16%, transparent);
  color: var(--tint);
  font-size: 13px;
}

.chip__label {
  position: relative;
  z-index: 1;
  flex: 1;
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.chip__go {
  position: relative;
  z-index: 1;
  font-size: 16px;
  opacity: 0;
  color: var(--tint);
  transform: translateX(-6px);
  transition:
    opacity var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-spring);
}

html[dir='rtl'] .chip__go {
  transform: translateX(6px) rotate(180deg);
}

.chip:hover:not(:disabled) .chip__go {
  opacity: 1;
  transform: translateX(0);
}

html[dir='rtl'] .chip:hover:not(:disabled) .chip__go {
  transform: translateX(0) rotate(180deg);
}

.chip__spinner {
  width: 13px;
  height: 13px;
  border-radius: 50%;
  border: 2px solid color-mix(in srgb, var(--tint) 30%, transparent);
  border-top-color: var(--tint);
  animation: chip-spin 620ms linear infinite;
}

@keyframes chip-spin {
  to {
    transform: rotate(360deg);
  }
}

@media (hover: none) {
  .chip {
    min-height: 48px;
  }

  .chip__go {
    opacity: 0.6;
    transform: none;
  }
}

@media (prefers-reduced-motion: reduce) {
  .chip,
  .chip__go {
    transition: none;
  }

  .chip:hover:not(:disabled) {
    transform: none;
  }
}
</style>
