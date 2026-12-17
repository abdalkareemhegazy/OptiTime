<template>
  <div class="ot-field" :class="[attrs.class, { 'is-invalid': error, 'is-large': large }]">
    <div v-if="label || $slots.aside" class="ot-field__top">
      <label class="ot-field__label" :for="fieldId">
        {{ label }}
        <span v-if="optional" class="ot-field__optional">{{ t('common.optional') }}</span>
      </label>
      <slot name="aside" />
    </div>

    <div class="ot-inset">
      <i v-if="icon" :class="icon" aria-hidden="true"></i>
      <component
        :is="rows ? 'textarea' : 'input'"
        :id="fieldId"
        ref="el"
        v-bind="own"
        class="ot-input"
        :type="boxType"
        :inputmode="type === 'number' ? (decimals ? 'decimal' : 'numeric') : own.inputmode"
        :rows="rows || undefined"
        :value="model"
        :dir="direction"
        :aria-invalid="error ? 'true' : undefined"
        :aria-describedby="error || hint ? `${fieldId}-say` : undefined"
        @input="write"
      />
      <button
        v-if="type === 'password'"
        class="ot-inset__btn"
        type="button"
        :aria-label="shown ? t('common.hidePassword') : t('common.showPassword')"
        :aria-pressed="shown"
        @click="shown = !shown"
      >
        <i :class="shown ? 'bi bi-eye-slash' : 'bi bi-eye'" aria-hidden="true"></i>
      </button>
      <slot name="end" />
    </div>

    <p v-if="error" :id="`${fieldId}-say`" class="ot-field__error" role="alert">
      <i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i>{{ error }}
    </p>
    <p v-else-if="hint" :id="`${fieldId}-say`" class="ot-field__help">{{ hint }}</p>
  </div>
</template>

<script setup>
import { computed, ref, useAttrs, useId } from 'vue'
import { useI18n } from 'vue-i18n'
import { keepNumber } from '@/lib/digits'

/**
 * A field to write in: its label above, the box, and under it the help or what
 * is wrong. Whatever else is said of it (autocomplete, placeholder, maxlength,
 * disabled, a blur) goes to the box itself. A password brings its own eye.
 */
defineOptions({ inheritAttrs: false })

const props = defineProps({
  label: { type: String, default: '' },
  id: { type: String, default: '' },
  type: { type: String, default: 'text' },
  icon: { type: String, default: '' },
  hint: { type: String, default: '' },
  error: { type: String, default: '' },
  /** Says beside the label that it may stay empty. */
  optional: { type: Boolean, default: false },
  /** Its value reads left to right in either language: an address, a code, a password. */
  ltr: { type: Boolean, default: false },
  /** Its value reads right to left in either language: a name or words in Arabic. */
  rtl: { type: Boolean, default: false },
  large: { type: Boolean, default: false },
  /** Digits after the point of a number that may have them. */
  decimals: { type: Number, default: 0 },
  /** A number that may be below zero. */
  signed: { type: Boolean, default: false },
  /** Lines of a longer text; 0 is a field of one line. */
  rows: { type: Number, default: 0 },
})

const model = defineModel({ type: String, default: '' })

const { t } = useI18n()
const attrs = useAttrs()
const newId = useId()
const el = ref(null)
const shown = ref(false)

const fieldId = computed(() => props.id || newId)
/** A written value reads in its own direction; an empty box follows the page, its example with it. */
const direction = computed(() => {
  if (model.value === '') return undefined
  if (props.ltr) return 'ltr'
  return props.rtl ? 'rtl' : undefined
})
const own = computed(() => ({ ...attrs, class: undefined }))

/**
 * A number is written in a box of text: a browser in Arabic would show the
 * digits of a number box in its own script, and the system writes them
 * «3», as it keeps them. Only a number goes in (keepNumber).
 */
const boxType = computed(() => {
  if (props.rows) return undefined
  if (props.type === 'number') return 'text'
  return props.type === 'password' && shown.value ? 'text' : props.type
})

function write(event) {
  const box = event.target
  model.value = props.type === 'number' ? keepNumber(box, props.decimals, props.signed) : box.value
}

defineExpose({ focus: () => el.value?.focus() })
</script>
