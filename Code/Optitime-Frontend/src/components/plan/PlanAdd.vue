<template>
  <button
    type="button"
    class="add ot-inky"
    :class="{ 'is-tall': tall }"
    :aria-label="says || label"
    @click="emit('add')"
  >
    <i class="bi bi-plus-lg" aria-hidden="true"></i>
    <span>{{ label }}</span>
  </button>
</template>

<script setup>
/** A place left dashed on the drawing: pressed, what is missing there is drawn in it. */
defineProps({
  label: { type: String, required: true },
  /** The whole of what it does, where its words are short: «قاعة جديدة في الطابق 3». */
  says: { type: String, default: '' },
  /** The mark over the words: a place taller than a line. */
  tall: { type: Boolean, default: false },
})
const emit = defineEmits(['add'])
</script>

<style scoped>
.add {
  position: relative;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: var(--ot-s-2);
  inline-size: 100%;
  padding: var(--ot-s-2);
  border: 1px dashed var(--ot-border-control);
  border-radius: var(--ot-r-sm);
  background: color-mix(in srgb, var(--ot-surface) 55%, transparent);
  font: 600 var(--ot-t-xs) / var(--ot-lh-snug) var(--ot-font-ui);
  color: var(--ot-brand-700);
  cursor: pointer;
  transition:
    background-color var(--ot-d-fast) var(--ot-ease),
    border-color var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-instant) var(--ot-ease-out);
}

.add.is-tall {
  flex-direction: column;
  gap: var(--ot-s-half);
}

.add:active {
  transform: scale(0.98);
}

.add:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.add:disabled {
  cursor: default;
  opacity: 0.5;
}

@media (hover: hover) {
  .add:not(:disabled):hover {
    border-color: var(--ot-brand-600);
    background: var(--ot-brand-50);
  }
}
</style>
