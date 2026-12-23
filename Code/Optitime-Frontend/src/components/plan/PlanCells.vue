<template>
  <TransitionGroup class="cells" name="cells" tag="div" @before-leave="holdPlace">
    <slot />
  </TransitionGroup>
</template>

<script setup>
import { usePlanSurface } from '@/lib/plan/usePlanSurface'

/**
 * Rooms side by side (PlanCell), as many abreast as there is room for: one
 * that comes or goes has the others glide to their new places.
 */
const { travels } = usePlanSurface()

/**
 * What goes keeps its place and size while the others close up. One seen
 * elsewhere already, or that was only drawn, is gone at once.
 */
function holdPlace(cell) {
  const { offsetLeft, offsetTop, offsetWidth, offsetHeight, dataset, style } = cell
  cell.inert = true
  if (dataset.room === travels.value || cell.classList.contains('is-drawn')) {
    style.display = 'none'
    return
  }
  Object.assign(style, {
    left: `${offsetLeft}px`,
    top: `${offsetTop}px`,
    width: `${offsetWidth}px`,
    height: `${offsetHeight}px`,
  })
}
</script>

<style scoped>
.cells {
  position: relative;
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(5.5rem, 1fr));
  gap: var(--ot-s-2);
  min-inline-size: 0;
}

/* The rooms are the page's own: these reach them from here. */
.cells > :deep(:is(.cells-move, .cells-enter-active, .cells-leave-active)) {
  transition:
    transform var(--ot-d-slow) var(--ot-ease-out),
    opacity var(--ot-d-base) var(--ot-ease);
}

.cells > :deep(.cells-leave-active) {
  position: absolute;
}

.cells > :deep(:is(.cells-enter-from, .cells-leave-to)) {
  opacity: 0;
  transform: scale(0.9);
}

/* One moved here is whole from the start: it comes flying, not fading. */
.cells > :deep(.cells-enter-from.is-travelling) {
  opacity: 1;
  transform: none;
}
</style>
