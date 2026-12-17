<template>
  <div
    class="choices"
    role="radiogroup"
    :aria-label="label"
    :style="{ '--across': across || options.length }"
  >
    <button
      v-for="option in options"
      :key="option.value"
      type="button"
      class="choice"
      role="radio"
      :aria-checked="model === option.value ? 'true' : 'false'"
      @click="model = option.value"
    >
      <i :class="option.icon" aria-hidden="true"></i>
      <b>{{ option.label }}</b>
      <small v-if="option.hint">{{ option.hint }}</small>
    </button>
  </div>
</template>

<script setup>
/** A few kinds of a thing, one of them it: each a card with its icon, its name and what it means. */
defineProps({
  label: { type: String, required: true },
  /** @type {Array<{ value: string, icon: string, label: string, hint?: string }>} */
  options: { type: Array, required: true },
  /** How many stand in a row; all of them when not said. */
  across: { type: Number, default: 0 },
})
const model = defineModel({ type: String, required: true })
</script>

<style scoped>
.choices {
  display: grid;
  grid-template-columns: repeat(var(--across), minmax(0, 1fr));
  gap: var(--ot-s-3);
}

.choice {
  display: grid;
  align-content: start;
  justify-items: start;
  gap: var(--ot-s-1);
  padding: var(--ot-s-3) var(--ot-s-4);
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
  font: inherit;
  text-align: start;
  cursor: pointer;
  transition:
    border-color var(--ot-d-fast) var(--ot-ease),
    background-color var(--ot-d-fast) var(--ot-ease),
    box-shadow var(--ot-d-base) var(--ot-ease-out);
}

.choice > i {
  margin-block-end: var(--ot-s-1);
  font-size: var(--ot-t-lg);
  color: var(--ot-text-faint);
  transition: color var(--ot-d-fast) var(--ot-ease);
}

.choice b {
  font-weight: 700;
  color: var(--ot-text);
}

.choice small {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
}

.choice[aria-checked='true'] {
  border-color: var(--ot-brand-600);
  background: var(--ot-brand-50);
  box-shadow: inset 0 0 0 1px var(--ot-brand-600);
}

.choice[aria-checked='true'] > i {
  color: var(--ot-brand-600);
}

.choice:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

@media (hover: hover) and (pointer: fine) {
  .choice:hover:not([aria-checked='true']) {
    border-color: var(--ot-brand-400);
  }
}

/* On a phone one under another, or two by two where nothing is said under the name. */
@container form (max-width: 560px) {
  .choices {
    grid-template-columns: minmax(0, 1fr);
  }

  .choices:not(:has(small)) {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .choice {
    grid-template-columns: auto minmax(0, 1fr);
    align-items: center;
    column-gap: var(--ot-s-3);
  }

  .choice > i {
    margin: 0;
  }

  .choice:has(small) > i {
    grid-row: span 2;
  }
}
</style>
