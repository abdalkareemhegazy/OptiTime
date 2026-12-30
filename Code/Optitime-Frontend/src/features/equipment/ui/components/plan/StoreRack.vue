<template>
  <button
    type="button"
    class="rack ot-rise"
    :class="{
      'is-chosen': chosen,
      'is-faint': narrowed && !hold.count,
      'is-target': plan.takes(store.key),
      'is-over': plan.over.value === store.key,
    }"
    :aria-label="factLine([store.name, devices(hold.count)])"
    :aria-pressed="chosen ? 'true' : 'false'"
    :data-drop="store.key"
    :style="{ '--tint': store.faculty?.color || HOUSE_TINT }"
    @click="plan.choose(store.key)"
  >
    <span class="rack__head">
      <b>{{ store.name }}</b>
      <span>{{ devices(hold.count) }}</span>
    </span>
    <span class="rack__shelves" aria-hidden="true">
      <span v-for="kind in boxes" :key="kind.id" class="rack__box" :title="kind.name">
        <i :class="kind.icon"></i>{{ number(kind.count) }}
      </span>
      <span v-if="rest" class="rack__box is-rest">+{{ number(rest) }}</span>
    </span>
  </button>
</template>

<script setup>
import { computed } from 'vue'
import { useEquipmentPlan } from '@/features/equipment/model/composables/useEquipmentPlan'
import { useEquipment } from '@/features/equipment/model/composables/useEquipmentRegister'
import { useEquipmentWords } from '@/features/equipment/model/composables/useEquipmentWords'
import { factLine, number } from '@/lib/formats'
import { HOUSE_TINT } from '@/lib/plan/building'

/**
 * An owner's store: a box on its shelves for each kind, with how many there
 * are. Pressed, it says what they are.
 */
/** The boxes there is room for, the fullest first; the rest are counted. */
const BOXES = 9

const props = defineProps({
  /** @type {import('vue').PropType<{ key: string, name: string, faculty: any }>} */
  store: { type: Object, required: true },
})

const { devices } = useEquipmentWords()
const { narrowed } = useEquipment()
const plan = useEquipmentPlan()

const hold = computed(() => plan.held.value(props.store.key))
const chosen = computed(() => plan.chosen.value?.key === props.store.key)
/** One more than there is room for takes the place of the count of it. */
const rest = computed(() => {
  const more = hold.value.kinds.length - BOXES
  return more > 1 ? more : 0
})
const boxes = computed(() => (rest.value ? hold.value.kinds.slice(0, BOXES) : hold.value.kinds))
</script>

<style scoped>
.rack {
  --board: 2.25rem;

  display: grid;
  grid-template-columns: minmax(0, 1fr);
  grid-template-rows: auto 1fr;
  gap: var(--ot-s-2);
  padding: 0;
  border: 0;
  background: none;
  font: inherit;
  text-align: start;
  color: var(--ot-text);
  cursor: pointer;
  transition: opacity var(--ot-d-base) var(--ot-ease);
}

.rack__head {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  justify-content: space-between;
  gap: 0 var(--ot-s-3);
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.rack__head b {
  font-size: var(--ot-t-sm);
  color: var(--ot-text);
  transition: color var(--ot-d-fast) var(--ot-ease);
}

/* Two posts, a board under each line of boxes, and the owner's colour along the top. */
.rack__shelves {
  display: flex;
  flex-wrap: wrap;
  align-content: flex-start;
  gap: 0 var(--ot-s-1);
  min-block-size: calc(var(--board) * 2);
  padding-inline: var(--ot-s-2);
  border: var(--plan-line) solid var(--plan-ink);
  border-block-start: var(--ot-s-1) solid var(--tint);
  border-block-end: 0;
  background-color: var(--ot-surface);
  background-image: repeating-linear-gradient(
    to bottom,
    transparent 0 calc(var(--board) - var(--plan-line)),
    var(--plan-ink) calc(var(--board) - var(--plan-line)) var(--board)
  );
  transition:
    background-color var(--ot-d-fast) var(--ot-ease),
    box-shadow var(--ot-d-fast) var(--ot-ease);
}

.rack__box {
  display: inline-flex;
  align-items: center;
  gap: var(--ot-s-1);
  block-size: calc(var(--board) - var(--ot-s-2) - var(--plan-line));
  margin-block: var(--ot-s-2) var(--plan-line);
  padding-inline: var(--ot-s-2);
  border: 1px solid color-mix(in srgb, var(--ot-brand-500) 40%, var(--ot-surface));
  border-block-end: 0;
  border-radius: var(--ot-r-xs) var(--ot-r-xs) 0 0;
  background: color-mix(in srgb, var(--ot-brand-500) 12%, var(--ot-surface));
  font: 700 var(--ot-t-xs) / 1 var(--ot-font-en);
}

.rack__box i {
  color: var(--ot-brand-500);
}

.rack__box.is-rest {
  border-style: dashed;
  background: var(--ot-surface);
  color: var(--ot-text-muted);
}

/* ---- Not among what is asked for, chosen, or where what is in the hand may go ---- */

.rack.is-faint {
  opacity: 0.4;
}

.rack.is-target .rack__shelves {
  outline: 1px dashed var(--ot-brand-600);
  outline-offset: var(--ot-s-half);
}

.rack.is-over .rack__shelves {
  outline-style: solid;
  background-color: var(--ot-brand-50);
}

.rack:focus-visible {
  outline: none;
}

.rack.is-chosen .rack__shelves,
.rack:focus-visible .rack__shelves {
  box-shadow: var(--ot-ring);
}

@media (hover: hover) {
  .rack:hover .rack__shelves {
    background-color: var(--ot-brand-50);
  }

  .rack:hover .rack__head b {
    color: var(--ot-brand-700);
  }
}
</style>
