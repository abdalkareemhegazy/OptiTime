<template>
  <div class="ot-form__grid">
    <AppTextField
      :error="editor.errors.min_hours"
      inputmode="numeric"
      :label="t('pages.teachingProfile.fields.minHours')"
      ltr
      :maxlength="2"
      :model-value="String(editor.draft.min_hours)"
      @update:model-value="editor.setField('min_hours', $event)"
    />
    <AppTextField
      :error="editor.errors.max_hours"
      inputmode="numeric"
      :label="t('pages.teachingProfile.fields.maxHours')"
      ltr
      :maxlength="2"
      :model-value="String(editor.draft.max_hours)"
      @update:model-value="editor.setField('max_hours', $event)"
    />
  </div>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import AppTextField from '@/components/common/AppTextField.vue'

/** The fewest and the most hours a week the teacher was agreed to teach. */
defineProps({ editor: { type: Object, required: true } })
const { t } = useI18n()
</script>
