<template>
  <div class="fs" :class="{ 'is-changed': changed, 'is-disabled': disabled }">
    <label :for="inputId" class="fs__label">
      <i :class="icon" aria-hidden="true"></i>
      {{ label }}
    </label>
    <div class="fs__box">
      <button
        type="button"
        class="fs__btn"
        :aria-label="t(`${KEY}.panel.less`, { what: label })"
        :disabled="disabled || value <= min"
        @click="emitValue(value - 1)"
      >
        <i class="bi bi-dash-lg" aria-hidden="true"></i>
      </button>
      <input
        :id="inputId"
        class="fs__input"
        type="number"
        inputmode="numeric"
        :min="min"
        :max="max"
        step="1"
        :value="modelValue"
        :disabled="disabled"
        @input="
          $emit('update:modelValue', $event.target.value === '' ? '' : Number($event.target.value))
        "
      />
      <button
        type="button"
        class="fs__btn"
        :aria-label="t(`${KEY}.panel.more`, { what: label })"
        :disabled="disabled || value >= max"
        @click="emitValue(value + 1)"
      >
        <i class="bi bi-plus-lg" aria-hidden="true"></i>
      </button>
    </div>
    <small v-if="hint" class="fs__hint">{{ hint }}</small>
  </div>
</template>

<script setup>
/** A whole number to adjust, typed or stepped one at a time. */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { KEY } from '@/features/offerings/lib/offerings'

const props = defineProps({
  inputId: { type: String, required: true },
  label: { type: String, required: true },
  icon: { type: String, default: 'bi bi-123' },
  modelValue: { type: [Number, String], default: 0 },
  min: { type: Number, default: 0 },
  max: { type: Number, default: 99 },
  hint: { type: String, default: '' },
  /** Differs from the estimate: shown, so it is clear what was changed by hand. */
  changed: { type: Boolean, default: false },
  disabled: { type: Boolean, default: false },
})

const emit = defineEmits(['update:modelValue'])

const { t } = useI18n()

const value = computed(() => Math.trunc(Number(props.modelValue) || 0))

function emitValue(next) {
  emit('update:modelValue', Math.min(props.max, Math.max(props.min, next)))
}
</script>

<style scoped>
.fs {
  display: grid;
  gap: 5px;
  min-width: 0;
}

.fs__label {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.fs__box {
  display: grid;
  grid-template-columns: 36px minmax(0, 1fr) 36px;
  align-items: center;
  height: 42px;
  border: 1px solid var(--ot-border-strong);
  border-radius: 12px;
  background: var(--ot-surface);
  overflow: hidden;
  transition:
    border-color var(--ot-d-fast) var(--ot-ease),
    box-shadow var(--ot-d-fast) var(--ot-ease);
}

.fs__box:focus-within {
  border-color: #6366f1;
  box-shadow: var(--ot-ring);
}

.fs.is-changed .fs__box {
  border-color: color-mix(in srgb, var(--ot-violet) 55%, transparent);
  background: color-mix(in srgb, var(--ot-violet) 5%, var(--ot-surface));
}

.fs__btn {
  display: grid;
  place-items: center;
  height: 100%;
  border: none;
  background: transparent;
  color: #4f46e5;
  font-size: 13px;
  cursor: pointer;
  transition: background var(--ot-d-fast) var(--ot-ease);
}

.fs__btn:hover:not(:disabled) {
  background: color-mix(in srgb, #6366f1 10%, transparent);
}

.fs__btn:disabled {
  color: var(--ot-text-faint);
  cursor: not-allowed;
}

.fs__btn:focus-visible {
  outline: none;
  background: color-mix(in srgb, #6366f1 14%, transparent);
}

.fs__input {
  width: 100%;
  min-width: 0;
  height: 100%;
  border: none;
  background: transparent;
  font: inherit;
  font-size: var(--ot-t-md);
  font-weight: 700;
  color: var(--ot-text);
  text-align: center;
  font-variant-numeric: tabular-nums;
  appearance: textfield;
  -moz-appearance: textfield;
}

.fs__input::-webkit-outer-spin-button,
.fs__input::-webkit-inner-spin-button {
  margin: 0;
  -webkit-appearance: none;
}

.fs__input:focus {
  outline: none;
}

.fs__hint {
  font-size: var(--ot-t-2xs);
  color: var(--ot-text-faint);
}

.fs.is-disabled {
  opacity: 0.6;
}
</style>
