<template>
  <div
    class="pens"
    :class="{ 'is-block': block }"
    role="radiogroup"
    :aria-label="t(`${KEY}.pens.label`)"
  >
    <button
      v-for="pen in PENS"
      :key="pen"
      type="button"
      class="pen"
      role="radio"
      :aria-checked="model === pen ? 'true' : 'false'"
      :style="{ '--ink': `var(--pen-${pen})` }"
      :title="t(`${KEY}.pens.hints.${pen}`)"
      @click="model = pen"
    >
      <span class="pen__line" :class="`is-${pen}`" aria-hidden="true"></span>
      {{ t(`${KEY}.pens.${pen}`) }}
    </button>
  </div>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import { PENS } from '@/features/requirements/lib/drawing'

/** What a line says, each beside the line it draws. */
const KEY = 'pages.requirements.board'

/** Across the whole width, each under its line. */
defineProps({ block: { type: Boolean, default: false } })
const model = defineModel({ type: String, required: true })
const { t } = useI18n()
</script>

<style scoped>
.pens {
  display: flex;
  flex-wrap: wrap;
  gap: var(--ot-s-2);
}

.pens.is-block {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
}

.pens.is-block > .pen {
  flex-direction: column;
  justify-content: center;
  padding: var(--ot-s-3) var(--ot-s-1) var(--ot-s-2);
}

.pen {
  display: inline-flex;
  align-items: center;
  gap: var(--ot-s-2);
  min-block-size: var(--ot-control);
  padding-inline: var(--ot-s-3);
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-sm);
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text-muted);
  cursor: pointer;
  transition:
    border-color var(--ot-d-fast) var(--ot-ease),
    background-color var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease);
}

.pen[aria-checked='true'] {
  border-color: var(--ink);
  background: color-mix(in oklab, var(--ink) 9%, var(--ot-surface));
  color: var(--ot-text);
}

.pen:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.pen__line {
  inline-size: var(--ot-s-6);
  border-block-start: 3px solid var(--ink);
}

.pen__line.is-with {
  border-block-start-style: dashed;
}

.pen__line.is-equals {
  border-block-start: 6px double var(--ink);
}

@media (hover: hover) and (pointer: fine) {
  .pen:hover {
    border-color: var(--ink);
  }
}
</style>
