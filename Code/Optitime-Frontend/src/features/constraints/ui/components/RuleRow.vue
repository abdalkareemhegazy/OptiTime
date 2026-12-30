<template>
  <li class="rule" :class="{ 'is-off': !state.enabled }">
    <span class="rule__icon" :class="`rule__icon--${kind}`" aria-hidden="true">
      <i :class="icon"></i>
    </span>

    <div class="rule__text">
      <p class="rule__name">
        {{ t(`${KEY}.rules.${kind}.${rule.key}.name`) }}
        <span v-if="!state.stored" class="rule__tag">{{ t(`${KEY}.rules.onDefault`) }}</span>
      </p>
      <p class="rule__what">{{ t(`${KEY}.rules.${kind}.${rule.key}.what`) }}</p>
      <p v-if="rule.limit" class="rule__limit">
        <i class="bi bi-arrow-up-right" aria-hidden="true"></i>
        {{ t(`${KEY}.rules.limitHint.${rule.limit}`) }}
      </p>
    </div>

    <div class="rule__controls">
      <div v-if="kind === 'soft' && state.enabled" class="weight">
        <button
          type="button"
          class="weight__btn"
          :disabled="disabled || state.weight <= WEIGHT_MIN"
          :aria-label="t(`${KEY}.rules.weightDown`)"
          @click="$emit('weight', Math.max(WEIGHT_MIN, Number(state.weight) - 1))"
        >
          <i class="bi bi-dash" aria-hidden="true"></i>
        </button>
        <span class="weight__value" :title="t(`${KEY}.rules.weight`)">
          <b>{{ state.weight }}</b>
          <small>{{ t(`${KEY}.rules.weight`) }}</small>
        </span>
        <button
          type="button"
          class="weight__btn"
          :disabled="disabled || state.weight >= WEIGHT_MAX"
          :aria-label="t(`${KEY}.rules.weightUp`)"
          @click="$emit('weight', Math.min(WEIGHT_MAX, Number(state.weight) + 1))"
        >
          <i class="bi bi-plus" aria-hidden="true"></i>
        </button>
      </div>

      <button
        type="button"
        class="sw"
        :class="{ 'is-on': state.enabled }"
        role="switch"
        :aria-checked="state.enabled ? 'true' : 'false'"
        :aria-label="t(`${KEY}.rules.${kind}.${rule.key}.name`)"
        :disabled="disabled"
        @click="$emit('toggle')"
      >
        <span class="sw__track" aria-hidden="true"><span class="sw__thumb"></span></span>
      </button>
    </div>
  </li>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { WEIGHT_MAX, WEIGHT_MIN } from '@/features/constraints/lib/constraintCatalogue'

const KEY = 'pages.constraintsManagement'

const ICONS = {
  working_hours: 'bi bi-clock',
  no_instructor_overlap: 'bi bi-person-x',
  no_section_overlap: 'bi bi-people',
  instructor_availability: 'bi bi-calendar-heart',
  no_room_overlap: 'bi bi-door-closed',
  room_status_available: 'bi bi-slash-circle',
  room_capacity: 'bi bi-arrows-angle-expand',
  lab_for_lab: 'bi bi-pc-display-horizontal',
  max_daily_lectures: 'bi bi-speedometer2',
  capacity_threshold: 'bi bi-percent',
  instructor_preferences: 'bi bi-hand-thumbs-up',
  student_gaps: 'bi bi-hourglass-split',
  avoid_back_to_back: 'bi bi-arrow-left-right',
  morning_preference: 'bi bi-sunrise',
  load_balance: 'bi bi-distribute-vertical',
  department_proximity: 'bi bi-diagram-3',
}

const props = defineProps({
  rule: { type: Object, required: true },
  state: { type: Object, required: true },
  /** 'hard' rules are walls; 'soft' rules are preferences with a weight. */
  kind: { type: String, default: 'hard' },
  disabled: { type: Boolean, default: false },
})

defineEmits(['toggle', 'weight'])

const { t } = useI18n()

const icon = computed(() => ICONS[props.rule.key] ?? 'bi bi-sliders')
</script>

<style scoped>
/* Rows share one anatomy and are separated by hairlines, not boxed one by one. */
.rule {
  display: flex;
  align-items: flex-start;
  gap: 12px;
  padding: 13px 0;
  border-top: 1px solid var(--ot-border-soft);
}

.rule:first-child {
  border-top: none;
}

.rule.is-off .rule__text {
  opacity: 0.66;
}

.rule__icon {
  flex: none;
  display: grid;
  place-items: center;
  width: 32px;
  height: 32px;
  border-radius: 10px;
  font-size: 13px;
}

.rule__icon--hard {
  background: color-mix(in srgb, #0284c7 12%, transparent);
  color: #075985;
}

.rule__icon--soft {
  background: color-mix(in srgb, #7c3aed 12%, transparent);
  color: #6d28d9;
}

.rule__text {
  flex: 1;
  min-width: 0;
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 2px;
}

.rule__name {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 7px;
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text);
}

.rule__tag {
  padding: 1px 7px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, var(--ot-amber) 16%, transparent);
  color: #92400e;
  font-size: var(--ot-t-2xs);
  font-weight: 600;
}

.rule__what {
  margin: 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
  line-height: var(--ot-lh-snug);
}

.rule__limit {
  display: flex;
  align-items: center;
  gap: 5px;
  margin: 2px 0 0;
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: var(--ot-text-faint);
}

.rule__controls {
  flex: none;
  display: flex;
  align-items: center;
  gap: 10px;
}

/* ---- Weight ------------------------------------------------------------------- */

.weight {
  display: inline-flex;
  align-items: center;
  gap: 2px;
  padding: 2px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-2);
}

.weight__btn {
  display: grid;
  place-items: center;
  width: 24px;
  height: 24px;
  border: none;
  border-radius: 50%;
  background: transparent;
  color: var(--ot-text-muted);
  font-size: 11px;
  cursor: pointer;
}

.weight__btn:hover:not(:disabled) {
  background: var(--ot-surface);
  color: var(--ot-text);
}

.weight__btn:disabled {
  opacity: 0.4;
  cursor: not-allowed;
}

.weight__btn:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.weight__value {
  display: grid;
  justify-items: center;
  min-width: 34px;
  line-height: 1.1;
}

.weight__value b {
  font-size: var(--ot-t-sm);
  font-weight: 700;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.weight__value small {
  font-size: var(--ot-t-2xs);
  color: var(--ot-text-faint);
}

/* ---- Switch -------------------------------------------------------------------- */

.sw {
  flex: none;
  display: inline-flex;
  align-items: center;
  padding: 0;
  border: none;
  background: none;
  cursor: pointer;
}

.sw:disabled {
  cursor: not-allowed;
  opacity: 0.55;
}

.sw__track {
  position: relative;
  width: 40px;
  height: 22px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  transition: background var(--ot-d-fast) var(--ot-ease);
}

.sw.is-on .sw__track {
  background: var(--ot-emerald);
}

.sw__thumb {
  position: absolute;
  inset-block-start: 3px;
  inset-inline-start: 3px;
  width: 16px;
  height: 16px;
  border-radius: 50%;
  background: #fff;
  box-shadow: 0 1px 3px rgba(15, 23, 42, 0.3);
  transition: transform var(--ot-d-base) var(--ot-ease-spring);
}

.sw.is-on .sw__thumb {
  transform: translateX(18px);
}

html[dir='rtl'] .sw.is-on .sw__thumb {
  transform: translateX(-18px);
}

.sw:focus-visible {
  outline: none;
}

.sw:focus-visible .sw__track {
  box-shadow: var(--ot-ring);
}

@media (max-width: 480px) {
  .rule {
    flex-wrap: wrap;
  }

  .rule__controls {
    margin-inline-start: 44px;
  }
}

@media (prefers-reduced-motion: reduce) {
  .sw__thumb,
  .sw__track {
    transition: none;
  }
}
</style>
