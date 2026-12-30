<template>
  <span class="way" :class="{ 'is-open': !way }" aria-hidden="true">
    <template v-if="way">
      <span class="way__past" :style="{ '--to': Math.min(way.past, way.due) }"></span>
      <span v-if="way.due < 1" class="way__late" :style="{ '--from': way.due }"></span>
    </template>
  </span>
</template>

<script setup>
/**
 * A loan as a line from the day it was taken to the day it comes back,
 * filled as far as today; late, the line goes on past that day in red. One
 * with no date fades away: the words beside it say when it comes back.
 */
defineProps({
  /** @type {import('vue').PropType<{ past: number, due: number } | null>} shares of the line's length */
  way: { type: Object, default: null },
})
</script>

<style scoped>
.way {
  position: relative;
  display: block;
  block-size: var(--ot-s-2);
  overflow: clip;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
}

.way__past,
.way__late {
  position: absolute;
  inset-block: 0;
  transform-origin: right;
  animation: ot-ink var(--ot-d-scene) var(--ot-ease-out) both;
}

html[dir='ltr'] .way__past,
html[dir='ltr'] .way__late {
  transform-origin: left;
}

.way__past {
  inset-inline-start: 0;
  inline-size: calc(var(--to) * 100%);
  border-radius: inherit;
  background: var(--ot-brand-500);
}

.way__late {
  inset-inline: calc(var(--from) * 100%) 0;
  border-inline-start: var(--ot-s-half) solid var(--ot-surface);
  background: var(--ot-danger);
  animation-delay: var(--ot-d-slow);
}

.way.is-open {
  background: linear-gradient(
    to left,
    var(--ot-brand-500),
    color-mix(in srgb, var(--ot-brand-500) 8%, transparent)
  );
}

html[dir='ltr'] .way.is-open {
  background: linear-gradient(
    to right,
    var(--ot-brand-500),
    color-mix(in srgb, var(--ot-brand-500) 8%, transparent)
  );
}

@media (prefers-reduced-motion: reduce) {
  .way__past,
  .way__late {
    animation: none;
  }
}
</style>
