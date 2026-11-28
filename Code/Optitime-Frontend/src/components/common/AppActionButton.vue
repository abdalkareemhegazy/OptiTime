<template>
  <component
    :is="tag"
    class="sbtn"
    :class="[`sbtn--${variant}`, { 'is-loading': loading, 'is-disabled': isDisabled }]"
    :type="tag === 'button' ? type : undefined"
    :disabled="tag === 'button' ? isDisabled : undefined"
    :aria-disabled="isDisabled ? 'true' : undefined"
    :aria-busy="loading ? 'true' : undefined"
  >
    <span v-if="loading" class="sbtn__spin" aria-hidden="true"></span>
    <i v-else-if="icon" :class="[icon, 'sbtn__icon']" aria-hidden="true"></i>
    <span class="sbtn__label"><slot /></span>
  </component>
</template>

<script setup>
import { computed } from 'vue'

const props = defineProps({
  variant: { type: String, default: 'ghost' }, // primary | ghost | quiet | danger
  icon: { type: String, default: '' },
  tag: { type: String, default: 'button' },
  type: { type: String, default: 'button' },
  loading: { type: Boolean, default: false },
  disabled: { type: Boolean, default: false },
})

const isDisabled = computed(() => props.disabled || props.loading)
</script>

<style scoped>
.sbtn {
  position: relative;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 7px;
  height: 40px;
  /* Narrow screens: the button gives up padding before it gives up its label. */
  max-width: 100%;
  min-width: 0;
  padding: 0 clamp(10px, 3vw, 16px);
  border-radius: 11px;
  border: 1px solid transparent;
  font: inherit;
  font-size: var(--ot-t-sm);
  font-weight: 700;
  white-space: nowrap;
  cursor: pointer;
  user-select: none;
  overflow: hidden;
  isolation: isolate;
  transition:
    transform var(--ot-d-base) var(--ot-ease-spring),
    background var(--ot-d-fast) var(--ot-ease),
    border-color var(--ot-d-fast) var(--ot-ease),
    box-shadow var(--ot-d-base) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease);
}

/* The label is what shrinks, and it ellipsises rather than being cut mid-word. */
.sbtn__label {
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
}

.sbtn:focus-visible,
.sbtn:has(input:focus-visible) {
  outline: none;
  box-shadow: var(--ot-ring);
}

.sbtn:active:not(.is-disabled) {
  transform: scale(0.96);
}

.sbtn__icon {
  font-size: 15px;
  transition: transform var(--ot-d-base) var(--ot-ease-spring);
}

.sbtn:hover:not(.is-disabled) .sbtn__icon {
  transform: scale(1.14);
}

/* ---- Primary: gradient with a sweeping sheen on hover ------------------- */

.sbtn--primary {
  background: linear-gradient(120deg, var(--ot-brand-500), var(--ot-brand-700));
  color: #fff;
  box-shadow: var(--ot-shadow-glow-soft);
}

.sbtn--primary::after {
  content: '';
  position: absolute;
  inset: 0;
  z-index: -1;
  background: linear-gradient(
    100deg,
    transparent 20%,
    rgba(255, 255, 255, 0.28) 50%,
    transparent 80%
  );
  transform: translateX(-120%);
  transition: transform 700ms var(--ot-ease-out);
}

.sbtn--primary:hover:not(.is-disabled) {
  transform: translateY(-1px);
  box-shadow: var(--ot-shadow-glow);
}

.sbtn--primary:hover:not(.is-disabled)::after {
  transform: translateX(120%);
}

/* ---- Ghost ---------------------------------------------------------------- */

.sbtn--ghost {
  background: var(--ot-surface);
  border-color: var(--ot-border-strong);
  color: var(--ot-text);
  box-shadow: var(--ot-shadow-xs);
}

.sbtn--ghost:hover:not(.is-disabled) {
  border-color: var(--ot-brand-300);
  color: var(--ot-brand-700);
  transform: translateY(-1px);
}

/* ---- Quiet ---------------------------------------------------------------- */

.sbtn--quiet {
  background: transparent;
  color: var(--ot-text-muted);
}

.sbtn--quiet:hover:not(.is-disabled) {
  background: var(--ot-surface-3);
  color: var(--ot-text);
}

/* ---- Danger --------------------------------------------------------------- */

.sbtn--danger {
  background: var(--ot-surface);
  border-color: color-mix(in srgb, var(--ot-danger) 40%, transparent);
  color: #be123c;
}

.sbtn--danger:hover:not(.is-disabled) {
  background: color-mix(in srgb, var(--ot-danger) 9%, var(--ot-surface));
  border-color: var(--ot-danger);
  transform: translateY(-1px);
}

/* ---- States ---------------------------------------------------------------- */

.sbtn.is-disabled {
  opacity: 0.5;
  cursor: not-allowed;
  box-shadow: none;
}

.sbtn.is-loading {
  opacity: 0.85;
  cursor: progress;
}

.sbtn__spin {
  width: 14px;
  height: 14px;
  border-radius: 50%;
  border: 2px solid currentColor;
  border-top-color: transparent;
  animation: sbtn-spin 620ms linear infinite;
}

@keyframes sbtn-spin {
  to {
    transform: rotate(360deg);
  }
}

@media (hover: none) {
  .sbtn {
    height: 44px;
  }
}
</style>
