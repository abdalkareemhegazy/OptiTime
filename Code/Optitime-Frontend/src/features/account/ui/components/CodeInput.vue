<template>
  <div class="code" :class="{ 'is-invalid': error, 'is-disabled': disabled }">
    <label v-if="label" class="code__label" :for="`${inputId}-0`">{{ label }}</label>
    <div class="code__cells" dir="ltr" @paste.prevent="onPaste">
      <input
        v-for="(digit, index) in digits"
        :id="`${inputId}-${index}`"
        :key="index"
        :ref="(el) => (cells[index] = el)"
        class="code__cell"
        :class="{ 'is-filled': digit }"
        :value="digit"
        :disabled="disabled"
        :aria-label="`${label} ${index + 1}`"
        :aria-invalid="error ? 'true' : 'false'"
        :autocomplete="index === 0 ? 'one-time-code' : 'off'"
        inputmode="numeric"
        maxlength="1"
        type="text"
        @input="onInput(index, $event)"
        @keydown="onKeydown(index, $event)"
        @focus="$event.target.select()"
      />
    </div>
    <transition name="err">
      <p v-if="error" class="code__error" role="alert">
        <i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i>
        {{ error }}
      </p>
    </transition>
  </div>
</template>

<script setup>
import { computed, nextTick, onMounted, ref } from 'vue'

/**
 * Six boxes for a one-time code: typing moves on, backspace moves back, and
 * pasting the whole code (or letting the phone fill it in) fills every box.
 * Emits `complete` once all six are there.
 */
const props = defineProps({
  modelValue: { type: String, default: '' },
  length: { type: Number, default: 6 },
  label: { type: String, default: '' },
  inputId: { type: String, default: 'code' },
  error: { type: String, default: '' },
  disabled: { type: Boolean, default: false },
  autofocus: { type: Boolean, default: false },
})

const emit = defineEmits(['update:modelValue', 'complete'])

const cells = ref([])

const digits = computed(() =>
  Array.from({ length: props.length }, (_, index) => props.modelValue[index] ?? ''),
)

function commit(next) {
  const value = next.replace(/\D/g, '').slice(0, props.length)
  emit('update:modelValue', value)
  if (value.length === props.length) emit('complete', value)
  return value
}

function focusCell(index) {
  const cell = cells.value[Math.max(0, Math.min(props.length - 1, index))]
  cell?.focus()
}

function onInput(index, event) {
  const typed = String(event.target.value ?? '').replace(/\D/g, '')
  if (!typed) {
    event.target.value = digits.value[index]
    return
  }
  // A phone filling the code in lands every digit in the first box.
  if (typed.length > 1) {
    const value = commit(props.modelValue.slice(0, index) + typed)
    nextTick(() => focusCell(value.length))
    return
  }
  const chars = digits.value.slice()
  chars[index] = typed
  commit(chars.join(''))
  nextTick(() => focusCell(index + 1))
}

function onKeydown(index, event) {
  if (event.key === 'Backspace') {
    event.preventDefault()
    const chars = digits.value.slice()
    if (chars[index]) {
      chars[index] = ''
      commit(chars.join(''))
      return
    }
    chars[index - 1] = ''
    commit(chars.join(''))
    focusCell(index - 1)
    return
  }
  if (event.key === 'ArrowLeft') {
    event.preventDefault()
    focusCell(index - 1)
  }
  if (event.key === 'ArrowRight') {
    event.preventDefault()
    focusCell(index + 1)
  }
}

function onPaste(event) {
  const text = event.clipboardData?.getData('text') ?? ''
  const value = commit(text)
  nextTick(() => focusCell(value.length))
}

onMounted(() => {
  if (props.autofocus) focusCell(0)
})

defineExpose({ focus: () => focusCell(0) })
</script>

<style scoped>
.code {
  display: grid;
  gap: var(--ot-s-2);
}

.code__label {
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: var(--ot-text-muted);
}

.code__cells {
  display: grid;
  grid-template-columns: repeat(6, minmax(0, 1fr));
  gap: clamp(6px, 1.4vw, 10px);
}

.code__cell {
  width: 100%;
  min-width: 0;
  aspect-ratio: 5 / 6;
  border: 1.5px solid var(--ot-border);
  border-radius: var(--ot-r-sm);
  background: color-mix(in srgb, var(--ot-surface) 78%, transparent);
  backdrop-filter: blur(6px);
  color: var(--ot-text);
  font-size: clamp(20px, 3.4vw, 26px);
  font-weight: 800;
  text-align: center;
  font-variant-numeric: tabular-nums;
  caret-color: var(--ot-brand-500);
  box-shadow: var(--ot-shadow-sm);
  transition:
    border-color var(--ot-d-base) var(--ot-ease),
    box-shadow var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-out);
}

.code__cell:focus {
  outline: none;
  border-color: var(--ot-brand-500);
  box-shadow:
    0 0 0 4px color-mix(in srgb, var(--ot-brand-500) 18%, transparent),
    var(--ot-shadow-md);
  transform: translateY(-2px);
}

.code__cell.is-filled {
  border-color: color-mix(in srgb, var(--ot-brand-500) 55%, var(--ot-border));
  background: color-mix(in srgb, var(--ot-brand-500) 7%, var(--ot-surface));
}

.code.is-invalid .code__cell {
  border-color: color-mix(in srgb, var(--ot-danger) 60%, transparent);
  animation: code-shake 360ms var(--ot-ease-out);
}

.code.is-disabled .code__cell {
  opacity: 0.6;
}

.code__error {
  display: flex;
  align-items: center;
  gap: 6px;
  margin: 0;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-danger);
}

@keyframes code-shake {
  0%,
  100% {
    transform: translateX(0);
  }
  25% {
    transform: translateX(-4px);
  }
  75% {
    transform: translateX(4px);
  }
}

.err-enter-active,
.err-leave-active {
  transition:
    opacity var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-out);
}

.err-enter-from,
.err-leave-to {
  opacity: 0;
  transform: translateY(-4px);
}

@media (prefers-reduced-motion: reduce) {
  .code__cell,
  .code.is-invalid .code__cell {
    animation: none;
    transition: none;
  }
}
</style>
