<template>
  <span class="box" :class="{ 'is-low': low, 'is-other': other }">
    <b class="box__name">{{ name }}</b>
    <span class="box__under">
      <span dir="ltr">{{ code }}</span>
      <template v-if="said"> · {{ said }}</template>
    </span>
    <i v-if="wrong" class="bi bi-exclamation-circle-fill box__wrong" aria-hidden="true"></i>
  </span>
</template>

<script setup>
/**
 * A course as the maps draw it: its name on two lines at most, and its code.
 * Its colours are the ones it is put in: `--ink` along its edge, `--wash`
 * under it, `--edge` how thick the edge is on the reading side.
 */
defineProps({
  name: { type: String, required: true },
  code: { type: String, default: '' },
  /** What it is to another course, beside its code. */
  said: { type: String, default: '' },
  /** Something about it needs putting right. */
  wrong: { type: Boolean, default: false },
  /** Of another department, or outside the plan: a broken edge. */
  other: { type: Boolean, default: false },
  /** Its code beside the name, not under it. */
  low: { type: Boolean, default: false },
})
</script>

<style scoped>
.box {
  position: relative;
  display: grid;
  align-content: center;
  block-size: 100%;
  padding-inline: var(--ot-s-3) var(--ot-s-2);
  overflow: hidden;
  border: 1px solid color-mix(in oklab, var(--ink) 55%, var(--ot-surface));
  border-radius: var(--ot-r-sm);
  background: var(--wash);
  box-shadow: inset calc(var(--ot-dir) * -1 * var(--edge, 0px)) 0 0 var(--ink);
  text-align: start;
  transition:
    background-color var(--ot-d-base) var(--ot-ease),
    border-color var(--ot-d-base) var(--ot-ease),
    box-shadow var(--ot-d-base) var(--ot-ease),
    color var(--ot-d-base) var(--ot-ease);
}

.box.is-other {
  border-style: dashed;
}

/* What is clipped of a second line is not the dots under it. */
.box__name {
  display: -webkit-box;
  margin-block-end: -0.25em;
  padding-block-end: 0.25em;
  overflow: hidden;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  line-height: var(--ot-lh-snug);
  text-wrap: balance;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 2;
}

.box__under {
  overflow: hidden;
  font-size: var(--ot-t-2xs);
  line-height: var(--ot-lh-snug);
  color: color-mix(in oklab, currentcolor 68%, var(--wash));
  text-overflow: ellipsis;
  white-space: nowrap;
}

.box.is-low {
  grid-template-columns: minmax(0, 1fr) auto;
  align-items: center;
  gap: var(--ot-s-2);
}

.box.is-low > .box__under {
  align-self: start;
}

.box__wrong {
  position: absolute;
  inset-block-start: var(--ot-s-1);
  inset-inline-end: var(--ot-s-1);
  color: var(--ot-danger);
}
</style>
