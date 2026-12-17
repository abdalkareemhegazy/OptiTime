<template>
  <label class="app-toggle" :class="{ 'app-toggle--disabled': disabled }">
    <input
      class="app-toggle__input"
      :checked="modelValue"
      :disabled="disabled"
      type="checkbox"
      @change="$emit('update:modelValue', $event.target.checked)"
    />
    <span class="app-toggle__slider"></span>
  </label>
</template>

<script setup>
defineProps({
  modelValue: {
    type: Boolean,
    default: false,
  },
  disabled: {
    type: Boolean,
    default: false,
  },
})

defineEmits(['update:modelValue'])
</script>

<style scoped>
/* A switch: off is the paper's own grey, on is the ink; the knob slides the way the page reads. */
.app-toggle {
  --track-w: calc(var(--ot-s-10) + var(--ot-s-half));
  --track-h: var(--ot-s-6);
  --knob: calc(var(--track-h) - var(--ot-s-1) - var(--ot-s-half));

  position: relative;
  display: inline-block;
  flex: none;
  inline-size: var(--track-w);
  block-size: var(--track-h);
}

.app-toggle__input {
  position: absolute;
  inset: 0;
  margin: 0;
  opacity: 0;
  cursor: pointer;
}

.app-toggle__slider {
  position: absolute;
  inset: 0;
  border: 1px solid var(--ot-border-strong);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  cursor: pointer;
  pointer-events: none;
  transition:
    background-color var(--ot-d-base) var(--ot-ease),
    border-color var(--ot-d-base) var(--ot-ease);
}

.app-toggle__slider::before {
  content: '';
  position: absolute;
  inset-block-start: calc((var(--track-h) - 2px - var(--knob)) / 2);
  inset-inline-start: var(--ot-s-half);
  inline-size: var(--knob);
  block-size: var(--knob);
  border-radius: 50%;
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-xs);
  transition: transform var(--ot-d-base) var(--ot-ease-spring);
}

.app-toggle__input:checked + .app-toggle__slider {
  border-color: var(--ot-brand-600);
  background: var(--ot-brand-600);
}

.app-toggle__input:checked + .app-toggle__slider::before {
  transform: translateX(
    calc(var(--ot-dir) * -1 * (var(--track-w) - var(--knob) - 2px - var(--ot-s-1)))
  );
}

.app-toggle__input:focus-visible + .app-toggle__slider {
  box-shadow: var(--ot-ring);
}

.app-toggle--disabled .app-toggle__slider {
  opacity: 0.55;
}

.app-toggle--disabled .app-toggle__input {
  cursor: not-allowed;
}
</style>
