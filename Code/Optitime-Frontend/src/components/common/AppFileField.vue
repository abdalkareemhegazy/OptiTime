<template>
  <div class="ot-field" :class="{ 'is-invalid': error }">
    <span v-if="label" :id="`${fieldId}-label`" class="ot-field__label">
      {{ label }}
      <span v-if="optional" class="ot-field__optional">{{ t('common.optional') }}</span>
    </span>
    <label
      class="ot-file"
      :class="{ 'has-file': modelValue, 'is-over': over }"
      @dragenter.prevent="over = true"
      @dragover.prevent="over = true"
      @dragleave="over = false"
      @drop.prevent="drop"
    >
      <input
        :id="fieldId"
        class="ot-visually-hidden"
        type="file"
        :accept="accept"
        :aria-labelledby="label ? `${fieldId}-label` : undefined"
        :aria-invalid="error ? 'true' : undefined"
        :aria-describedby="error || hint ? `${fieldId}-say` : undefined"
        @change="choose($event.target.files)"
      />
      <i
        :class="modelValue ? 'bi bi-file-earmark-check' : 'bi bi-file-earmark-arrow-up'"
        aria-hidden="true"
      ></i>
      <span class="ot-file__words">
        <b>{{ modelValue ? modelValue.name : t(`${KEY}.choose`) }}</b>
        <small>{{ modelValue ? factLine([size, t(`${KEY}.change`)]) : t(`${KEY}.drop`) }}</small>
      </span>
    </label>
    <p v-if="error" :id="`${fieldId}-say`" class="ot-field__error" role="alert">
      <i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i>{{ error }}
    </p>
    <p v-else-if="hint" :id="`${fieldId}-say`" class="ot-field__help">{{ hint }}</p>
  </div>
</template>

<script setup>
import { computed, ref, useId } from 'vue'
import { useI18n } from 'vue-i18n'
import { factLine, number } from '@/lib/formats'

/**
 * A file to send, chosen or dropped: its name and size once chosen, and
 * another chosen in its place. What it may be is the form's to check; this
 * only says it.
 */
const KEY = 'common.fileField'
const MB = 1024 * 1024

const props = defineProps({
  /** @type {File | null} */
  modelValue: { type: Object, default: null },
  label: { type: String, default: '' },
  hint: { type: String, default: '' },
  error: { type: String, default: '' },
  optional: { type: Boolean, default: false },
  /** The extensions and types offered by the browser's chooser, as `accept` takes them. */
  accept: { type: String, default: '' },
})
const emit = defineEmits(['update:modelValue'])

const { t } = useI18n()
const fieldId = useId()
const over = ref(false)

const size = computed(() => {
  const bytes = props.modelValue?.size ?? 0
  return bytes >= MB / 10
    ? t(`${KEY}.mb`, { size: number(bytes / MB, 1) })
    : t(`${KEY}.kb`, { size: number(Math.max(1, Math.round(bytes / 1024))) })
})

function choose(files) {
  const [file] = files ?? []
  if (file) emit('update:modelValue', file)
}

function drop(event) {
  over.value = false
  choose(event.dataTransfer?.files)
}
</script>
