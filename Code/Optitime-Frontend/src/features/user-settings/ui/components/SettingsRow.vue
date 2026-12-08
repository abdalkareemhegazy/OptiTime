<template>
  <div class="srow" :class="`srow--${align}`" :style="{ '--r': index }">
    <div class="srow__meta">
      <label v-if="forId" :for="forId" class="srow__label">{{ label }}</label>
      <span v-else class="srow__label">{{ label }}</span>
      <span v-if="hint" class="srow__hint">{{ hint }}</span>
    </div>
    <div class="srow__control">
      <slot />
    </div>
  </div>
</template>

<script setup>
defineProps({
  label: { type: String, required: true },
  hint: { type: String, default: '' },
  /** Id of the input the label should focus. */
  forId: { type: String, default: '' },
  /**
   * fill   – control spans its column (text inputs); stacks when narrow
   * end    – control hugs the far edge (buttons, segmented); stacks when narrow
   * inline – control stays beside the label at every width (switches)
   */
  align: { type: String, default: 'fill' },
  index: { type: Number, default: 0 },
})
</script>

<style scoped>
.srow {
  display: grid;
  grid-template-columns: minmax(0, 5fr) minmax(0, 7fr);
  align-items: center;
  gap: 10px 36px;
  min-height: 80px;
  padding: 18px 26px;
  border-top: 1px solid var(--ot-border-soft);
  transition: background var(--ot-d-base) var(--ot-ease);
}

.srow:first-child {
  border-top: none;
}

.srow:hover {
  background: color-mix(in srgb, var(--ot-surface-3) 55%, transparent);
}

.srow__meta {
  display: grid;
  gap: 3px;
  min-width: 0;
}

.srow__label {
  font-size: var(--ot-t-sm);
  font-weight: 700;
  color: var(--ot-text);
  cursor: default;
}

label.srow__label {
  cursor: pointer;
}

.srow__hint {
  font-size: var(--ot-t-xs);
  line-height: var(--ot-lh-snug);
  color: var(--ot-text-muted);
}

.srow__control {
  display: grid;
  gap: 10px;
  min-width: 0;
}

.srow--end .srow__control,
.srow--inline .srow__control {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: flex-end;
  gap: 8px;
}

.srow--inline {
  grid-template-columns: minmax(0, 1fr) auto;
}

/* The card's row list is a size container, so rows respond to the space
   they actually have rather than to the viewport. */
@container srows (max-width: 620px) {
  .srow {
    padding: 16px 18px;
    min-height: 0;
  }

  .srow--fill,
  .srow--end {
    grid-template-columns: minmax(0, 1fr);
  }

  .srow--end .srow__control {
    justify-content: flex-start;
  }
}
</style>
