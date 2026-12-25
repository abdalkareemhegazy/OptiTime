<template>
  <ol class="terms" :aria-label="t(`${KEY}.label`)">
    <li v-for="(term, at) in map.terms" :key="term.stage ?? 'none'" :style="{ '--i': at }">
      <button
        type="button"
        class="term"
        :class="{ 'is-heavy': term.heavy, 'is-empty': !term.courses.length }"
        :title="term.heavy ? t(`${KEY}.heavy`, { hours: HEAVY }) : undefined"
        @click="go(term.stage)"
      >
        <span class="term__name">{{ stageOf(term.stage) }}</span>
        <span class="term__bar" aria-hidden="true">
          <span :style="{ '--fill': Math.min(1, term.load / FULL) }"></span>
        </span>
        <span class="term__said">{{ said(term) }}</span>
      </button>
    </li>
  </ol>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import { HEAVY } from '@/features/plans/lib/planMap'
import { useRequirementWords } from '@/features/requirements/model/composables/useRequirementWords'
import { useRequirements } from '@/features/requirements/model/composables/useRequirementsMap'
import { useCounted } from '@/lib/useCounted'

/**
 * Over the map, the plan's terms side by side: what each asks of a student,
 * its required hours with each elective's share, as a bar. Pressed, the map
 * brings that term into sight.
 */
const KEY = 'pages.plans.terms'
/** A bar's whole. */
const FULL = 24

const { t } = useI18n()
const counted = useCounted()
const { stageOf } = useRequirementWords()
const { map } = useRequirements()

function said({ courses, hours, electives }) {
  if (!courses.length) return t(`${KEY}.empty`)
  return [
    hours && counted('pages.plans.hours', hours),
    electives && counted(`${KEY}.electives`, electives),
  ]
    .filter(Boolean)
    .join(' · ')
}

function go(stage) {
  document
    .querySelector(`.map__year[data-stage="${stage ?? 'none'}"]`)
    ?.scrollIntoView({ behavior: 'smooth', block: 'nearest', inline: 'center' })
}
</script>

<style scoped>
.terms {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(92px, 1fr));
  gap: var(--ot-s-2);
  margin: 0;
  padding: 0;
  list-style: none;
}

.terms > li {
  min-inline-size: 0;
  animation: ot-settle var(--ot-d-stage) var(--ot-ease-out) both;
  animation-delay: calc(var(--i) * 30ms);
}

.term {
  display: grid;
  gap: var(--ot-s-1);
  inline-size: 100%;
  padding: var(--ot-s-2);
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-sm);
  background: var(--ot-surface);
  font: inherit;
  text-align: start;
  cursor: pointer;
  transition:
    border-color var(--ot-d-fast) var(--ot-ease),
    background-color var(--ot-d-fast) var(--ot-ease);
}

.term:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.term__name {
  font-size: var(--ot-t-xs);
  font-weight: 700;
}

.term__said {
  font-size: var(--ot-t-xs);
  line-height: var(--ot-lh-snug);
  color: var(--ot-text-faint);
}

.term__bar {
  block-size: 6px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  overflow: hidden;
}

.term__bar > span {
  display: block;
  block-size: 100%;
  border-radius: inherit;
  background: var(--ot-brand-500);
  transform: scaleX(var(--fill));
  transform-origin: var(--ot-start, right);
  transition: transform var(--ot-d-stage) var(--ot-ease-drawer);
}

html[dir='ltr'] .term__bar > span {
  transform-origin: left;
}

.term.is-heavy .term__bar > span {
  background: var(--ot-warning);
}

.term.is-heavy .term__said {
  color: var(--ot-warning-strong, var(--ot-warning));
}

.term.is-empty {
  border-style: dashed;
}

@media (hover: hover) and (pointer: fine) {
  .term:hover {
    border-color: var(--ot-brand-300);
    background: var(--ot-brand-50);
  }
}

@media (prefers-reduced-motion: reduce) {
  .terms > li {
    animation: none;
  }
}
</style>
