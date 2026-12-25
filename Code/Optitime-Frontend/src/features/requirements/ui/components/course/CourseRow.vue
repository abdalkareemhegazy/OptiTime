<template>
  <component
    :is="still ? 'div' : 'button'"
    class="row"
    :aria-pressed="mark ? String(mark === 'in') : undefined"
    :class="[side && `is-${side}`, mark && `may-${mark}`]"
    :type="still ? undefined : 'button'"
  >
    <span class="row__said">
      <b>{{ course.name }}</b>
      <small>
        <span dir="ltr">{{ course.code }}</span>
        <template v-if="note"> · {{ note }}</template>
      </small>
    </span>
    <i v-if="mark" class="row__mark" :class="MARKS[mark]" aria-hidden="true"></i>
    <i v-else-if="!still" class="bi bi-chevron-left ot-row__go" aria-hidden="true"></i>
  </component>
</template>

<script setup>
/**
 * A course in a list: its name, and what it is there. Pressed, it is opened;
 * or, in a list to choose from, it is put where it is chosen for.
 */
const MARKS = { add: 'bi bi-plus-lg', in: 'bi bi-check-lg' }

defineProps({
  course: { type: Object, required: true },
  note: { type: String, default: '' },
  /** Not on this map: it is only read. */
  still: { type: Boolean, default: false },
  /** The colour of the side it is on: 'before', 'after', or 'itself'. */
  side: { type: String, default: '' },
  /** In a list to choose from: 'add', or 'in' once it is chosen. */
  mark: { type: String, default: '' },
})
</script>

<style scoped>
.row {
  display: flex;
  align-items: center;
  gap: var(--ot-s-3);
  inline-size: 100%;
  min-block-size: var(--ot-control-lg);
  padding: var(--ot-s-2) var(--ot-s-3);
  border: 0;
  background: none;
  font: inherit;
  color: inherit;
  text-align: start;
  transition: background-color var(--ot-d-fast) var(--ot-ease);
}

button.row {
  cursor: pointer;
}

/* ---- In a list to choose from ---- */

.row__mark {
  display: grid;
  flex: none;
  place-items: center;
  inline-size: var(--ot-s-6);
  block-size: var(--ot-s-6);
  border: 1px solid var(--ot-border-strong);
  border-radius: 50%;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
  transition:
    background-color var(--ot-d-base) var(--ot-ease),
    border-color var(--ot-d-base) var(--ot-ease),
    color var(--ot-d-base) var(--ot-ease);
}

.row.may-in {
  background: var(--ot-success-wash);
}

.may-in .row__mark {
  border-color: var(--ot-success);
  background: var(--ot-success);
  color: var(--ot-on-brand);
  animation: ot-pop var(--ot-d-base) var(--ot-ease-spring) both;
}

button.row:focus-visible {
  outline: none;
  box-shadow: inset var(--ot-ring);
}

.row[class*='is-'] {
  box-shadow: inset calc(var(--ot-dir) * -1 * var(--ot-rule)) 0 0 var(--ink);
}

.row.is-before {
  --ink: var(--ot-brand-600);
}

.row.is-after {
  --ink: var(--ot-seal);
}

.row.is-itself {
  --ink: var(--ot-brand-700);

  background: var(--ot-brand-50);
}

.row__said {
  display: grid;
  flex: 1;
  min-inline-size: 0;
}

.row__said b {
  font-size: var(--ot-t-sm);
  font-weight: 600;
  line-height: var(--ot-lh-snug);
}

.row__said small {
  font-size: var(--ot-t-xs);
  line-height: var(--ot-lh-snug);
  color: var(--ot-text-faint);
}

@media (hover: hover) and (pointer: fine) {
  button.row:hover {
    background: var(--ot-surface-2);
  }
}
</style>
