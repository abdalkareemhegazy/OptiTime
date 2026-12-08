<template>
  <div class="inp" :class="{ 'is-disabled': disabled, 'is-invalid': invalid, 'has-icon': icon }">
    <i v-if="icon" :class="[icon, 'inp__icon']" aria-hidden="true"></i>
    <input
      :id="inputId"
      class="inp__field"
      :type="revealable && shown ? 'text' : type"
      :value="modelValue"
      :placeholder="placeholder"
      :autocomplete="autocomplete"
      :disabled="disabled"
      :aria-invalid="invalid ? 'true' : undefined"
      :aria-describedby="describedBy || undefined"
      :list="listId || undefined"
      :dir="type === 'email' ? 'ltr' : undefined"
      :inputmode="type === 'email' ? 'email' : undefined"
      spellcheck="false"
      @input="$emit('update:modelValue', $event.target.value)"
    />
    <button
      v-if="revealable"
      type="button"
      class="inp__reveal"
      :disabled="disabled"
      :aria-label="shown ? t('common.hidePassword') : t('common.showPassword')"
      @click="shown = !shown"
    >
      <transition name="eye" mode="out-in">
        <i :key="shown" :class="shown ? 'bi bi-eye-slash' : 'bi bi-eye'" aria-hidden="true"></i>
      </transition>
    </button>
    <span class="inp__line" aria-hidden="true"></span>
  </div>
</template>

<script setup>
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'

defineProps({
  inputId: { type: String, required: true },
  modelValue: { type: String, default: '' },
  type: { type: String, default: 'text' },
  placeholder: { type: String, default: '' },
  autocomplete: { type: String, default: 'off' },
  icon: { type: String, default: '' },
  disabled: { type: Boolean, default: false },
  invalid: { type: Boolean, default: false },
  revealable: { type: Boolean, default: false },
  describedBy: { type: String, default: '' },
  /** Id of a <datalist> to suggest values from; the field still accepts anything. */
  listId: { type: String, default: '' },
})

defineEmits(['update:modelValue'])

const { t } = useI18n()
const shown = ref(false)
</script>

<style scoped>
.inp {
  position: relative;
  display: flex;
  align-items: center;
  width: 100%;
  height: 44px;
  border-radius: 12px;
  background: var(--ot-surface);
  border: 1px solid var(--ot-border-strong);
  box-shadow: var(--ot-shadow-xs);
  overflow: hidden;
  transition:
    border-color var(--ot-d-base) var(--ot-ease),
    box-shadow var(--ot-d-base) var(--ot-ease);
}

.inp:hover:not(.is-disabled) {
  border-color: color-mix(in srgb, var(--ot-brand-500) 35%, var(--ot-border-strong));
}

.inp:focus-within {
  border-color: var(--ot-brand-500);
  box-shadow: 0 0 0 4px rgba(109, 94, 252, 0.12);
}

.inp.is-invalid {
  border-color: var(--ot-danger);
  box-shadow: 0 0 0 4px rgba(251, 113, 133, 0.12);
}

.inp.is-disabled {
  background: var(--ot-surface-2);
  opacity: 0.7;
}

.inp__icon {
  flex-shrink: 0;
  width: 42px;
  text-align: center;
  font-size: 15px;
  color: var(--ot-text-faint);
  transition:
    color var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-spring);
}

.inp:focus-within .inp__icon {
  color: var(--ot-brand-500);
  transform: scale(1.12);
}

.inp__field {
  flex: 1;
  min-width: 0;
  height: 100%;
  padding: 0 14px;
  border: none;
  background: transparent;
  font: inherit;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text);
  outline: none;
  text-align: start;
}

.inp.has-icon .inp__field {
  padding-inline-start: 0;
}

.inp__field::placeholder {
  color: var(--ot-text-faint);
  font-weight: 500;
}

.inp__field:disabled {
  cursor: not-allowed;
}

.inp__field:-webkit-autofill,
.inp__field:-webkit-autofill:hover,
.inp__field:-webkit-autofill:focus {
  -webkit-text-fill-color: var(--ot-text);
  -webkit-box-shadow: 0 0 0 1000px var(--ot-surface) inset;
  transition: background-color 5000s ease-in-out 0s;
}

/* A gradient line draws across the bottom edge on focus. */
.inp__line {
  position: absolute;
  inset-inline: 0;
  bottom: 0;
  height: 2px;
  background: linear-gradient(90deg, var(--ot-brand-500), var(--ot-violet), var(--ot-cyan));
  transform: scaleX(0);
  transform-origin: left center;
  transition: transform var(--ot-d-slow) var(--ot-ease-out);
  pointer-events: none;
}

html[dir='rtl'] .inp__line {
  transform-origin: right center;
}

.inp:focus-within .inp__line {
  transform: scaleX(1);
}

.inp.is-invalid .inp__line {
  background: var(--ot-danger);
}

.inp__reveal {
  flex-shrink: 0;
  display: grid;
  place-items: center;
  width: 40px;
  height: 100%;
  border: none;
  background: transparent;
  color: var(--ot-text-faint);
  cursor: pointer;
  transition: color var(--ot-d-fast) var(--ot-ease);
}

.inp__reveal:hover:not(:disabled) {
  color: var(--ot-brand-600);
}

.inp__reveal:focus-visible {
  outline: none;
  color: var(--ot-brand-600);
  background: var(--ot-surface-3);
}

.eye-enter-active,
.eye-leave-active {
  transition:
    opacity var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-fast) var(--ot-ease-out);
}

.eye-enter-from,
.eye-leave-to {
  opacity: 0;
  transform: scale(0.6);
}

@media (hover: none) {
  .inp {
    height: 48px;
  }

  /* 16px stops iOS from zooming into the field on focus. */
  .inp__field {
    font-size: 16px;
  }
}
</style>
