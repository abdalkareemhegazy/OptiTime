<template>
  <button
    type="button"
    class="box ot-rise"
    :class="[`is-${view.state}`, { 'is-open': open, 'is-faded': faded }]"
    :style="{ '--tint': view.tint || 'var(--ot-brand-600)' }"
    aria-haspopup="dialog"
    @click="toggle(keyOf(view))"
  >
    <span class="box__top">
      <span class="box__code" dir="ltr">{{ view.code }}</span>
      <StructureBadge v-if="view.state !== 'ready'" :view="view" />
    </span>
    <span class="box__name">{{ view.name }}</span>
    <StructureLeader class="box__leader" :view="view" />
    <span v-if="figures" class="box__figures">{{ figures }}</span>
  </button>
</template>

<script setup>
import { computed } from 'vue'
import { keyOf } from '@/features/organization/lib/structureRegister'
import { useStructure } from '@/features/organization/model/composables/useStructureRegister'
import StructureBadge from '@/features/organization/ui/components/register/StructureBadge.vue'
import StructureLeader from '@/features/organization/ui/components/register/StructureLeader.vue'
import { useCounted } from '@/lib/useCounted'

/**
 * One faculty, department or office in the drawing: its code and name, who
 * leads it, and how many study or work in it; a state other than ready said
 * in words, and its faculty's colour along its top. Pressed, its details
 * open beside the drawing.
 */
const KEY = 'pages.organization'
const FIGURES = {
  faculty: ['students', 'teachers'],
  department: ['students', 'teachers'],
  unit: ['members'],
}

const props = defineProps({
  view: { type: Object, required: true },
  /** Not among what the person narrowed to: kept in its place, quieter. */
  faded: { type: Boolean, default: false },
})

const counted = useCounted()
const { shown, toggle } = useStructure()

const open = computed(() => shown.open === keyOf(props.view))
// Nobody counted is not said: the drawing stays quiet where there is nothing.
const figures = computed(() =>
  FIGURES[props.view.kind]
    .filter((figure) => props.view.counts[figure])
    .map((figure) => counted(`${KEY}.${figure}`, props.view.counts[figure]))
    .join(' · '),
)
</script>

<style scoped>
.box {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  align-content: start;
  gap: var(--ot-s-1);
  inline-size: 100%;
  padding: var(--ot-s-3);
  border: 1px solid var(--ot-border);
  border-block-start: 3px solid var(--tint);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-xs);
  font: inherit;
  text-align: start;
  color: var(--ot-text);
  cursor: pointer;
  /* Each level after the lines that reach it, its boxes one after another. */
  animation-delay: calc(
    (var(--level) + 0.5) * var(--chart-beat) + min(var(--i), 8) * var(--ot-stagger)
  );
  transition:
    transform var(--ot-d-fast) var(--ot-ease),
    box-shadow var(--ot-d-fast) var(--ot-ease),
    opacity var(--ot-d-base) var(--ot-ease);
}

.box:hover {
  transform: translateY(-2px);
  box-shadow: var(--ot-shadow-md);
}

.box:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.box.is-open {
  border-color: var(--ot-brand-600);
  box-shadow:
    0 0 0 1px var(--ot-brand-600),
    var(--ot-shadow-md);
}

.box.is-lacking:not(.is-open) {
  border-color: color-mix(in srgb, var(--ot-danger) 40%, var(--ot-border));
}

.box.is-closed {
  border-style: dashed;
  background: var(--ot-surface-2);
  color: var(--ot-text-muted);
}

.box.is-faded {
  opacity: 0.4;
}

.box__top {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: var(--ot-s-1) var(--ot-s-2);
}

.box__code {
  font-family: var(--ot-font-en);
  font-size: var(--ot-t-xs);
  font-weight: 700;
  letter-spacing: var(--ot-track-wide);
  color: var(--ot-text-faint);
}

.box__name {
  font-weight: 700;
  line-height: var(--ot-lh-snug);
}

.box__leader {
  font-size: var(--ot-t-sm);
}

.box__leader :deep(.ot-reg__title) {
  font-weight: 500;
}

.box__figures {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
}
</style>
