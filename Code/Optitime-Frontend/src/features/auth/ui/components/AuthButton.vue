<template>
  <button
    class="btn"
    :class="[`btn--${variant}`, { 'btn--block': block, 'is-loading': loading }]"
    :type="type"
    :disabled="disabled || loading"
    :aria-busy="loading ? 'true' : 'false'"
  >
    <span class="btn__sheen" aria-hidden="true"></span>

    <span class="btn__content">
      <span v-if="loading" class="btn__spinner" aria-hidden="true"></span>
      <i v-else-if="icon" :class="[icon, 'btn__icon']" aria-hidden="true"></i>
      <span class="btn__label">
        <template v-if="loading && loadingLabel">{{ loadingLabel }}</template>
        <slot v-else />
      </span>
    </span>
  </button>
</template>

<script setup>
defineProps({
  variant: {
    type: String,
    default: 'primary',
    validator: (value) => ['primary', 'ghost', 'link'].includes(value),
  },
  type: { type: String, default: 'button' },
  disabled: { type: Boolean, default: false },
  loading: { type: Boolean, default: false },
  loadingLabel: { type: String, default: '' },
  icon: { type: String, default: '' },
  block: { type: Boolean, default: false },
})
</script>

<style scoped>
.btn {
  position: relative;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  padding: 15px var(--ot-s-6);
  border: none;
  border-radius: var(--ot-r-md);
  font: inherit;
  font-size: var(--ot-t-base);
  font-weight: 700;
  cursor: pointer;
  overflow: hidden;
  isolation: isolate;
  transition:
    transform var(--ot-d-base) var(--ot-ease-spring),
    box-shadow var(--ot-d-base) var(--ot-ease),
    background var(--ot-d-base) var(--ot-ease),
    border-color var(--ot-d-base) var(--ot-ease),
    color var(--ot-d-base) var(--ot-ease),
    opacity var(--ot-d-base) var(--ot-ease);
}

.btn--block {
  width: 100%;
}

.btn__content {
  position: relative;
  z-index: 2;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: var(--ot-s-2);
}

.btn__icon {
  font-size: 15px;
  transition: transform var(--ot-d-base) var(--ot-ease-spring);
}

.btn:hover:not(:disabled) .btn__icon {
  transform: translateX(2px);
}

html[dir='rtl'] .btn:hover:not(:disabled) .btn__icon {
  transform: translateX(-2px);
}

/* ---- Primary --------------------------------------------------------- */

.btn--primary {
  background: linear-gradient(
    120deg,
    var(--ot-brand-500),
    var(--ot-brand-700) 40%,
    var(--ot-violet) 60%,
    var(--ot-brand-500)
  );
  background-size: 260% 100%;
  color: #fff;
  box-shadow: var(--ot-shadow-glow-soft);
  /* Slow drift keeps the primary action feeling alive at rest. */
  animation: gradient-drift 9s var(--ot-ease) infinite alternate;
}

@keyframes gradient-drift {
  0% {
    background-position: 0% 0;
  }
  100% {
    background-position: 100% 0;
  }
}

.btn--primary:hover:not(:disabled) {
  transform: translateY(-2px);
  box-shadow: var(--ot-shadow-glow);
}

.btn--primary:active:not(:disabled) {
  transform: translateY(0) scale(0.985);
}

/* Sheen sweep on hover */
.btn__sheen {
  position: absolute;
  inset: 0;
  z-index: 1;
  background: linear-gradient(
    100deg,
    transparent 25%,
    rgba(255, 255, 255, 0.28) 48%,
    transparent 72%
  );
  transform: translateX(-120%);
  pointer-events: none;
}

.btn--primary:hover:not(:disabled) .btn__sheen {
  animation: sheen 780ms var(--ot-ease-out);
}

@keyframes sheen {
  to {
    transform: translateX(120%);
  }
}

/* ---- Ghost ----------------------------------------------------------- */

.btn--ghost {
  background: var(--ot-surface-2);
  border: 1.5px solid var(--ot-border-strong);
  color: var(--ot-text-muted);
}

.btn--ghost:hover:not(:disabled) {
  background: var(--ot-surface-3);
  border-color: var(--ot-brand-300);
  color: var(--ot-text);
  transform: translateY(-1px);
  box-shadow: var(--ot-shadow-sm);
}

/* ---- Link ------------------------------------------------------------ */

.btn--link {
  padding: 2px 4px;
  background: transparent;
  color: var(--ot-brand-600);
  font-size: var(--ot-t-sm);
  font-weight: 700;
  border-radius: var(--ot-r-xs);
}

.btn--link:hover:not(:disabled) {
  color: var(--ot-brand-700);
  background: rgba(109, 94, 252, 0.08);
}

.btn--link .btn__sheen {
  display: none;
}

/* ---- States ----------------------------------------------------------- */

.btn:disabled {
  cursor: not-allowed;
  opacity: 0.55;
}

.btn.is-loading {
  cursor: progress;
  opacity: 0.9;
}

.btn:focus-visible {
  outline: 2px solid var(--ot-brand-500);
  outline-offset: 3px;
}

.btn__spinner {
  width: 15px;
  height: 15px;
  border-radius: 50%;
  border: 2px solid rgba(255, 255, 255, 0.3);
  border-top-color: #fff;
  animation: spin 620ms linear infinite;
}

.btn--ghost .btn__spinner {
  border-color: var(--ot-border-strong);
  border-top-color: var(--ot-brand-600);
}

@keyframes spin {
  to {
    transform: rotate(360deg);
  }
}

@media (max-height: 700px) {
  .btn--primary,
  .btn--ghost {
    padding-block: 12px;
  }
}

/* Comfortable touch targets on phones. */
@media (hover: none) {
  .btn--primary,
  .btn--ghost {
    min-height: 52px;
  }

  .btn--link {
    min-height: 44px;
    padding-inline: 8px;
  }

  .btn--primary:hover:not(:disabled) {
    transform: none;
    box-shadow: var(--ot-shadow-glow-soft);
  }
}

@media (prefers-reduced-motion: reduce) {
  .btn,
  .btn__icon {
    transition: none;
  }

  .btn--primary {
    animation: none;
  }

  .btn--primary:hover:not(:disabled) {
    transform: none;
  }

  .btn__sheen {
    display: none;
  }
}
</style>
