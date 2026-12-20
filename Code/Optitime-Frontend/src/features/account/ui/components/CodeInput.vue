<template>
  <div class="ot-field" :class="{ 'is-invalid': error }">
    <div class="code" dir="ltr" :class="{ 'is-focused': focused, 'is-disabled': disabled }">
      <span
        v-for="(digit, index) in digits"
        :key="index"
        class="code__cell"
        :class="{ 'is-filled': digit, 'is-next': index === next }"
        aria-hidden="true"
        >{{ digit }}</span
      >
      <input
        :id="inputId"
        ref="el"
        class="code__input"
        type="text"
        inputmode="numeric"
        autocomplete="one-time-code"
        spellcheck="false"
        :value="model"
        :disabled="disabled"
        :aria-label="label"
        :aria-invalid="error ? 'true' : undefined"
        :aria-describedby="error ? `${inputId}-say` : undefined"
        @input="write"
        @focus="focused = true"
        @blur="focused = false"
        @select="toEnd"
      />
    </div>
    <p v-if="error" :id="`${inputId}-say`" class="ot-field__error code__error" role="alert">
      <i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i>{{ error }}
    </p>
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import { westernDigits } from '@/lib/digits'

/**
 * A one-time code in a row of boxes. The boxes are drawn; what is written in is
 * one field over them, so a phone can fill the code in from the message, a
 * paste lands whole and backspace works on every keyboard. Emits `complete`
 * once every box is full.
 */
const props = defineProps({
  length: { type: Number, default: 6 },
  /** What the code is, for whoever hears the page: the heading above says it to the rest. */
  label: { type: String, required: true },
  inputId: { type: String, default: 'code' },
  error: { type: String, default: '' },
  disabled: { type: Boolean, default: false },
  autofocus: { type: Boolean, default: false },
})

const emit = defineEmits(['complete'])
const model = defineModel({ type: String, default: '' })

const el = ref(null)
const focused = ref(false)

const digits = computed(() =>
  Array.from({ length: props.length }, (_, index) => model.value[index] ?? ''),
)
const next = computed(() => Math.min(model.value.length, props.length - 1))

function write(event) {
  const code = westernDigits(event.target.value).replace(/\D/g, '').slice(0, props.length)
  const full = code.length === props.length && code !== model.value
  model.value = code
  event.target.value = code
  if (full) emit('complete', code)
}

/** What is typed goes on from the last digit, wherever the boxes are touched. */
function toEnd() {
  const end = model.value.length
  if (el.value?.selectionStart !== end || el.value?.selectionEnd !== end) {
    el.value?.setSelectionRange(end, end)
  }
}

const focus = () => el.value?.focus()
onMounted(() => props.autofocus && focus())
defineExpose({ focus })
</script>

<style scoped>
.code {
  position: relative;
  display: grid;
  grid-auto-columns: minmax(0, 56px);
  grid-auto-flow: column;
  justify-content: center;
  gap: var(--ot-s-2);
}

.code__cell {
  display: grid;
  place-items: center;
  block-size: calc(var(--ot-control-lg) + var(--ot-s-2));
  border: 1px solid var(--ot-border-control);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
  font: 600 var(--ot-t-xl) / 1 var(--ot-font-en);
  font-variant-numeric: tabular-nums;
  color: var(--ot-text);
  transition:
    border-color var(--ot-d-fast) var(--ot-ease),
    background-color var(--ot-d-base) var(--ot-ease),
    box-shadow var(--ot-d-base) var(--ot-ease-out);
}

.code__cell.is-filled {
  border-color: var(--ot-brand-300);
  background: var(--ot-brand-50);
}

.is-focused .code__cell.is-next {
  border-color: var(--ot-brand-600);
  box-shadow: var(--ot-ring-field);
}

/* The caret, in the box the next digit goes to. */
.is-focused .code__cell.is-next:empty::after {
  content: '';
  inline-size: 2px;
  block-size: 1em;
  border-radius: var(--ot-r-pill);
  background: var(--ot-brand-600);
  animation: ot-blink 1.1s var(--ot-ease-in-out) infinite;
}

.code__input {
  position: absolute;
  inset: 0;
  inline-size: 100%;
  border: 0;
  background: transparent;
  color: transparent;
  caret-color: transparent;
  text-align: center;
  cursor: text;
}

.code__input:focus {
  outline: none;
}

.code__input::selection {
  background: transparent;
}

.is-disabled {
  opacity: 0.6;
}

.is-invalid .code {
  animation: ot-nudge 360ms var(--ot-ease-out);
}

.is-invalid .code__cell {
  border-color: var(--ot-danger);
  background: var(--ot-surface);
}

.code__error {
  justify-content: center;
}

@media (prefers-reduced-motion: reduce) {
  .is-invalid .code,
  .is-focused .code__cell.is-next:empty::after {
    animation: none;
  }
}
</style>
