<template>
  <div class="cp" role="radiogroup" :aria-label="label" :class="{ 'is-disabled': disabled }">
    <button
      v-for="(color, index) in palette"
      :key="color"
      type="button"
      class="cp__swatch"
      :class="{ 'is-on': isSelected(color) }"
      role="radio"
      :aria-checked="isSelected(color) ? 'true' : 'false'"
      :aria-label="color"
      :disabled="disabled"
      :style="{ '--c': color, '--i': index }"
      @click="$emit('update:modelValue', color)"
    >
      <i class="bi bi-check-lg" aria-hidden="true"></i>
    </button>

    <!-- Any other colour, through the browser's picker. -->
    <label class="cp__custom" :class="{ 'is-on': isCustom }" :style="{ '--c': modelValue }">
      <input
        class="cp__input"
        type="color"
        :value="modelValue"
        :disabled="disabled"
        :aria-label="customLabel"
        @input="$emit('update:modelValue', $event.target.value)"
      />
      <i class="bi bi-eyedropper" aria-hidden="true"></i>
    </label>

    <code class="cp__hex" dir="ltr">{{ modelValue.toUpperCase() }}</code>
  </div>
</template>

<script setup>
/** A row of preset colours plus the browser picker for anything else. */
import { computed } from 'vue'

const props = defineProps({
  palette: { type: Array, required: true },
  modelValue: { type: String, required: true },
  label: { type: String, required: true },
  customLabel: { type: String, required: true },
  disabled: { type: Boolean, default: false },
})

defineEmits(['update:modelValue'])

function isSelected(color) {
  return color.toLowerCase() === props.modelValue.toLowerCase()
}

const isCustom = computed(() => !props.palette.some(isSelected))
</script>

<style scoped>
.cp {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
}

.cp__swatch,
.cp__custom {
  position: relative;
  display: grid;
  place-items: center;
  width: 30px;
  height: 30px;
  border-radius: 50%;
  border: none;
  cursor: pointer;
  transition: transform var(--ot-d-base) var(--ot-ease-spring);
}

.cp__swatch {
  background: var(--c);
  color: #fff;
  font-size: 14px;
  box-shadow: inset 0 0 0 1px rgba(0, 0, 0, 0.08);
  animation: sw-in 420ms var(--ot-ease-spring) backwards;
  animation-delay: calc(var(--i) * 25ms);
}

@keyframes sw-in {
  from {
    opacity: 0;
    transform: scale(0.4);
  }
}

.cp__swatch i {
  opacity: 0;
  transform: scale(0.4);
  transition:
    opacity var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-spring);
}

.cp__swatch.is-on i {
  opacity: 1;
  transform: none;
}

/* The chosen colour gets a ring in its own shade. */
.cp__swatch.is-on,
.cp__custom.is-on {
  box-shadow:
    0 0 0 3px var(--ot-surface),
    0 0 0 5px var(--c);
}

.cp__swatch:hover:not(:disabled),
.cp__custom:hover {
  transform: scale(1.12);
}

.cp__swatch:focus-visible,
.cp__custom:focus-within {
  outline: none;
  box-shadow:
    0 0 0 3px var(--ot-surface),
    0 0 0 5px var(--ot-brand-400);
}

.cp__custom {
  background: conic-gradient(
    from 0deg,
    #ef4444,
    #f59e0b,
    #84cc16,
    #10b981,
    #06b6d4,
    #3b82f6,
    #8b5cf6,
    #ec4899,
    #ef4444
  );
  color: #fff;
  font-size: 13px;
}

.cp__custom i {
  filter: drop-shadow(0 1px 2px rgba(0, 0, 0, 0.45));
}

.cp__input {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  opacity: 0;
  cursor: pointer;
}

.cp__hex {
  margin-inline-start: 4px;
  padding: 4px 8px;
  border-radius: 7px;
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
  font-size: var(--ot-t-xs);
  font-weight: 700;
}

.cp.is-disabled {
  opacity: 0.6;
}

.cp.is-disabled .cp__swatch,
.cp.is-disabled .cp__custom,
.cp.is-disabled .cp__input {
  cursor: not-allowed;
}
</style>
