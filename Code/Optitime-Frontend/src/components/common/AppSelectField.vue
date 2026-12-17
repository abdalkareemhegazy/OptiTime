<template>
  <div class="ot-field" :class="[attrs.class, { 'is-invalid': error }]">
    <div v-if="label" class="ot-field__top">
      <label class="ot-field__label" :for="fieldId">
        {{ label }}
        <span v-if="optional" class="ot-field__optional">{{ t('common.optional') }}</span>
      </label>
    </div>

    <div class="ot-inset">
      <i v-if="icon" :class="icon" aria-hidden="true"></i>
      <select
        :id="fieldId"
        v-bind="own"
        v-model="model"
        class="ot-input"
        :aria-invalid="error ? 'true' : undefined"
        :aria-describedby="error || hint ? `${fieldId}-say` : undefined"
      >
        <slot />
      </select>
    </div>

    <p v-if="error" :id="`${fieldId}-say`" class="ot-field__error" role="alert">
      <i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i>{{ error }}
    </p>
    <p v-else-if="hint" :id="`${fieldId}-say`" class="ot-field__help">{{ hint }}</p>
  </div>
</template>

<script setup>
import { computed, useAttrs, useId } from 'vue'
import { useI18n } from 'vue-i18n'

/**
 * A field to choose in: its label above, the list (the system's own menu opens
 * it), and under it the help or what is wrong. The options are its slot;
 * whatever else is said of it goes to the list itself.
 */
defineOptions({ inheritAttrs: false })

const props = defineProps({
  label: { type: String, default: '' },
  id: { type: String, default: '' },
  icon: { type: String, default: '' },
  hint: { type: String, default: '' },
  error: { type: String, default: '' },
  optional: { type: Boolean, default: false },
})

const model = defineModel({ type: [String, Number], default: '' })

const { t } = useI18n()
const attrs = useAttrs()
const newId = useId()

const fieldId = computed(() => props.id || newId)
const own = computed(() => ({ ...attrs, class: undefined }))
</script>
