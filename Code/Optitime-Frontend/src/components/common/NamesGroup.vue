<template>
  <!-- What it is called, and its code -->
  <section class="ot-form__group">
    <header class="ot-form__head">
      <h3 class="ot-form__title">{{ t(`${KEY}.names`) }}</h3>
      <p v-if="editor.mode === 'create'" class="ot-form__hint">
        {{ hint || t(`${KEY}.namesHint`) }}
      </p>
    </header>
    <div class="ot-form__grid">
      <AppTextField
        :error="editor.errors.name_ar"
        :label="t(`${KEY}.nameAr`)"
        :maxlength="nameMax"
        :model-value="editor.draft.name_ar"
        rtl
        @update:model-value="editor.setField('name_ar', $event)"
      />
      <AppTextField
        :error="editor.errors.name_en"
        :label="t(`${KEY}.nameEn`)"
        ltr
        :maxlength="nameMax"
        :model-value="editor.draft.name_en"
        @update:model-value="editor.setField('name_en', $event)"
      />
      <AppTextField
        :error="editor.errors.code"
        :hint="codeHint"
        icon="bi bi-upc"
        :label="t(`${KEY}.code`)"
        ltr
        :maxlength="codeMax"
        :model-value="editor.draft.code"
        :optional="codeOptional"
        spellcheck="false"
        @update:model-value="editor.setField('code', $event)"
      />
    </div>
  </section>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import AppTextField from '@/components/common/AppTextField.vue'

/**
 * The two names and the code a thing is known by, as the first part of its
 * file: a new one's code follows what its page says it follows (its English
 * name, unless `hint` says otherwise), until it is typed by hand.
 */
const KEY = 'common.file'

defineProps({
  /** What edits it: `mode`, `draft`, `errors` and `setField`. */
  editor: { type: Object, required: true },
  nameMax: { type: Number, required: true },
  codeMax: { type: Number, required: true },
  codeHint: { type: String, default: '' },
  /** A code left empty is made by the server. */
  codeOptional: { type: Boolean, default: false },
  /** What a new one's code follows, when it is not the English name. */
  hint: { type: String, default: '' },
})
const { t } = useI18n()
</script>
