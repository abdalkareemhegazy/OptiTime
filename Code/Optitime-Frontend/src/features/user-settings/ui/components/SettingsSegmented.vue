<template>
  <div
    class="seg"
    role="radiogroup"
    :aria-label="label"
    :style="{ '--n': options.length, '--active': Math.max(activeIndex, 0) }"
  >
    <span class="seg__pill" aria-hidden="true"></span>
    <button
      v-for="option in options"
      :key="option.value"
      type="button"
      class="seg__btn"
      role="radio"
      :class="{ 'is-active': option.value === modelValue }"
      :aria-checked="option.value === modelValue ? 'true' : 'false'"
      :disabled="disabled"
      @click="$emit('update:modelValue', option.value)"
    >
      <i v-if="option.icon" :class="option.icon" aria-hidden="true"></i>
      {{ option.label }}
    </button>
  </div>
</template>

<script setup>
import { computed } from 'vue'

const props = defineProps({
  modelValue: { type: [String, Number, Boolean], default: '' },
  /** @type {{ value: string, label: string, icon?: string }[]} */
  options: { type: Array, required: true },
  label: { type: String, required: true },
  disabled: { type: Boolean, default: false },
})

defineEmits(['update:modelValue'])

const activeIndex = computed(() =>
  props.options.findIndex((option) => option.value === props.modelValue),
)
</script>

<style scoped>
.seg {
  position: relative;
  display: inline-grid;
  grid-template-columns: repeat(var(--n), minmax(0, 1fr));
  min-width: 220px;
  padding: 3px;
  border-radius: 12px;
  background: var(--ot-surface-3);
  border: 1px solid var(--ot-border);
}

/* Columns are equal, so one pill width times the index lands exactly. */
.seg__pill {
  position: absolute;
  top: 3px;
  bottom: 3px;
  inset-inline-start: 3px;
  width: calc((100% - 6px) / var(--n));
  border-radius: 9px;
  background: var(--ot-surface);
  box-shadow:
    0 1px 2px rgba(20, 22, 46, 0.08),
    0 4px 12px -4px rgba(76, 64, 196, 0.28);
  transform: translateX(calc(var(--active) * 100%));
  transition: transform var(--ot-d-slow) var(--ot-ease-spring);
}

html[dir='rtl'] .seg__pill {
  transform: translateX(calc(var(--active) * -100%));
}

.seg__btn {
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
  font-weight: 700;
  color: var(--ot-text-muted);
  white-space: nowrap;
  cursor: pointer;
  transition: color var(--ot-d-base) var(--ot-ease);
}

.seg__btn:hover:not(.is-active) {
  color: var(--ot-text);
}

.seg__btn.is-active {
  color: var(--ot-brand-700);
}

.seg__btn:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.seg__btn:disabled {
  cursor: not-allowed;
  opacity: 0.55;
}

@media (hover: none) {
  .seg__btn {
    height: 40px;
  }
}
</style>
