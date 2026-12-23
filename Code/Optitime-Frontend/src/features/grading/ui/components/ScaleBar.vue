<template>
  <div
    class="scale"
    :class="{ 'is-tried': mark !== null }"
    :style="{ '--pass': `${passMark}%`, '--at': `${mark ?? 0}%` }"
  >
    <span v-if="mark !== null" class="scale__pin" aria-hidden="true">
      <b>{{ number(mark) }}</b>
    </span>
    <div class="scale__strip" aria-hidden="true">
      <span
        v-for="(row, index) in rising"
        :key="row.key ?? row.letter"
        class="scale__letter"
        :class="{ 'is-here': here === row }"
        :style="{ '--share': row.until - row.from, '--tone': toneOf(row), '--i': index }"
      >
        <b dir="ltr">{{ row.letter || '?' }}</b>
      </span>
    </div>
    <span class="scale__pass" aria-hidden="true"></span>
    <input
      v-if="mark !== null"
      class="scale__range"
      type="range"
      min="0"
      max="100"
      step="1"
      :aria-label="label"
      :aria-valuetext="valueText"
      :value="mark"
      @input="mark = Number($event.target.value)"
    />
    <div class="scale__marks" aria-hidden="true">
      <span
        v-for="row in marked"
        :key="row.key ?? row.letter"
        :class="{ 'is-pass': row.from === Number(passMark), 'is-end': !row.from }"
        :style="{ '--from': `${row.from}%` }"
      >
        <template v-if="row.from === Number(passMark)">
          {{ t('pages.gradingSchemes.passFrom', { mark: number(row.from) }) }}
        </template>
        <template v-else>{{ number(row.from) }}</template>
      </span>
      <span class="is-end" :style="{ '--from': '100%' }">100</span>
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { letterAt, toneOf } from '@/features/grading/lib/schemeRules'
import { number } from '@/lib/formats'

/**
 * A scheme as one ruler from 0 to 100: each letter as wide as its marks, in
 * its colour, the pass mark a line through it. With a mark to try, a pin
 * stands at it and is dragged along, and its letter lights.
 */
/** Of a hundred: how near the words at the pass mark a failing letter's start is left unsaid. */
const WORDS_TAKE = 16

const props = defineProps({
  /** What scaleOf gives: the letters, highest first. */
  scale: { type: Array, required: true },
  passMark: { type: [Number, String], required: true },
  /** Without a mark to try: the key of the letter to light. */
  lit: { type: String, default: '' },
  /** What the pin is for, to a screen reader, and what it says where it is. */
  label: { type: String, default: '' },
  valueText: { type: String, default: '' },
})
const mark = defineModel('mark', { type: Number, default: null })

const { t } = useI18n()

const rising = computed(() => [...props.scale].reverse())
/** The letters whose start is written under the ruler. */
const marked = computed(() =>
  rising.value.filter((row) => {
    const short = Number(props.passMark) - row.from
    return !row.from || short <= 0 || short > WORDS_TAKE
  }),
)
const here = computed(() =>
  mark.value === null
    ? props.scale.find((row) => row.key === props.lit)
    : letterAt(props.scale, mark.value),
)
</script>

<style scoped>
.scale {
  container: scale / inline-size;
  position: relative;
}

.scale.is-tried {
  padding-block-start: var(--ot-s-8);
}

.scale__strip {
  display: flex;
  block-size: var(--ot-control-lg);
  overflow: hidden;
  border-radius: var(--ot-r-md);
}

.scale__letter {
  display: grid;
  flex: var(--share) 1 0;
  place-items: center;
  min-inline-size: 0;
  overflow: hidden;
  background: color-mix(in oklab, var(--tone) var(--ink, 24%), var(--ot-surface));
  color: var(--ot-text);
  transform-origin: right;
  transition:
    flex-grow var(--ot-d-slow) var(--ot-ease-drawer),
    background-color var(--ot-d-base) var(--ot-ease),
    color var(--ot-d-base) var(--ot-ease);
  animation: ot-ink var(--ot-d-stage) var(--ot-ease-out) both;
  animation-delay: calc(min(var(--i), 10) * var(--ot-stagger));
}

html[dir='ltr'] .scale__letter {
  transform-origin: left;
}

.scale__letter b {
  font: 700 var(--ot-t-sm) / 1 var(--ot-font-en);
}

/* A line between two of them that takes no width, so each starts at its mark. */
.scale__letter + .scale__letter {
  box-shadow: inset calc(var(--ot-dir) * -1px) 0 0 var(--ot-surface);
}

/* The letter the mark earns, or the one being written, in its full colour. */
.scale__letter.is-here {
  --ink: 100%;

  color: var(--ot-on-brand);
}

/* ---- The pass mark: a line through the ruler ---- */

.scale__pass {
  position: absolute;
  inset-inline-start: var(--pass);
  inset-block-end: calc(var(--ot-s-5) + var(--ot-s-half));
  block-size: calc(var(--ot-control-lg) + var(--ot-s-2));
  border-inline-start: 2px solid var(--ot-text);
  pointer-events: none;
  transition: inset-inline-start var(--ot-d-slow) var(--ot-ease-drawer);
}

/* ---- The pin: as wide as the ruler and slid along it, so nothing is laid out again ---- */

.scale__pin {
  position: absolute;
  inset-block-start: 0;
  inset-inline: 0;
  /* It points into the ruler, and stops above the letters. */
  block-size: calc(var(--ot-s-8) + var(--ot-s-3));
  z-index: 1;
  border-inline-start: 2px solid var(--ot-brand-800);
  pointer-events: none;
  transform: translateX(calc(var(--ot-dir) * -1 * var(--at)));
  transition: transform var(--ot-d-instant) var(--ot-ease-out);
}

.scale__pin b {
  position: absolute;
  inset-block-start: 0;
  inset-inline-start: 0;
  min-inline-size: var(--ot-s-8);
  padding: var(--ot-s-half) var(--ot-s-2);
  border-radius: var(--ot-r-sm);
  background: var(--ot-brand-800);
  font: 700 var(--ot-t-xs) / 1.6 var(--ot-font-en);
  color: var(--ot-on-brand);
  text-align: center;
  transform: translateX(calc(var(--ot-dir) * 50%));
}

/* The hand takes the pin anywhere on the ruler. */
.scale__range {
  position: absolute;
  inset-inline: 0;
  inset-block-end: var(--ot-s-5);
  z-index: 2;
  inline-size: 100%;
  block-size: calc(var(--ot-control-lg) + var(--ot-s-2));
  margin: 0;
  appearance: none;
  background: transparent;
  cursor: ew-resize;
}

.scale__range::-webkit-slider-thumb {
  inline-size: 1px;
  block-size: 100%;
  appearance: none;
  background: transparent;
}

.scale__range::-moz-range-thumb {
  inline-size: 1px;
  block-size: 100%;
  border: 0;
  background: transparent;
}

.scale__range:focus-visible {
  outline: none;
  border-radius: var(--ot-r-md);
  box-shadow: var(--ot-ring);
}

/* ---- Where each letter starts ---- */

.scale__marks {
  position: relative;
  block-size: var(--ot-s-5);
  margin-block-start: var(--ot-s-1);
  font: 600 var(--ot-t-xs) / var(--ot-s-5) var(--ot-font-en);
  color: var(--ot-text-faint);
}

.scale__marks > span {
  position: absolute;
  inset-inline-start: var(--from);
  transform: translateX(calc(var(--ot-dir) * 50%));
  transition: inset-inline-start var(--ot-d-slow) var(--ot-ease-drawer);
}

.scale__marks > .is-end:first-child {
  transform: none;
}

.scale__marks > .is-end:last-child {
  transform: translateX(calc(var(--ot-dir) * 100%));
}

/* Where passing starts is said in words, on the side of the marks that fail. */
.scale__marks > .is-pass {
  inset-inline: auto calc(100% - var(--from));
  font: 700 var(--ot-t-xs) / var(--ot-s-5) var(--ot-font-ui);
  color: var(--ot-text);
  white-space: nowrap;
  transform: none;
}

@container scale (max-width: 560px) {
  .scale__letter b {
    font-size: calc(var(--ot-t-2xs) * 0.92);
  }

  .scale__marks > :not(.is-pass, .is-end) {
    display: none;
  }
}

@media (prefers-reduced-motion: reduce) {
  .scale__letter {
    animation: none;
  }
}
</style>
