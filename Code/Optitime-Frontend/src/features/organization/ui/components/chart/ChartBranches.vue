<template>
  <ul class="branches" :class="`is-${layout}`">
    <li
      v-for="(node, index) in nodes"
      :key="node.view.id"
      class="branches__item"
      :style="{ '--i': index, '--level': level }"
    >
      <ChartBox :faded="!kept.has(node.view.id)" :view="node.view" />
      <ChartBranches
        v-if="node.children.length"
        :kept="kept"
        :layout="under(node)"
        :level="level + 1"
        :nodes="node.children"
      />
    </li>
  </ul>
</template>

<script setup>
import ChartBox from '@/features/organization/ui/components/chart/ChartBox.vue'

/**
 * One level of the drawing, joined to the box above it: one box straight
 * under it (a chain), the first level of more than one side by side under a
 * bar (a row), and every level below that listed under its head (a stack).
 */
const props = defineProps({
  nodes: { type: Array, required: true },
  /** 'chain', 'row' or 'stack' */
  layout: { type: String, required: true },
  level: { type: Number, required: true },
  /** The ids of what the person narrowed to; the rest are drawn faded. */
  kept: { type: Set, required: true },
})

/** Above the row, a single box goes straight down and the first of more spread; under it, lists. */
const under = (node) => {
  if (props.layout !== 'chain') return 'stack'
  return node.children.length > 1 ? 'row' : 'chain'
}
</script>

<style scoped>
.branches {
  margin: 0;
  padding: 0;
  list-style: none;
}

.branches__item {
  position: relative;
}

/* The lines: one weight and one ink, drawn down from the level above as it appears. */
.branches::before,
.branches__item::before,
.branches__item::after {
  position: absolute;
  transform-origin: top;
  animation: ot-margin var(--ot-d-slow) var(--ot-ease-out) both;
  animation-delay: calc(var(--level) * var(--chart-beat));
}

/* ---- One box straight under the one above ---- */

.is-chain {
  position: relative;
  display: flex;
  flex-direction: column;
  align-items: center;
  padding-block-start: var(--chart-gap);
}

.is-chain > .branches__item {
  display: flex;
  flex-direction: column;
  align-items: center;
}

.is-chain > .branches__item > .box {
  inline-size: calc(var(--chart-column) - var(--chart-space));
}

/* The line down from the box above: the whole way to one box, half way to a row's bar. */
.is-chain::before,
.is-row::before {
  content: '';
  inset-block-start: 0;
  inset-inline-start: calc(50% - var(--chart-weight) / 2);
  inline-size: var(--chart-weight);
  block-size: var(--chart-gap);
  background: var(--chart-ink);
  animation-delay: calc((var(--level) + 0.75) * var(--chart-beat));
}

/* ---- The first level of more than one: side by side, its boxes one height ---- */

.is-row {
  position: relative;
  display: grid;
  grid-auto-columns: var(--chart-column);
  grid-auto-flow: column;
  grid-template-rows: auto auto;
  justify-content: center;
  padding-block-start: calc(var(--chart-gap) / 2);
}

.is-row::before {
  block-size: calc(var(--chart-gap) / 2);
}

.is-row > .branches__item {
  display: grid;
  grid-row: span 2;
  grid-template-rows: subgrid;
  grid-template-columns: minmax(0, 1fr);
  align-content: start;
  padding-block-start: calc(var(--chart-gap) / 2);
  padding-inline: calc(var(--chart-space) / 2);
}

.is-row > .branches__item > .box {
  align-self: stretch;
}

/* The bar, from the first box's middle to the last one's. */
.is-row > .branches__item::before {
  content: '';
  inset-block-start: 0;
  inset-inline: 0;
  block-size: var(--chart-weight);
  background: var(--chart-ink);
}

.is-row > .branches__item:first-child::before {
  inset-inline-start: 50%;
}

.is-row > .branches__item:last-child::before {
  inset-inline-end: 50%;
}

/* And down from it to each box. */
.is-row > .branches__item::after {
  content: '';
  inset-block-start: 0;
  inset-inline-start: calc(50% - var(--chart-weight) / 2);
  inline-size: var(--chart-weight);
  block-size: calc(var(--chart-gap) / 2);
  background: var(--chart-ink);
}

/* ---- Every level under the row: a list under its head ---- */

/* Each list as tall as its own boxes, not as the tallest beside it. */
.is-stack {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  align-content: start;
  gap: var(--chart-step);
  padding-block-start: var(--chart-step);
  padding-inline-start: var(--chart-indent);
}

.is-stack > .branches__item {
  padding-inline-start: var(--chart-tick);
}

.is-stack > .branches__item > .box {
  max-inline-size: var(--chart-wide);
}

/* Down the side of the list, and across to each box. */
.is-stack > .branches__item::before {
  content: '';
  inset-block-start: calc(var(--chart-step) * -1);
  inset-inline-start: 0;
  inline-size: var(--chart-tick);
  block-size: calc(var(--chart-step) + var(--chart-tick-at));
  border-block-end: var(--chart-weight) solid var(--chart-ink);
  border-inline-start: var(--chart-weight) solid var(--chart-ink);
  border-end-start-radius: var(--ot-r-md);
}

/* Past a box, and all under it, to the next one under the same head. */
.is-stack > .branches__item:not(:last-child)::after {
  content: '';
  inset-block: 0;
  inset-inline-start: 0;
  inline-size: var(--chart-weight);
  background: var(--chart-ink);
}

/* Less motion: the lines are there at once, faded in rather than drawn. */
@media (prefers-reduced-motion: reduce) {
  .branches::before,
  .branches__item::before,
  .branches__item::after {
    animation-name: ot-fade;
  }
}

html[data-motion='reduced'] .branches::before,
html[data-motion='reduced'] .branches__item::before,
html[data-motion='reduced'] .branches__item::after {
  animation-name: ot-fade;
}
</style>
