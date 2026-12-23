<template>
  <div class="ot-form">
    <p v-if="editor.programs" class="ot-note">
      <i class="bi bi-info-circle" aria-hidden="true"></i>
      {{ counted(`${KEY}.inUse`, editor.programs) }}
    </p>
    <section class="ot-form__group">
      <header class="ot-form__head">
        <h3 class="ot-form__title">{{ t(`${KEY}.groups.card`) }}</h3>
        <p v-if="editor.mode === 'create'" class="ot-form__hint">{{ t(`${KEY}.startsFrom`) }}</p>
      </header>
      <div class="ot-form__grid">
        <AppTextField
          v-for="field in NAMES"
          :key="field.name"
          :error="editor.errors[field.name]"
          :label="t(`${KEY}.${field.label}`)"
          :ltr="field.ltr"
          :maxlength="MAX_NAME"
          :model-value="editor.draft[field.name]"
          @update:model-value="editor.setField(field.name, $event)"
        />
        <AppTextField
          :decimals="2"
          :error="editor.errors.max_points"
          :hint="t(`${KEY}.maxPointsHint`)"
          icon="bi bi-graph-up-arrow"
          :label="t(`${KEY}.maxPoints`)"
          ltr
          :maxlength="4"
          :model-value="String(editor.draft.max_points)"
          type="number"
          @update:model-value="editor.setField('max_points', $event)"
        />
      </div>
    </section>
  </div>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import AppTextField from '@/components/common/AppTextField.vue'
import { MAX_NAME } from '@/features/grading/lib/schemeRules'
import { useCounted } from '@/lib/useCounted'

/** What a scheme is called, the most points a letter may be worth, and who a change reaches. */
const KEY = 'pages.gradingSchemes.file'
const NAMES = [
  { name: 'name_ar', label: 'nameAr', ltr: false },
  { name: 'name_en', label: 'nameEn', ltr: true },
]

defineProps({ editor: { type: Object, required: true } })

const { t } = useI18n()
const counted = useCounted()
</script>
