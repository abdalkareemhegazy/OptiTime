<template>
  <section v-if="reasons.length" class="reasons" :aria-labelledby="titleId">
    <h3 :id="titleId" class="reasons__title">
      <i class="bi bi-sign-stop" aria-hidden="true"></i>
      {{ title }}
    </h3>
    <TransitionGroup tag="ul" name="ot-list" class="reasons__list">
      <li v-for="(reason, index) in reasons" :key="reason.key" :style="{ '--i': index }">
        <button
          type="button"
          class="reason"
          :aria-pressed="chosen === reason.key ? 'true' : 'false'"
          @click="emit('pick', reason.key)"
        >
          <span class="reason__count"><AppCountUp :value="reason.count" /></span>
          {{ reason.label }}
        </button>
      </li>
    </TransitionGroup>
  </section>
</template>

<script setup>
import { useId } from 'vue'
import AppCountUp from '@/components/common/AppCountUp.vue'

/** What holds rows back, each reason with how many it holds and a press to see them. */
defineProps({
  title: { type: String, required: true },
  /** @type {Array<{ key: string, label: string, count: number }>} */
  reasons: { type: Array, required: true },
  chosen: { type: String, default: '' },
})
const emit = defineEmits(['pick'])

const titleId = useId()
</script>

<style scoped>
.reasons {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--ot-s-2) var(--ot-s-4);
}

.reasons__title {
  display: inline-flex;
  align-items: center;
  gap: var(--ot-s-2);
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 700;
  color: var(--ot-danger);
}

.reasons__list {
  display: flex;
  flex-wrap: wrap;
  gap: var(--ot-s-2);
  margin: 0;
  padding: 0;
  list-style: none;
}

.reasons__list > li {
  animation: ot-settle var(--ot-d-stage) var(--ot-ease-out) both;
  animation-delay: calc(var(--ot-d-slow) + min(var(--i), 8) * var(--ot-stagger));
}

.reason {
  display: inline-flex;
  align-items: center;
  gap: var(--ot-s-2);
  min-block-size: var(--ot-control-sm);
  padding-block: 0;
  padding-inline: var(--ot-s-1) var(--ot-s-3);
  border: 1px solid color-mix(in srgb, var(--ot-danger) 24%, transparent);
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

.reason__count {
  display: inline-grid;
  place-items: center;
  min-inline-size: calc(var(--ot-control-sm) - var(--ot-s-2));
  block-size: calc(var(--ot-control-sm) - var(--ot-s-2));
  padding-inline: var(--ot-s-1);
  border-radius: var(--ot-r-pill);
  background: var(--ot-danger-wash);
  font-weight: 700;
  color: var(--ot-danger);
  font-variant-numeric: tabular-nums;
}

.reason[aria-pressed='true'] {
  border-color: var(--ot-danger);
  background: var(--ot-danger-wash);
}

.reason[aria-pressed='true'] .reason__count {
  background: var(--ot-danger);
  color: var(--ot-surface);
}

.reason:active {
  transform: scale(0.97);
}

.reason:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

@media (hover: hover) and (pointer: fine) {
  .reason:hover {
    border-color: var(--ot-danger);
  }
}

@media (prefers-reduced-motion: reduce) {
  .reasons__list > li {
    animation: none;
  }
}
</style>
