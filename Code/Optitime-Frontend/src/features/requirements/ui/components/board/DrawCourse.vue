<template>
  <div
    class="node"
    :class="{
      'is-chosen': chosen,
      'is-fresh': course.fresh,
      'is-held': held,
      'is-latest': latest,
      'is-wired': wired,
      'is-open': open === true,
      'is-shut': open === false,
      'is-wrong': wrong,
    }"
    :data-course="course.id"
    :style="{
      '--x': `${box.x}px`,
      '--y': `${box.y}px`,
      '--w': `${box.width}px`,
      '--h': `${box.height}px`,
    }"
  >
    <button
      type="button"
      class="node__body"
      :aria-pressed="chosen ? 'true' : 'false'"
      :title="name"
      @click="emit('choose')"
      @keydown="onKey"
      @pointerdown="emit('carry', $event)"
    >
      <CourseBox
        :code="course.code || t(`${KEY}.noCode`)"
        :name="name"
        :other="course.external"
        :said="said"
        :wrong="wrong"
      />
    </button>
    <button
      v-for="way in ways"
      :key="way"
      type="button"
      class="node__grip"
      :class="`is-${way}`"
      :aria-label="t(`${KEY}.grips.${way}`, { course: name })"
      :title="t(`${KEY}.grips.${way}`, { course: name })"
      @keydown.enter.prevent="emit('aim', way)"
      @keydown.space.prevent="emit('aim', way)"
      @pointerdown.prevent="emit('wire', $event, way)"
    ></button>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { isFixed } from '@/features/requirements/lib/drawing'
import CourseBox from '@/features/requirements/ui/components/map/CourseBox.vue'
import { localName } from '@/lib/names'

/**
 * A course on the board: pressed, its card opens; carried, it goes to another
 * year; and on each side a grip that a line is drawn from, toward what comes
 * after it or what comes before.
 */
const KEY = 'pages.requirements.board'

const props = defineProps({
  course: { type: Object, required: true },
  box: { type: Object, required: true },
  chosen: { type: Boolean, default: false },
  /** Under the hand that carries it. */
  held: { type: Boolean, default: false },
  /** The last one put on the board. */
  latest: { type: Boolean, default: false },
  /** The line being drawn comes from it. */
  wired: { type: Boolean, default: false },
  /** Whether that line may end at it; nothing while none is being drawn. */
  open: { type: Boolean, default: null },
  wrong: { type: Boolean, default: false },
  /** Beside its code. */
  said: { type: String, default: '' },
})
const emit = defineEmits(['choose', 'carry', 'wire', 'aim', 'nudge'])

const { t } = useI18n()
const name = computed(() => localName(props.course) || t(`${KEY}.newCourse`))
/** What another department's course needs is drawn on its own map. */
const ways = computed(() => (isFixed(props.course) ? ['after'] : ['before', 'after']))

/** The arrows carry it too: across the years the way they point, up and down among the others. */
function onKey(event) {
  const rtl = document.documentElement.dir === 'rtl' ? -1 : 1
  const ways = {
    ArrowLeft: [-rtl, 0],
    ArrowRight: [rtl, 0],
    ArrowUp: [0, -1],
    ArrowDown: [0, 1],
  }
  if (!ways[event.key] || event.altKey || event.ctrlKey) return
  event.preventDefault()
  emit('nudge', ...ways[event.key])
}
</script>

<style scoped>
.node {
  --ink: var(--ot-border-strong);
  --wash: var(--ot-surface);

  position: absolute;
  inset-block-start: 0;
  inset-inline-start: 0;
  inline-size: var(--w);
  block-size: var(--h);
  transform: translate(calc(var(--ot-dir) * -1 * var(--x)), var(--y));
  transition:
    transform var(--ot-d-slow) var(--ot-ease-drawer),
    opacity var(--ot-d-base) var(--ot-ease);
}

.node__body {
  inline-size: 100%;
  block-size: 100%;
  padding: 0;
  border: 0;
  border-radius: var(--ot-r-sm);
  background: none;
  font: inherit;
  color: inherit;
  cursor: grab;
}

.node__body:focus-visible {
  outline: 2px solid var(--ot-brand-600);
  outline-offset: 2px;
}

/* Not saved yet. */
.node.is-fresh {
  --ink: var(--ot-success);
  --wash: var(--ot-success-wash);
}

.node.is-chosen {
  --ink: var(--ot-brand-700);
  --edge: var(--ot-rule);
  --wash: var(--ot-brand-50);

  z-index: 1;
}

.node.is-wrong {
  --ink: var(--ot-danger);
  --wash: var(--ot-danger-wash);
}

/* Just put there: a ring goes out from it once. */
.node.is-latest::after {
  content: '';
  position: absolute;
  inset: 0;
  border: 2px solid var(--ot-brand-500);
  border-radius: var(--ot-r-sm);
  pointer-events: none;
  animation: node-landed 900ms var(--ot-ease-out) both;
}

@keyframes node-landed {
  to {
    opacity: 0;
    transform: scale(1.12, 1.35);
  }
}

/* Lifted off the board by the hand: it follows it, and casts a shadow. */
.node.is-held {
  z-index: 3;
  pointer-events: none;
  transition: none;
}

.node.is-held :deep(.box) {
  box-shadow: var(--ot-shadow-lg);
  transform: rotate(calc(var(--ot-dir) * -1.2deg)) scale(1.03);
}

/* ---- While a line is drawn: where it may end, and where it may not ---- */

.node.is-wired {
  --ink: var(--pen);
  --edge: var(--ot-rule);
}

.node.is-open {
  --ink: color-mix(in oklab, var(--pen) 60%, var(--ot-surface));
}

.node.is-open:hover {
  --ink: var(--pen);
  --wash: color-mix(in oklab, var(--pen) 10%, var(--ot-surface));
}

.node.is-shut {
  opacity: 0.4;
}

.node:is(.is-open, .is-shut) .node__body {
  cursor: crosshair;
}

/* ---- The grips ---- */

.node__grip {
  position: absolute;
  inset-block-start: 50%;
  display: grid;
  place-items: center;
  inline-size: var(--ot-s-8);
  block-size: var(--ot-s-8);
  margin-block-start: calc(var(--ot-s-8) / -2);
  padding: 0;
  border: 0;
  background: none;
  cursor: crosshair;
  touch-action: none;
}

.node__grip.is-before {
  --inward: -1;

  inset-inline-start: calc(var(--ot-s-8) / -2);
}

.node__grip.is-after {
  --inward: 1;

  inset-inline-end: calc(var(--ot-s-8) / -2);
}

.node__grip::before {
  content: '';
  inline-size: var(--ot-s-3);
  block-size: var(--ot-s-3);
  border: 2px solid var(--pen);
  border-radius: 50%;
  background: var(--ot-surface);
  opacity: 0;
  transform: scale(0.5);
  transition:
    opacity var(--ot-d-fast) var(--ot-ease),
    background-color var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-spring);
}

.node:is(:focus-within, .is-chosen, .is-wired) .node__grip::before {
  opacity: 1;
  transform: none;
}

.node__grip:focus-visible {
  outline: none;
}

.node__grip:focus-visible::before {
  background: var(--pen);
  box-shadow: var(--ot-ring);
}

/* A finger does not hover: the grips are there to be seen, inside the edge, for the arrows to be seen too. */
@media (hover: none) {
  .node__grip::before {
    inline-size: 10px;
    block-size: 10px;
    opacity: 0.7;
    transform: none;
    translate: calc(var(--ot-dir) * var(--inward) * var(--ot-s-3) / 2);
  }
}

@media (hover: hover) and (pointer: fine) {
  .node:hover .node__grip::before {
    opacity: 1;
    transform: none;
  }

  .node__grip:hover::before {
    background: var(--pen);
    transform: scale(1.35);
  }
}

@media (prefers-reduced-motion: reduce) {
  .node {
    transition-duration: 0s;
  }

  .node.is-latest::after {
    display: none;
  }
}
</style>
