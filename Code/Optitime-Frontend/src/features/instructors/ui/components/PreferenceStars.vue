<template>
  <!-- Read only: what the teacher said, in stars and in words. -->
  <span
    v-if="readOnly"
    class="ps is-read"
    role="img"
    :aria-label="t(`${KEY}.preference.aria`, { value: modelValue, label: levelLabel(modelValue) })"
    :title="levelLabel(modelValue)"
  >
    <i
      v-for="level in PREFERENCE_LEVELS"
      :key="level"
      class="bi ps__star"
      :class="level <= modelValue ? 'bi-star-fill is-on' : 'bi-star'"
      aria-hidden="true"
    ></i>
    <span v-if="showLabel" class="ps__label">{{ levelLabel(modelValue) }}</span>
  </span>

  <span
    v-else
    ref="groupEl"
    class="ps"
    role="radiogroup"
    :aria-label="label"
    @keydown="onKey"
    @mouseleave="hover = 0"
  >
    <button
      v-for="level in PREFERENCE_LEVELS"
      :key="level"
      type="button"
      class="ps__btn"
      role="radio"
      :class="{ 'is-on': level <= shown }"
      :aria-checked="level === modelValue ? 'true' : 'false'"
      :aria-label="levelLabel(level)"
      :disabled="disabled"
      :tabindex="level === (modelValue || PREFERENCE_DEFAULT) ? 0 : -1"
      :title="levelLabel(level)"
      @click="choose(level)"
      @mouseenter="hover = level"
    >
      <i class="bi" :class="level <= shown ? 'bi-star-fill' : 'bi-star'" aria-hidden="true"></i>
    </button>
    <!-- Every level's words share one cell, so the widest sets its width and
         the stars never move while the pointer passes over them. -->
    <span v-if="showLabel" class="ps__label ps__label--steady" aria-hidden="true">
      <span
        v-for="level in PREFERENCE_LEVELS"
        :key="level"
        class="ps__words"
        :class="{ 'is-shown': level === shown }"
        >{{ levelLabel(level) }}</span
      >
    </span>
  </span>
</template>

<script setup>
/**
 * How much a teacher would like to teach a course, from 1 (rather not) to 5
 * (first choice): stars they set on their own page, and read elsewhere. A
 * radio group to the keyboard and to screen readers, each star named.
 */
import { computed, nextTick, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  KEY,
  PREFERENCE_DEFAULT,
  PREFERENCE_LEVELS,
} from '@/features/instructors/lib/teachingProfile'

const props = defineProps({
  modelValue: { type: Number, default: PREFERENCE_DEFAULT },
  readOnly: { type: Boolean, default: false },
  disabled: { type: Boolean, default: false },
  /** The group's name, e.g. the course it is for. */
  label: { type: String, default: '' },
  showLabel: { type: Boolean, default: true },
})

const emit = defineEmits(['update:modelValue'])

const { t } = useI18n()
const hover = ref(0)
const groupEl = ref(null)

const shown = computed(() => hover.value || props.modelValue || PREFERENCE_DEFAULT)

function levelLabel(level) {
  return t(`${KEY}.preference.levels.${level || PREFERENCE_DEFAULT}`)
}

function choose(level) {
  if (props.disabled) return
  emit('update:modelValue', level)
}

/** Arrow keys move along the stars the way they read; Home and End go to either end. */
async function onKey(event) {
  if (props.disabled) return
  const rtl = getComputedStyle(groupEl.value).direction === 'rtl'
  const forward = rtl ? 'ArrowLeft' : 'ArrowRight'
  const back = rtl ? 'ArrowRight' : 'ArrowLeft'
  const now = props.modelValue || PREFERENCE_DEFAULT
  let next = null
  if (event.key === forward || event.key === 'ArrowUp') next = Math.min(5, now + 1)
  else if (event.key === back || event.key === 'ArrowDown') next = Math.max(1, now - 1)
  else if (event.key === 'Home') next = 1
  else if (event.key === 'End') next = 5
  if (next === null) return
  event.preventDefault()
  hover.value = 0
  emit('update:modelValue', next)
  await nextTick()
  groupEl.value?.querySelectorAll('.ps__btn')[next - 1]?.focus()
}
</script>

<style scoped>
.ps {
  display: inline-flex;
  align-items: center;
  gap: 2px;
  min-width: 0;
}

.ps__star {
  font-size: 12px;
  color: var(--ot-border-strong);
}

.ps__star.is-on {
  color: #f59e0b;
}

.ps__btn {
  display: grid;
  place-items: center;
  width: 30px;
  height: 30px;
  padding: 0;
  border: none;
  border-radius: 8px;
  background: transparent;
  color: var(--ot-border-strong);
  font-size: 16px;
  cursor: pointer;
  transition:
    color var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-fast) var(--ot-ease-spring);
}

.ps__btn.is-on {
  color: #f59e0b;
}

.ps__btn:hover:not(:disabled) {
  transform: scale(1.18);
}

.ps__btn:active:not(:disabled) {
  transform: scale(0.92);
}

.ps__btn:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.ps__btn:disabled {
  cursor: not-allowed;
  opacity: 0.55;
}

.ps__label {
  margin-inline-start: 6px;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: #b45309;
  white-space: nowrap;
}

.ps__label--steady {
  display: inline-grid;
}

.ps__words {
  grid-area: 1 / 1;
  visibility: hidden;
}

.ps__words.is-shown {
  visibility: visible;
}

.ps.is-read .ps__label {
  margin-inline-start: 5px;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

@media (prefers-reduced-motion: reduce) {
  .ps__btn {
    transition: none;
  }

  .ps__btn:hover:not(:disabled),
  .ps__btn:active:not(:disabled) {
    transform: none;
  }
}
</style>
