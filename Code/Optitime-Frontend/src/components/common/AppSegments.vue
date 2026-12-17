<template>
  <div ref="row" class="ot-seg" role="radiogroup" :aria-label="label">
    <span class="ot-seg__glide" aria-hidden="true"></span>
    <button
      v-for="option in options"
      :key="option.value"
      type="button"
      class="ot-seg__btn"
      role="radio"
      :aria-checked="model === option.value ? 'true' : 'false'"
      :aria-pressed="model === option.value ? 'true' : 'false'"
      :disabled="option.disabled"
      @click="model = option.value"
    >
      <i v-if="option.icon" :class="option.icon" aria-hidden="true"></i>
      {{ option.label }}
    </button>
  </div>
</template>

<script setup>
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useGlide } from '@/lib/motion/useGlide'

/** Two to five ways one thing can be, side by side; the chosen one's sheet glides to it. */
defineProps({
  label: { type: String, required: true },
  /** @type {Array<{ value: string, label: string, icon?: string, disabled?: boolean }>} */
  options: { type: Array, required: true },
})
const model = defineModel({ type: String, required: true })

const { locale } = useI18n()
const row = ref(null)
useGlide(row, '[aria-pressed="true"]', () => [model.value, locale.value])
</script>
