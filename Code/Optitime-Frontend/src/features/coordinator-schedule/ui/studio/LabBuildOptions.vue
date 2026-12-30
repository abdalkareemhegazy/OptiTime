<template>
  <section class="bo" :aria-label="t(`${KEY}.title`)">
    <h4 class="bo__title">
      <i class="bi bi-bullseye" aria-hidden="true"></i>{{ t(`${KEY}.title`) }}
    </h4>
    <div class="bo__modes" role="radiogroup" :aria-label="t(`${KEY}.title`)">
      <button
        v-for="item in MODES"
        :key="item.value"
        type="button"
        role="radio"
        class="bo__mode"
        :class="{ 'is-on': mode === item.value }"
        :aria-checked="mode === item.value ? 'true' : 'false'"
        :disabled="disabled || (!pending && item.value !== 'all' && !counts[item.value])"
        @click="$emit('update:mode', item.value)"
      >
        <i :class="item.icon" aria-hidden="true"></i>
        <span class="bo__mode-text">
          <b>{{ t(`${KEY}.modes.${item.value}`) }}</b>
          <small>{{ countText(item.value) }}</small>
        </span>
      </button>
    </div>
    <p class="bo__hint">{{ t(`${KEY}.hints.${mode}`) }}</p>

    <label class="bo__relax" :for="relaxId">
      <span class="bo__relax-label">
        <i class="bi bi-sliders" aria-hidden="true"></i>{{ t(`${RELAX}.label`) }}
      </span>
      <span class="bo__select">
        <select
          :id="relaxId"
          :value="relax"
          :disabled="disabled"
          @change="$emit('update:relax', $event.target.value)"
        >
          <option value="">{{ t(`${RELAX}.none`) }}</option>
          <option v-for="rule in rules" :key="rule" :value="rule">
            {{ t(`${RELAX}.rules.${rule}`) }}
          </option>
        </select>
        <i class="bi bi-chevron-down" aria-hidden="true"></i>
      </span>
    </label>
    <p class="bo__hint" :class="{ 'is-relax': relax }">
      <i v-if="relax" :class="RULE_ICONS[relax]" aria-hidden="true"></i>
      {{ relax ? t(`${RELAX}.hint`) : t(`${RELAX}.noneHint`) }}
    </p>
  </section>
</template>

<script setup>
/**
 * What the next run builds (Phase 6, step 7): every lecture not locked, only
 * the lectures still missing from the week, or those and the ones caught in a
 * clash, the rest kept where it is; and, if a rule stands in the way, one
 * hard rule the run may let bend at a heavy price.
 */
import { useId } from 'vue'
import { useI18n } from 'vue-i18n'
import { countKey } from '@/lib/countKey'
import { RULE_ICONS } from '@/features/coordinator-schedule/lib/relaxRules'

const KEY = 'pages.timetableStudio.lab.build'
const RELAX = 'pages.timetableStudio.lab.relax'
const MODES = [
  { value: 'all', icon: 'bi bi-grid-3x3-gap' },
  { value: 'missing', icon: 'bi bi-inboxes' },
  { value: 'conflicts', icon: 'bi bi-bandaid' },
]

const props = defineProps({
  mode: { type: String, default: 'all' },
  relax: { type: String, default: '' },
  /** How many lectures each choice would place: { all, missing, conflicts } */
  counts: { type: Object, default: () => ({ all: 0, missing: 0, conflicts: 0 }) },
  /** The rules that may bend in the run's settings. */
  rules: { type: Array, default: () => [] },
  disabled: { type: Boolean, default: false },
  /** The sections still to place are being read: no count is known yet. */
  pending: { type: Boolean, default: false },
})

defineEmits(['update:mode', 'update:relax'])

const { t } = useI18n()
const relaxId = useId()

function countText(mode) {
  if (props.pending) return '…'
  const count = Number(props.counts?.[mode]) || 0
  return t(countKey(`${KEY}.counts.${mode}`, count, { zero: true }), { count })
}
</script>

<style scoped>
.bo {
  display: grid;
  gap: 8px;
  padding: 12px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
}

.bo__title {
  display: flex;
  align-items: center;
  gap: 6px;
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 700;
}

.bo__modes {
  display: grid;
  gap: 6px;
}

/* One row each: the panel is narrow, and the count reads best beside its name. */
.bo__mode {
  display: grid;
  grid-template-columns: auto minmax(0, 1fr);
  align-items: center;
  gap: 10px;
  min-width: 0;
  min-height: 44px;
  padding: 6px 12px;
  border: 1px solid var(--ot-border);
  border-radius: 12px;
  background: var(--ot-surface);
  font: inherit;
  text-align: start;
  color: var(--ot-text);
  cursor: pointer;
  transition:
    border-color var(--ot-d-fast) var(--ot-ease),
    background var(--ot-d-fast) var(--ot-ease);
}

.bo__mode > i {
  font-size: var(--ot-t-base);
  color: var(--ot-text-muted);
}

.bo__mode-text {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  justify-content: space-between;
  gap: 2px 8px;
  min-width: 0;
}

.bo__mode b {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  line-height: var(--ot-lh-tight);
}

.bo__mode small {
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.bo__mode:hover:not(:disabled) {
  border-color: color-mix(in srgb, var(--ot-brand-500) 45%, var(--ot-border));
}

.bo__mode.is-on {
  border-color: var(--ot-brand-500);
  background: color-mix(in srgb, var(--ot-brand-500) 8%, var(--ot-surface));
}

.bo__mode.is-on > i {
  color: var(--ot-brand-500);
}

.bo__mode:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}

.bo__mode:focus-visible,
.bo__select select:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.bo__hint {
  display: flex;
  align-items: flex-start;
  gap: 6px;
  margin: 0;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  line-height: var(--ot-lh-snug);
  color: var(--ot-text-muted);
}

.bo__hint.is-relax {
  padding: 6px 8px;
  border-radius: 10px;
  background: color-mix(in srgb, var(--ot-warning) 12%, var(--ot-surface));
  color: var(--ot-text);
}

.bo__hint.is-relax i {
  color: var(--ot-warning);
}

.bo__relax {
  display: grid;
  gap: 4px;
  margin-top: 4px;
}

.bo__relax-label {
  display: flex;
  align-items: center;
  gap: 6px;
  font-size: var(--ot-t-xs);
  font-weight: 600;
}

.bo__select {
  position: relative;
  display: block;
}

.bo__select select {
  width: 100%;
  min-height: 38px;
  padding-block: 0;
  padding-inline: 12px 32px;
  border: 1px solid var(--ot-border);
  border-radius: 10px;
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text);
  appearance: none;
}

.bo__select i {
  position: absolute;
  inset-inline-end: 12px;
  top: 50%;
  transform: translateY(-50%);
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
  pointer-events: none;
}
</style>
