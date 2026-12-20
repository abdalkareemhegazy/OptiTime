<template>
  <div class="figures">
    <div class="ot-stats" role="group" :aria-label="label">
      <button
        v-for="(figure, index) in figures"
        :key="figure.key"
        type="button"
        class="ot-stat figure"
        :class="{ 'is-loud': figure.loud }"
        :aria-pressed="chosen === figure.key ? 'true' : 'false'"
        :style="{ '--i': index, '--ot-mark': figure.tone }"
        @click="emit('pick', figure.key)"
      >
        <span class="ot-stat__label">
          <i :class="figure.icon" aria-hidden="true"></i>
          {{ figure.label }}
        </span>
        <AppCountUp class="ot-stat__value" :delay="120 + index * 70" :value="figure.count" />
        <span class="ot-stat__note">{{ figure.note }}</span>
      </button>
    </div>
  </div>
</template>

<script setup>
import AppCountUp from '@/components/common/AppCountUp.vue'

/**
 * How much of a register stands where, in plain figures: pressed, one shows
 * its rows alone. What needs somebody is said in its colour, and only then.
 */
defineProps({
  /** @type {Array<{ key: string, icon: string, label: string, count: number, note: string, tone?: string, loud?: boolean }>} */
  figures: { type: Array, required: true },
  chosen: { type: String, default: '' },
  label: { type: String, required: true },
})
const emit = defineEmits(['pick'])
</script>

<style scoped>
.figures {
  overflow: clip;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface);
}

.figure {
  border: 0;
  font: inherit;
  text-align: start;
  cursor: pointer;
  animation: ot-settle var(--ot-d-stage) var(--ot-ease-out) both;
  animation-delay: calc(var(--ot-d-fast) + var(--i) * var(--ot-stagger));
}

/* The chosen figure: its colour along the foot, as a tab under a ledger column. */
.figure::after {
  content: '';
  position: absolute;
  inset-inline: 0;
  inset-block-end: 0;
  block-size: var(--ot-rule);
  background: var(--ot-mark, var(--ot-brand-500));
  transform: scaleX(0);
  transition: transform var(--ot-d-slow) var(--ot-ease-drawer);
}

.figure[aria-pressed='true'] {
  background: var(--ot-surface-2);
}

.figure[aria-pressed='true']::after {
  transform: scaleX(1);
}

.figure:focus-visible {
  z-index: 1;
  outline: none;
  box-shadow: inset var(--ot-ring);
}

.figure.is-loud .ot-stat__value {
  color: var(--ot-mark);
}

/* A phone: the figures and their names, two across so each name keeps one line;
   what each means is for a wider screen. */
@media (max-width: 640px) {
  .figure {
    padding: var(--ot-s-3);
  }

  .figure .ot-stat__note {
    display: none;
  }
}

@media (hover: hover) and (pointer: fine) {
  .figure:hover {
    background: var(--ot-surface-2);
  }
}

@media (prefers-reduced-motion: reduce) {
  .figure {
    animation: none;
  }
}
</style>
