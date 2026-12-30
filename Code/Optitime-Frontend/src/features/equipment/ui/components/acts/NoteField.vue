<template>
  <AppTextField
    v-model="model"
    :label="label || t('pages.equipment.acts.note')"
    :maxlength="most"
    optional
  />
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import AppTextField from '@/components/common/AppTextField.vue'

/** A line of why, or of anything worth keeping with what is done. */
defineProps({
  label: { type: String, default: '' },
  most: { type: Number, default: 300 },
})
const model = defineModel({ type: String, required: true })
const { t } = useI18n()
</script>
