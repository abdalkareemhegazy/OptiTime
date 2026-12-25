<template>
  <nav class="strip" :aria-label="t(`${KEY}.stripLabel`)">
    <p class="strip__hint">{{ t(`${KEY}.stripLabel`) }} · {{ t(`${KEY}.stripHint`) }}</p>
    <ol class="strip__weeks">
      <li v-for="week in weeks" :key="week.week" :style="{ '--i': week.week }">
        <button
          type="button"
          class="strip__week"
          :class="{ 'is-on': week.topics.length, 'is-beyond': week.beyond }"
          :aria-label="said(week)"
          :title="said(week)"
          @click="emit('go', week.week)"
        >
          {{ week.week }}
        </button>
      </li>
    </ol>
  </nav>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import { countKey } from '@/lib/countKey'

/**
 * The term's weeks in a row: one with a topic is inked, one without stays
 * paper, one past the end of the term is marked. A week pressed is scrolled
 * to.
 */
const KEY = 'pages.coursesManagement.syllabus'

defineProps({
  /** @type {Array<{ week: number, beyond: boolean, topics: Array<any> }>} */
  weeks: { type: Array, required: true },
})
const emit = defineEmits(['go'])
const { t } = useI18n()

const said = (week) =>
  t(countKey(`${KEY}.weekTopics`, week.topics.length, { zero: true }), {
    week: week.week,
    count: week.topics.length,
  })
</script>

<style scoped>
.strip {
  display: grid;
  gap: var(--ot-s-2);
}

.strip__hint {
  margin: 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
}

.strip__weeks {
  display: flex;
  gap: var(--ot-s-1);
  margin: 0;
  padding: 0 0 var(--ot-s-1);
  overflow-x: auto;
  scrollbar-width: none;
  list-style: none;
}

.strip__weeks::-webkit-scrollbar {
  display: none;
}

.strip__weeks > li {
  animation: ot-settle var(--ot-d-slow) var(--ot-ease-out) both;
  animation-delay: calc(min(var(--i), 20) * 14ms);
}

.strip__week {
  display: grid;
  place-items: center;
  inline-size: var(--ot-control-sm);
  block-size: var(--ot-control-sm);
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-sm);
  background: var(--ot-surface);
  font: 600 var(--ot-t-xs) / 1 var(--ot-font-en);
  color: var(--ot-text-faint);
  cursor: pointer;
  transition:
    background-color var(--ot-d-base) var(--ot-ease),
    border-color var(--ot-d-base) var(--ot-ease),
    color var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-spring);
}

.strip__week.is-on {
  border-color: var(--ot-brand-600);
  background: var(--ot-brand-600);
  color: var(--ot-on-brand);
}

.strip__week.is-beyond {
  border-style: dashed;
  border-color: var(--ot-warning);
}

.strip__week.is-beyond.is-on {
  background: var(--ot-warning);
  color: var(--ot-surface);
}

.strip__week:active {
  transform: scale(0.92);
}

.strip__week:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

@media (hover: hover) and (pointer: fine) {
  .strip__week:hover:not(.is-on) {
    border-color: var(--ot-brand-400);
    color: var(--ot-brand-700);
  }
}

@media (prefers-reduced-motion: reduce) {
  .strip__weeks > li {
    animation: none;
  }
}
</style>
