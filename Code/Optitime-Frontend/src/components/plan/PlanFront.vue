<template>
  <button
    type="button"
    class="front"
    :class="{
      'is-drawn': place.drawn,
      'is-shut': !place.isOpen,
      'is-faint': faint,
      'is-lifted': lifted,
    }"
    :aria-label="said"
    :data-front="place.id"
    :disabled="place.drawn"
  >
    <PlanFacade :floors="floors" :place="place" />

    <span class="front__plate">
      <span class="front__name">{{ place.name }}</span>
      <span class="front__facts">{{ facts }}</span>
      <span v-if="matches" class="front__matches">{{ matches }}</span>
      <slot v-else />
    </span>
  </button>
</template>

<script setup>
import PlanFacade from '@/components/plan/PlanFacade.vue'

/**
 * A building as it is seen from its campus: its walls, and its name on the
 * ground before them, with what the page says of it. Pressed, it is gone
 * into.
 */
defineProps({
  /** @type {import('vue').PropType<{ id: string, code: string, name: string, tint: string, isOpen: boolean, drawn?: boolean }>} */
  place: { type: Object, required: true },
  /** From the roof down, as `floorsOf` gives them. */
  floors: { type: Array, required: true },
  facts: { type: String, default: '' },
  /** How many of what is asked for are in it, when something is. */
  matches: { type: String, default: '' },
  /** The whole of it in words. */
  said: { type: String, required: true },
  faint: { type: Boolean, default: false },
  /** In the hand now. */
  lifted: { type: Boolean, default: false },
})
</script>

<style scoped>
.front {
  display: grid;
  justify-items: center;
  padding: 0;
  border: 0;
  background: none;
  font: inherit;
  color: var(--ot-text);
  cursor: pointer;
  user-select: none;
  transition: opacity var(--ot-d-base) var(--ot-ease);
}

/* The ring of it is round its walls. */
.front:focus-visible {
  outline: none;
}

.front.is-drawn {
  cursor: default;
}

.front.is-faint {
  opacity: 0.4;
}

.front.is-lifted {
  opacity: 0.3;
}

.front__plate {
  display: grid;
  align-content: start;
  justify-items: center;
  gap: var(--ot-s-half);
  inline-size: 100%;
  min-inline-size: min(100%, 11rem);
  max-inline-size: 17rem;
  block-size: var(--plate);
  padding: var(--ot-s-2) var(--ot-s-3) 0;
  text-align: center;
}

.front__name {
  display: -webkit-box;
  overflow: hidden;
  font-size: var(--ot-t-sm);
  font-weight: 700;
  line-height: var(--ot-lh-snug);
  text-wrap: balance;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 2;
  line-clamp: 2;
  transition: color var(--ot-d-fast) var(--ot-ease);
}

.front__facts {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.front__matches {
  padding: 0 var(--ot-s-2);
  border-radius: var(--ot-r-pill);
  background: var(--ot-brand-50);
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-brand-700);
}

@media (hover: hover) {
  .front:not(:disabled):hover .front__name {
    color: var(--ot-brand-700);
  }
}
</style>
