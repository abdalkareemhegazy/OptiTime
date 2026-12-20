<template>
  <div
    class="facets"
    :class="{ 'is-close': close }"
    role="group"
    :aria-label="t(`${KEY}.filtersLabel`)"
  >
    <div v-for="(facet, index) in facets" :key="facet.key" class="facet" :style="{ '--i': index }">
      <span class="facet__label">{{ facet.label }}</span>
      <div class="facet__choices">
        <button
          v-for="option in facet.choices"
          :key="option.value"
          type="button"
          class="facet__choice"
          :aria-pressed="facet.chosen === option.value ? 'true' : 'false'"
          :disabled="!option.count && facet.chosen !== option.value"
          @click="emit('pick', facet.key, option.value)"
        >
          {{ option.label }}
          <span class="facet__count">{{ number(option.count) }}</span>
        </button>
      </div>
    </div>

    <!-- On a phone the order has no room in the bar, so it is chosen here. -->
    <div v-if="sorts.length > 1" class="facet is-order" :style="{ '--i': facets.length }">
      <span class="facet__label">{{ t(`${KEY}.sort`) }}</span>
      <div class="facet__choices">
        <button
          v-for="order in sorts"
          :key="order.value"
          type="button"
          class="facet__choice"
          :aria-pressed="sort === order.value ? 'true' : 'false'"
          @click="sort = order.value"
        >
          {{ order.label }}
        </button>
      </div>
    </div>
  </div>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import { number } from '@/lib/formats'

/** What else narrows a register: a press each, with how many rows it would show. */
const KEY = 'common.register'

defineProps({
  facets: { type: Array, required: true },
  sorts: { type: Array, default: () => [] },
  /** A line each, its choices in a word and without their counts. */
  close: { type: Boolean, default: false },
})
const emit = defineEmits(['pick'])
const sort = defineModel('sort', { type: String, default: '' })

const { t } = useI18n()
</script>

<style scoped>
.facets {
  display: grid;
  gap: var(--ot-s-3);
  padding: var(--ot-s-4) var(--ot-s-5);
  border-block-start: 1px solid var(--ot-border-soft);
  background: var(--ot-surface-2);
  animation: facets-open var(--ot-d-slow) var(--ot-ease-drawer) both;
}

@keyframes facets-open {
  from {
    opacity: 0;
    clip-path: inset(0 0 100% 0);
  }
}

.facet {
  display: grid;
  grid-template-columns: 140px minmax(0, 1fr);
  align-items: baseline;
  gap: var(--ot-s-3);
  animation: ot-settle var(--ot-d-slow) var(--ot-ease-out) both;
  animation-delay: calc(min(var(--i), 8) * var(--ot-stagger));
}

.facet.is-order {
  display: none;
}

.facet__label {
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.facet__choices {
  display: flex;
  flex-wrap: wrap;
  gap: var(--ot-s-2);
}

.facet__choice {
  display: inline-flex;
  align-items: center;
  gap: var(--ot-s-2);
  min-block-size: var(--ot-control-sm);
  padding-inline: var(--ot-s-3);
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-sm);
  color: var(--ot-text);
  cursor: pointer;
  transition:
    background-color var(--ot-d-fast) var(--ot-ease),
    border-color var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-spring);
}

.facet__count {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
  font-variant-numeric: tabular-nums;
}

.facet__choice[aria-pressed='true'] {
  border-color: var(--ot-brand-600);
  background: var(--ot-brand-600);
  color: var(--ot-on-brand);
}

.facet__choice[aria-pressed='true'] .facet__count {
  color: inherit;
  opacity: 0.8;
}

.facet__choice:disabled {
  cursor: default;
  opacity: 0.45;
}

.facet__choice:active:not(:disabled) {
  transform: scale(0.96);
}

.facet__choice:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

@media (hover: hover) and (pointer: fine) {
  .facet__choice:hover:not(:disabled, [aria-pressed='true']) {
    border-color: var(--ot-brand-400);
  }
}

@container register (max-width: 720px) {
  .facets {
    padding: var(--ot-s-3) var(--ot-s-4);
  }

  .facet {
    grid-template-columns: minmax(0, 1fr);
    gap: var(--ot-s-2);
  }

  .facet.is-order {
    display: grid;
  }
}

.facets.is-close {
  gap: var(--ot-s-2);
  padding: var(--ot-s-3);
}

.is-close .facet {
  grid-template-columns: var(--ot-s-12) minmax(0, 1fr);
  gap: var(--ot-s-2);
}

.is-close .facet__choices {
  gap: var(--ot-s-1);
}

.is-close .facet__choice {
  justify-content: center;
  min-inline-size: var(--ot-control-sm);
  padding-inline: var(--ot-s-2);
}

.is-close .facet__count {
  display: none;
}

@media (prefers-reduced-motion: reduce) {
  .facets,
  .facet {
    animation: none;
  }
}
</style>
