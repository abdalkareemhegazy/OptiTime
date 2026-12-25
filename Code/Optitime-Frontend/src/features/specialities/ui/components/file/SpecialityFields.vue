<template>
  <div class="ot-form__grid">
    <AppTextField
      :error="errors.code"
      :hint="t(`${KEY}.codeHint`)"
      icon="bi bi-upc-scan"
      :label="t('pages.specialities.facts.code')"
      ltr
      :maxlength="MAX_CODE"
      :model-value="draft.code"
      @update:model-value="emit('set', 'code', $event)"
    />
    <AppTextField
      v-for="name in NAMES"
      :key="name.field"
      :error="errors[name.field]"
      :label="t(`pages.specialities.facts.${name.label}`)"
      :ltr="name.ltr"
      :maxlength="MAX_NAME"
      :model-value="draft[name.field]"
      @update:model-value="emit('set', name.field, $event)"
    />
  </div>
  <label v-if="switchable" class="ot-switch">
    <AppToggleSwitch
      :model-value="draft.is_active"
      @update:model-value="emit('set', 'is_active', $event)"
    />
    <span>
      <b>{{ t(`${KEY}.offered`) }}</b>
      <small>{{ t(`${KEY}.offeredHint`) }}</small>
    </span>
  </label>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import AppTextField from '@/components/common/AppTextField.vue'
import AppToggleSwitch from '@/components/common/AppToggleSwitch.vue'
import { MAX_CODE, MAX_NAME } from '@/features/specialities/lib/specialityRules'

/**
 * What a speciality is written as: its code, its name in each language, and
 * whether new teachers may be filed under it. The speciality's own file and
 * a teacher's file, where one that is missing is added in place, both write it here.
 */
const KEY = 'pages.specialities.file'
const NAMES = [
  { field: 'name_ar', label: 'nameAr', ltr: false },
  { field: 'name_en', label: 'nameEn', ltr: true },
]

defineProps({
  draft: { type: Object, required: true },
  /** Each field's mistake in words. */
  errors: { type: Object, default: () => ({}) },
  /** Whether it may be switched off here: not one added for a teacher. */
  switchable: { type: Boolean, default: true },
})
const emit = defineEmits(['set'])

const { t } = useI18n()
</script>
