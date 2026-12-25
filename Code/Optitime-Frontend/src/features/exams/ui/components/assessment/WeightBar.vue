<template>
  <div class="weights" :class="{ 'is-slim': slim }">
    <div class="weights__bar" aria-hidden="true">
      <span
        v-for="(part, index) in parts"
        :key="part.key"
        class="weights__part"
        :class="{ 'is-pale': part.pale }"
        :style="{ '--share': part.weight, '--tone': part.tone, '--i': index }"
      >
        <b v-if="!slim && part.width >= 8" dir="ltr">{{ formatNumber(part.weight) }}%</b>
      </span>
      <span v-if="missing > 0" class="weights__gap" :style="{ '--share': missing }"></span>
    </div>
    <ul v-if="!bare" class="weights__names">
      <li v-for="part in parts" :key="part.key" :style="{ '--tone': part.tone }">
        <i :class="part.icon" aria-hidden="true"></i>
        {{ localName(part) || t('pages.examsSessionGrades.components.unnamed') }}
        <b dir="ltr">{{ formatNumber(part.weight) }}%</b>
      </li>
    </ul>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { formatNumber } from '@/features/exams/lib/assessmentComponents'
import { localName } from '@/lib/names'

/**
 * What a grade is made of, as one bar: each part as wide as its weight of
 * 100, named under it with its weight. Short of 100, the rest stays empty.
 */
const props = defineProps({
  /** The strip of a set (stripOf). */
  parts: { type: Array, required: true },
  /** Without the names: the parts are listed under it anyway. */
  bare: { type: Boolean, default: false },
  /** A thin bar with no figures in it, where there are many. */
  slim: { type: Boolean, default: false },
})

const { t } = useI18n()
const missing = computed(() => 100 - props.parts.reduce((sum, part) => sum + part.weight, 0))
</script>

<style scoped>
.weights {
  display: grid;
  gap: var(--ot-s-3);
}

.weights__bar {
  display: flex;
  gap: var(--ot-s-half);
  block-size: var(--ot-s-8);
  overflow: hidden;
  border-radius: var(--ot-r-sm);
}

.weights.is-slim {
  gap: var(--ot-s-2);
}

.is-slim > .weights__bar {
  block-size: var(--ot-s-2);
  border-radius: var(--ot-r-pill);
}

.weights__part,
.weights__gap {
  flex: var(--share) 1 0;
  min-inline-size: 0;
  transition: flex-grow var(--ot-d-slow) var(--ot-ease-drawer);
}

.weights__part {
  display: grid;
  place-items: center;
  background: var(--tone);
  transform-origin: right;
  animation: ot-ink var(--ot-d-stage) var(--ot-ease-out) both;
  animation-delay: calc(var(--i) * var(--ot-stagger));
}

html[dir='ltr'] .weights__part {
  transform-origin: left;
}

.weights__part b {
  font: 700 var(--ot-t-xs) / 1 var(--ot-font-en);
  color: var(--ot-on-brand);
}

.weights__part.is-pale b {
  color: var(--ot-brand-900);
}

/* What is still to give out. */
.weights__gap {
  background: repeating-linear-gradient(
    -45deg,
    var(--ot-border) 0 var(--ot-s-half),
    var(--ot-surface-2) var(--ot-s-half) var(--ot-s-2)
  );
}

.weights__names {
  display: flex;
  flex-wrap: wrap;
  gap: var(--ot-s-1) var(--ot-s-5);
  margin: 0;
  padding: 0;
  font-size: var(--ot-t-sm);
  list-style: none;
}

.weights__names li {
  display: inline-flex;
  align-items: center;
  gap: var(--ot-s-2);
}

.weights__names i {
  color: var(--tone);
}

.weights__names b {
  font-family: var(--ot-font-en);
  font-weight: 700;
  font-variant-numeric: tabular-nums;
}

@media (prefers-reduced-motion: reduce) {
  .weights__part {
    animation: none;
  }
}
</style>
