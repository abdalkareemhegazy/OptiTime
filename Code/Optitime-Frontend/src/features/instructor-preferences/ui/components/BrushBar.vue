<template>
  <div class="bb">
    <div class="bb__brushes" role="radiogroup" :aria-label="t(`${KEY}.brush.label`)">
      <button
        v-for="state in BRUSHES"
        :key="state"
        type="button"
        class="bb__brush"
        role="radio"
        :class="[`is-${state}`, { 'is-on': brush === state }]"
        :aria-checked="brush === state ? 'true' : 'false'"
        :disabled="disabled"
        @click="$emit('update:brush', state)"
      >
        <i :class="ICONS[state]" aria-hidden="true"></i>
        {{ t(`${KEY}.brush.${state}`) }}
      </button>
    </div>

    <!-- Why the times about to be closed are closed -->
    <transition name="bb-why">
      <label v-if="brush === 'unavailable'" class="bb__why">
        <span class="bb__why-label">{{ t(`${KEY}.brush.reason`) }}</span>
        <span class="bb__select">
          <select
            :disabled="disabled"
            :value="reason.code ?? ''"
            @change="$emit('update:reason', { ...reason, code: $event.target.value || null })"
          >
            <option value="">{{ t(`${KEY}.reasons.none`) }}</option>
            <option v-for="code in reasons" :key="code" :value="code">
              {{ t(`${KEY}.reasons.${code}`) }}
            </option>
          </select>
          <i class="bi bi-chevron-down" aria-hidden="true"></i>
        </span>
      </label>
    </transition>

    <div class="bb__tools">
      <button type="button" class="bb__tool" :disabled="disabled" @click="$emit('close-rest')">
        <i class="bi bi-slash-square" aria-hidden="true"></i>
        {{ t(`${KEY}.actions.closeRest`) }}
      </button>
      <button type="button" class="bb__tool" :disabled="disabled" @click="$emit('clear')">
        <i class="bi bi-eraser" aria-hidden="true"></i>
        {{ t(`${KEY}.actions.clearAll`) }}
      </button>
    </div>
  </div>
</template>

<script setup>
/**
 * What a stroke on the week paints — preferred, open, closed — and, for a
 * closed time, why; with the two quick moves: close every step still open,
 * and clear the week.
 */
import { useI18n } from 'vue-i18n'
import { KEY } from '@/features/instructor-preferences/lib/availability'

const BRUSHES = ['preferred', 'open', 'unavailable']

const ICONS = {
  preferred: 'bi bi-star-fill',
  open: 'bi bi-circle',
  unavailable: 'bi bi-x-lg',
}

defineProps({
  brush: { type: String, default: 'preferred' },
  /** { code, text } */
  reason: { type: Object, default: () => ({ code: null, text: '' }) },
  reasons: { type: Array, default: () => [] },
  disabled: { type: Boolean, default: false },
})

defineEmits(['update:brush', 'update:reason', 'close-rest', 'clear'])

const { t } = useI18n()
</script>

<style scoped>
.bb {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 10px 14px;
}

.bb__brushes {
  display: inline-flex;
  padding: 3px;
  border: 1px solid var(--ot-border);
  border-radius: 12px;
  background: var(--ot-surface-3);
}

.bb__brush {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  height: 34px;
  padding: 0 12px;
  border: none;
  border-radius: 9px;
  background: transparent;
  color: var(--ot-text-muted);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  white-space: nowrap;
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease),
    box-shadow var(--ot-d-fast) var(--ot-ease);
}

.bb__brush.is-on {
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-xs);
}

.bb__brush.is-on.is-preferred {
  color: #047857;
}

.bb__brush.is-on.is-unavailable {
  color: #b91c1c;
}

.bb__brush.is-on.is-open {
  color: var(--ot-text);
}

.bb__brush:focus-visible,
.bb__tool:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.bb__why {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  min-width: 0;
}

.bb__why-label {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
  white-space: nowrap;
}

.bb__select {
  position: relative;
  display: inline-flex;
  align-items: center;
  min-width: 0;
}

.bb__select select {
  height: 36px;
  max-width: 230px;
  padding-inline: 12px 30px;
  border: 1px solid var(--ot-border-strong);
  border-radius: 10px;
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text);
  appearance: none;
  cursor: pointer;
}

.bb__select select:focus-visible {
  outline: none;
  border-color: #b91c1c;
}

.bb__select i {
  position: absolute;
  inset-inline-end: 11px;
  font-size: 10px;
  color: var(--ot-text-faint);
  pointer-events: none;
}

.bb__tools {
  display: inline-flex;
  flex-wrap: wrap;
  gap: 6px;
  margin-inline-start: auto;
}

.bb__tool {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  height: 34px;
  padding: 0 12px;
  border: 1px dashed var(--ot-border-strong);
  border-radius: 10px;
  background: var(--ot-surface);
  color: var(--ot-text-muted);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  white-space: nowrap;
  cursor: pointer;
}

.bb__tool:hover:not(:disabled) {
  color: var(--ot-text);
  border-color: var(--ot-text-faint);
}

.bb__tool:disabled,
.bb__brush:disabled {
  cursor: not-allowed;
  opacity: 0.55;
}

@media (max-width: 560px) {
  .bb__brushes {
    flex: 1 1 100%;
  }

  .bb__brush {
    flex: 1;
    justify-content: center;
    padding: 0 6px;
  }

  .bb__why {
    flex: 1 1 100%;
  }

  .bb__select,
  .bb__select select {
    flex: 1;
    max-width: none;
    width: 100%;
  }

  .bb__tools {
    margin-inline-start: 0;
  }
}

.bb-why-enter-active,
.bb-why-leave-active {
  transition: opacity var(--ot-d-fast) var(--ot-ease);
}

.bb-why-enter-from,
.bb-why-leave-to {
  opacity: 0;
}
</style>
