<template>
  <div class="field" :class="{ 'field--invalid': error, 'field--disabled': disabled }">
    <div class="field__frame" :class="{ 'is-active': isActive }">
      <div class="field__shell" :class="{ 'is-active': isActive, 'is-filled': hasValue }">
        <i :class="[icon, 'field__icon']" aria-hidden="true"></i>

        <div class="field__control">
          <label :for="inputId" class="field__label">{{ label }}</label>
          <input
            :id="inputId"
            class="field__input"
            :type="inputType"
            :value="modelValue"
            :placeholder="isActive ? placeholder : ''"
            :autocomplete="autocomplete"
            :disabled="disabled"
            :aria-invalid="error ? 'true' : 'false'"
            :aria-describedby="error ? `${inputId}-error` : undefined"
            :dir="inputDir || (inputType === 'email' ? 'ltr' : undefined)"
            :inputmode="inputMode || (inputType === 'email' ? 'email' : undefined)"
            :maxlength="maxLength || undefined"
            @input="$emit('update:modelValue', $event.target.value)"
            @focus="$emit('focus')"
            @blur="$emit('blur')"
          />
        </div>

        <button
          v-if="revealable"
          type="button"
          class="field__reveal"
          :disabled="disabled"
          :aria-label="revealed ? t('common.hidePassword') : t('common.showPassword')"
          @click="$emit('toggle-visibility')"
        >
          <i :class="revealed ? 'bi bi-eye-slash' : 'bi bi-eye'" aria-hidden="true"></i>
        </button>
      </div>
    </div>

    <transition name="err">
      <p v-if="error" :id="`${inputId}-error`" class="field__error" role="alert">
        <i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i>
        {{ error }}
      </p>
    </transition>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

const props = defineProps({
  inputId: { type: String, required: true },
  label: { type: String, required: true },
  modelValue: { type: String, default: '' },
  placeholder: { type: String, default: '' },
  autocomplete: { type: String, default: 'off' },
  inputType: { type: String, default: 'text' },
  icon: { type: String, required: true },
  error: { type: String, default: '' },
  focused: { type: Boolean, default: false },
  disabled: { type: Boolean, default: false },
  revealable: { type: Boolean, default: false },
  revealed: { type: Boolean, default: false },
  /** For codes and identifiers: a numeric keypad, left-to-right digits, a length cap. */
  inputMode: { type: String, default: '' },
  inputDir: { type: String, default: '' },
  maxLength: { type: Number, default: 0 },
})

defineEmits(['update:modelValue', 'focus', 'blur', 'toggle-visibility'])

const { t } = useI18n()

const hasValue = computed(() => Boolean(props.modelValue))
const isActive = computed(() => props.focused || hasValue.value)
</script>

<style scoped>
.field {
  position: relative;
}

/* ---- Animated gradient frame -------------------------------------------
   A conic gradient spinning inside a clipped 1.5px frame: on focus it
   reveals a moving border rather than a static one. */

.field__frame {
  position: relative;
  padding: 1.5px;
  border-radius: var(--ot-r-md);
  background: var(--ot-border);
  overflow: hidden;
  transition:
    background var(--ot-d-base) var(--ot-ease),
    box-shadow var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-out);
  box-shadow: var(--ot-shadow-sm);
}

.field__frame::before {
  content: '';
  position: absolute;
  inset: -150%;
  background: conic-gradient(
    from 0deg,
    var(--ot-brand-500),
    var(--ot-cyan),
    var(--ot-violet),
    var(--ot-pink),
    var(--ot-brand-500)
  );
  opacity: 0;
  transition: opacity var(--ot-d-base) var(--ot-ease);
  animation: frame-spin 5s linear infinite;
  will-change: transform;
}

@keyframes frame-spin {
  to {
    transform: rotate(360deg);
  }
}

.field__frame.is-active {
  box-shadow:
    var(--ot-shadow-md),
    0 0 0 4px rgba(109, 94, 252, 0.1);
  transform: translateY(-1px);
}

.field__frame.is-active::before {
  opacity: 1;
}

.field:hover .field__frame:not(.is-active) {
  box-shadow: var(--ot-shadow-md);
  transform: translateY(-1px);
}

.field--invalid .field__frame {
  background: var(--ot-danger);
  box-shadow:
    var(--ot-shadow-md),
    0 0 0 4px rgba(251, 113, 133, 0.12);
  animation: shake 420ms var(--ot-ease);
}

.field--invalid .field__frame::before {
  opacity: 0;
}

@keyframes shake {
  0%,
  100% {
    translate: 0 0;
  }
  20% {
    translate: -6px 0;
  }
  40% {
    translate: 5px 0;
  }
  60% {
    translate: -3px 0;
  }
  80% {
    translate: 2px 0;
  }
}

/* ---- Shell --------------------------------------------------------------- */

.field__shell {
  position: relative;
  z-index: 1;
  display: flex;
  align-items: center;
  gap: var(--ot-s-3);
  padding: 8px var(--ot-s-4);
  min-height: 58px;
  border-radius: calc(var(--ot-r-md) - 1.5px);
  background: var(--ot-surface);
  transition: background var(--ot-d-base) var(--ot-ease);
}

.field__icon {
  flex-shrink: 0;
  font-size: 16px;
  color: var(--ot-text-faint);
  transition:
    color var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-spring);
}

.field__shell.is-active .field__icon {
  color: var(--ot-brand-500);
  transform: scale(1.14);
}

.field--invalid .field__icon {
  color: var(--ot-danger);
}

/* ---- Floating label ------------------------------------------------------ */

.field__control {
  position: relative;
  flex: 1;
  min-width: 0;
  height: 42px;
}

.field__label {
  position: absolute;
  inset-inline-start: 0;
  top: 50%;
  transform: translateY(-50%);
  font-size: var(--ot-t-base);
  font-weight: 500;
  color: var(--ot-text-faint);
  pointer-events: none;
  transition:
    top var(--ot-d-base) var(--ot-ease-out),
    font-size var(--ot-d-base) var(--ot-ease-out),
    color var(--ot-d-base) var(--ot-ease),
    font-weight var(--ot-d-base) var(--ot-ease);
}

.field__shell.is-active .field__label {
  top: 7px;
  transform: translateY(0);
  font-size: var(--ot-t-xs);
  font-weight: 700;
  letter-spacing: 0.02em;
  color: var(--ot-brand-600);
}

.field--invalid .field__shell.is-active .field__label {
  color: var(--ot-danger);
}

.field__input {
  /* Fills the control so the whole shell is a tap target, with top padding
     reserving room for the floated label. */
  position: absolute;
  inset: 0;
  width: 100%;
  border: none;
  background: transparent;
  padding: 19px 0 0;
  font-size: var(--ot-t-base);
  font-weight: 600;
  color: var(--ot-text);
  outline: none;
  text-align: start;
  opacity: 0;
  transition: opacity var(--ot-d-fast) var(--ot-ease);
}

.field__shell.is-active .field__input {
  opacity: 1;
}

.field__input::placeholder {
  color: var(--ot-text-faint);
  font-weight: 500;
  opacity: 0.7;
}

.field__input:-webkit-autofill,
.field__input:-webkit-autofill:hover,
.field__input:-webkit-autofill:focus {
  -webkit-text-fill-color: var(--ot-text);
  -webkit-box-shadow: 0 0 0 1000px var(--ot-surface) inset;
  transition: background-color 5000s ease-in-out 0s;
}

/* ---- Reveal toggle -------------------------------------------------------- */

.field__reveal {
  flex-shrink: 0;
  display: grid;
  place-items: center;
  width: 36px;
  height: 36px;
  border: none;
  border-radius: var(--ot-r-xs);
  background: transparent;
  color: var(--ot-text-faint);
  cursor: pointer;
  transition:
    color var(--ot-d-fast) var(--ot-ease),
    background var(--ot-d-fast) var(--ot-ease);
}

.field__reveal:hover:not(:disabled) {
  color: var(--ot-brand-600);
  background: var(--ot-surface-3);
}

.field__reveal:disabled {
  cursor: not-allowed;
  opacity: 0.5;
}

.field__reveal:focus-visible {
  outline: 2px solid var(--ot-brand-500);
  outline-offset: 1px;
}

/* ---- Error ---------------------------------------------------------------- */

.field__error {
  display: flex;
  align-items: center;
  gap: 6px;
  margin: 7px 0 0;
  padding-inline-start: 4px;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: #b91c1c;
}

.err-enter-active,
.err-leave-active {
  transition:
    opacity var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-fast) var(--ot-ease-out);
}

.err-enter-from,
.err-leave-to {
  opacity: 0;
  transform: translateY(-4px);
}

.field--disabled {
  opacity: 0.6;
}

/* ---- Touch + short viewports ------------------------------------------------ */

@media (hover: none) {
  .field__reveal {
    width: 44px;
    height: 44px;
  }

  .field:hover .field__frame:not(.is-active) {
    transform: none;
    box-shadow: var(--ot-shadow-sm);
  }
}

@media (max-height: 700px) {
  .field__shell {
    min-height: 52px;
  }

  .field__control {
    height: 38px;
  }

  .field__input {
    padding-top: 17px;
  }
}

@media (prefers-reduced-motion: reduce) {
  .field--invalid .field__frame,
  .field__frame::before {
    animation: none;
  }
}
</style>
