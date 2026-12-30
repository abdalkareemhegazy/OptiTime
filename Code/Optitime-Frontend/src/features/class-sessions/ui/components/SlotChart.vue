<template>
  <figure class="slc">
    <figcaption class="slc__head">
      <span class="slc__title">
        <i class="bi bi-bar-chart-line" aria-hidden="true"></i>{{ t(`${KEY}.day.slots.title`) }}
      </span>
      <button v-if="selected" type="button" class="slc__clear" @click="$emit('pick', '')">
        <bdi dir="ltr">{{ selected }}</bdi>
        <i class="bi bi-x-lg" aria-hidden="true"></i>
        <span class="ot-visually-hidden">{{ t(`${KEY}.day.slots.clear`) }}</span>
      </button>
      <span v-else class="slc__hint">{{ t(`${KEY}.day.slots.hint`) }}</span>
    </figcaption>

    <div class="slc__plot" role="group" :aria-label="t(`${KEY}.day.slots.title`)">
      <button
        v-for="slot in slots"
        :key="slot.start"
        type="button"
        class="slc__bar"
        :class="{
          'is-on': selected === slot.start,
          'is-dim': selected && selected !== slot.start,
          'is-max': slot.count === max,
        }"
        :aria-label="
          t(`${KEY}.day.slots.bar`, { time: slot.start, count: number(slot.count, locale) })
        "
        :aria-pressed="selected === slot.start ? 'true' : 'false'"
        @click="$emit('pick', selected === slot.start ? '' : slot.start)"
      >
        <span class="slc__n">{{ number(slot.count, locale) }}</span>
        <span class="slc__col" aria-hidden="true">
          <span class="slc__fill" :style="{ blockSize: `${height(slot.count)}%` }"></span>
        </span>
        <span class="slc__t" dir="ltr">{{ slot.start }}</span>
      </button>
    </div>
  </figure>
</template>

<script setup>
/**
 * When a day's lectures start, as a bar for each starting time: how many
 * start then (the busiest and the chosen show their number, the rest on
 * hover). A bar narrows the table to its time; again, or the chip, shows
 * the whole day.
 */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { KEY } from '@/features/class-sessions/lib/sittings'
import { numberFormat } from '@/lib/formats'

const props = defineProps({
  /** `[{ start, count }]`, in time order. */
  slots: { type: Array, default: () => [] },
  selected: { type: String, default: '' },
})

defineEmits(['pick'])
const { t, locale } = useI18n()

const max = computed(() => Math.max(0, ...props.slots.map((slot) => slot.count)))

function height(count) {
  if (!max.value || !count) return 0
  return Math.max(6, (count / max.value) * 100)
}

function number(value, lang) {
  return numberFormat(lang).format(Number(value) || 0)
}
</script>

<style scoped>
.slc {
  display: grid;
  gap: 10px;
  margin: 0;
  padding: 12px 14px 10px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-lg);
  background: linear-gradient(180deg, var(--ot-surface-2), var(--ot-surface));
}

.slc__head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 6px 12px;
}

.slc__title {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  font-size: var(--ot-t-sm);
  font-weight: 700;
  color: var(--ot-text);
}

.slc__title i {
  color: #6366f1;
}

.slc__hint {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
}

.slc__clear {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 3px 10px;
  border: none;
  border-radius: var(--ot-r-pill);
  background: #4f46e5;
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: #fff;
  cursor: pointer;
}

.slc__clear:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.slc__plot {
  display: flex;
  align-items: stretch;
  gap: 4px;
  overflow-x: auto;
  padding-bottom: 2px;
  scrollbar-width: thin;
}

.slc__bar {
  display: grid;
  flex: 1 0 38px;
  grid-template-rows: auto 76px auto;
  justify-items: center;
  gap: 4px;
  padding: 0;
  border: none;
  background: none;
  font: inherit;
  color: inherit;
  cursor: pointer;
}

.slc__bar:focus-visible {
  outline: none;
}

.slc__bar:focus-visible .slc__col {
  box-shadow: var(--ot-ring);
}

.slc__n {
  font-size: var(--ot-t-2xs);
  font-weight: 700;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
  opacity: 0;
  transition: opacity var(--ot-d-fast) var(--ot-ease);
}

.slc__bar:hover .slc__n,
.slc__bar:focus-visible .slc__n,
.slc__bar.is-on .slc__n,
.slc__bar.is-max:not(.is-dim) .slc__n {
  opacity: 1;
}

.slc__col {
  position: relative;
  display: flex;
  align-items: flex-end;
  width: min(100%, 30px);
  border-radius: 6px;
  border-bottom: 1px solid var(--ot-border);
}

.slc__fill {
  display: block;
  width: 100%;
  border-radius: 4px 4px 0 0;
  background: #a5b4fc;
  transition:
    block-size var(--ot-d-base) var(--ot-ease),
    background var(--ot-d-fast) var(--ot-ease);
}

.slc__bar:hover .slc__fill {
  background: #818cf8;
}

.slc__bar.is-on .slc__fill {
  background: #4f46e5;
}

.slc__bar.is-dim .slc__fill {
  background: color-mix(in srgb, #a5b4fc 45%, var(--ot-surface-2));
}

.slc__t {
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: var(--ot-text-muted);
  font-variant-numeric: tabular-nums;
}

.slc__bar.is-on .slc__t {
  font-weight: 700;
  color: #4338ca;
}

.ot-visually-hidden {
  position: absolute;
  width: 1px;
  height: 1px;
  overflow: hidden;
  clip: rect(0 0 0 0);
  white-space: nowrap;
}

@media (prefers-reduced-motion: reduce) {
  .slc__fill,
  .slc__n {
    transition: none;
  }
}
</style>
