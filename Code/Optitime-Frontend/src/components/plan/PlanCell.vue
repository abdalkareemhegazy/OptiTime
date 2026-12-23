<template>
  <button
    type="button"
    class="cell"
    :class="[
      `is-${state}`,
      {
        'is-drawn': drawn,
        'is-faint': faint,
        'is-chosen': chosen,
        'is-lifted': lifted,
        'is-target': target,
        'is-over': dropKey && over === dropKey,
        'is-travelling': travels === id,
      },
    ]"
    :style="{ '--span': span, '--use': `${use}%` }"
    :aria-label="said"
    :aria-pressed="chosen ? 'true' : 'false'"
    :data-drop="dropKey || undefined"
    :data-room="id"
    :disabled="drawn"
    :title="said"
  >
    <span class="cell__top">
      <b class="cell__door" dir="ltr">{{ door || '—' }}</b>
      <slot name="mark" />
    </span>
    <span class="cell__under"><slot /></span>
  </button>
</template>

<script setup>
import { usePlanSurface } from '@/lib/plan/usePlanSurface'

/**
 * A room on its floor: the number on its door, a mark beside it and a line
 * under it, in the ink of its state and as wide as it seats, filled from the
 * floor up as high as there is of what the page draws.
 */
defineProps({
  id: { type: String, required: true },
  door: { type: String, required: true },
  /** As a window's (PlanWindow). */
  state: { type: String, required: true },
  use: { type: Number, default: 0 },
  span: { type: Number, default: 1 },
  /** All of it in words. */
  said: { type: String, required: true },
  chosen: { type: Boolean, default: false },
  drawn: { type: Boolean, default: false },
  faint: { type: Boolean, default: false },
  lifted: { type: Boolean, default: false },
  /** A place of its own for what is carried, by its key, and whether it takes it. */
  dropKey: { type: String, default: '' },
  target: { type: Boolean, default: false },
})

const { over, travels } = usePlanSurface()
</script>

<style scoped>
.cell {
  --glass: color-mix(in srgb, var(--tone) 8%, var(--ot-surface));

  position: relative;
  display: grid;
  grid-column: span var(--span);
  align-content: space-between;
  min-inline-size: 0;
  min-block-size: 3.5rem;
  padding: var(--ot-s-1) var(--ot-s-2);
  border: 1px solid color-mix(in srgb, var(--tone) 45%, var(--ot-surface));
  border-radius: var(--ot-r-xs);
  background: linear-gradient(
    to top,
    color-mix(in srgb, var(--tone) 22%, var(--ot-surface)) var(--use),
    var(--glass) 0
  );
  font: inherit;
  text-align: start;
  color: var(--ot-text);
  cursor: pointer;
  user-select: none;
  transition:
    transform var(--ot-d-fast) var(--ot-ease-out),
    box-shadow var(--ot-d-fast) var(--ot-ease),
    opacity var(--ot-d-base) var(--ot-ease);
}

.cell__top {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--ot-s-1);
}

.cell__top :deep(i) {
  font-size: var(--ot-t-sm);
  line-height: 1;
  color: var(--tone);
}

.cell__door {
  overflow: hidden;
  font: 700 var(--ot-t-base) / var(--ot-lh-tight) var(--ot-font-en);
  text-overflow: ellipsis;
  white-space: nowrap;
}

.cell__under {
  overflow: hidden;
  font-size: var(--ot-t-2xs);
  text-overflow: ellipsis;
  white-space: nowrap;
  color: var(--ot-text-muted);
}

/* ---- Its states, in the same ink as its window outside ---- */

.cell.is-lacking {
  --glass: color-mix(in srgb, var(--tone) 14%, var(--ot-surface));

  border-color: var(--tone);
}

.cell.is-aside {
  background: var(--ot-surface);
}

.cell.is-closed {
  background: repeating-linear-gradient(
    90deg,
    color-mix(in srgb, var(--tone) 18%, transparent) 0 1px,
    var(--glass) 1px var(--ot-s-2)
  );
}

.cell.is-drawn {
  border: 1px dashed var(--ot-brand-600);
  background: color-mix(in srgb, var(--ot-brand-50) 75%, var(--ot-surface));
  cursor: default;
}

.cell.is-faint {
  opacity: 0.3;
}

.cell.is-lifted {
  border-style: dashed;
  opacity: 0.45;
}

/* Where what is in the hand may go, and where it would go now. */
.cell.is-target {
  border: 1px dashed var(--ot-brand-600);
}

.cell.is-over {
  border-style: solid;
  background: var(--ot-brand-50);
  box-shadow: inset 0 0 0 1px var(--ot-brand-600);
}

.cell.is-chosen {
  z-index: 1;
  box-shadow: var(--ot-ring);
}

/* On its way to another floor it goes over the others. */
.cell.is-travelling {
  z-index: 2;
}

.cell:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

@media (hover: hover) {
  .cell:not(:disabled):hover {
    transform: translateY(-2px);
    box-shadow: var(--ot-shadow-md);
  }

  .cell.is-chosen:hover {
    box-shadow: var(--ot-ring);
  }
}

.cell:not(:disabled):active {
  transform: scale(0.97);
}
</style>
