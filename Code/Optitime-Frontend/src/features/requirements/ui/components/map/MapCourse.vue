<template>
  <button
    type="button"
    class="course"
    :class="[side && `is-${side}`, { 'is-away': away, 'is-faint': faint }]"
    :aria-hidden="away ? 'true' : undefined"
    :aria-pressed="side === 'itself' && !faint ? 'true' : 'false'"
    :disabled="away"
    :style="{
      '--x': `${box.x}px`,
      '--y': `${box.y}px`,
      '--w': `${box.width}px`,
      '--h': `${box.height}px`,
      '--i': box.column,
    }"
    :title="course.name"
  >
    <CourseBox
      class="course__box"
      :code="course.code"
      :low="look === 'low'"
      :name="course.name"
      :other="course.other"
      :said="said"
      :wrong="course.lacks.length > 0"
    />
  </button>
</template>

<script setup>
import CourseBox from '@/features/requirements/ui/components/map/CourseBox.vue'

/**
 * A course on the map: its name, its code, and on its path what it is to the
 * course being read. It glides to its place whenever the map is laid out anew.
 */
defineProps({
  course: { type: Object, required: true },
  /** Where it stands, as layOut gives it. */
  box: { type: Object, required: true },
  /** To the course being read: 'before', 'after', or 'itself'. */
  side: { type: String, default: '' },
  said: { type: String, default: '' },
  /** Not on the path shown. */
  away: { type: Boolean, default: false },
  /** In the background while others are read or searched for. */
  faint: { type: Boolean, default: false },
  /** 'low', 'close' or 'roomy', as layOut gives it. */
  look: { type: String, required: true },
})
</script>

<style scoped>
.course {
  --ink: var(--ot-border-strong);
  --wash: var(--ot-surface);
  --edge: 0px;

  position: absolute;
  inset-block-start: 0;
  inset-inline-start: 0;
  inline-size: var(--w);
  block-size: var(--h);
  padding: 0;
  border: 0;
  background: none;
  font: inherit;
  color: var(--ot-text);
  text-align: start;
  cursor: pointer;
  transform: translate(calc(var(--ot-dir) * -1 * var(--x)), var(--y));
  transition:
    transform var(--ot-d-stage) var(--ot-ease-drawer),
    inline-size var(--ot-d-stage) var(--ot-ease-drawer),
    block-size var(--ot-d-stage) var(--ot-ease-drawer),
    opacity var(--ot-d-base) var(--ot-ease);
}

.course:focus-visible {
  z-index: 1;
  outline: none;
}

.course__box {
  animation: ot-settle var(--ot-d-stage) var(--ot-ease-out) both;
  animation-delay: calc(var(--i) * 70ms);
}

.course:focus-visible .course__box {
  outline: 2px solid var(--ot-brand-600);
  outline-offset: 2px;
}

/* ---- What it is to the course being read ---- */

.course.is-before,
.course.is-after {
  --edge: var(--ot-rule);
}

.course.is-before {
  --ink: var(--ot-brand-600);
  --wash: var(--ot-brand-50);
}

.course.is-after {
  --ink: var(--ot-seal);
  --wash: var(--ot-seal-wash);
}

.course.is-itself {
  --ink: var(--ot-brand-700);
  --wash: var(--ot-brand-700);

  color: var(--ot-on-brand);
}

.course.is-faint {
  opacity: 0.28;
}

.course.is-away {
  visibility: hidden;
  opacity: 0;
  transition:
    opacity var(--ot-d-fast) var(--ot-ease),
    visibility 0s var(--ot-d-fast);
}

@media (hover: hover) and (pointer: fine) {
  .course:hover .course__box {
    border-color: var(--ink);
  }
}

@media (prefers-reduced-motion: reduce) {
  .course,
  .course__box {
    transition-duration: 0s;
    animation: none;
  }
}
</style>
