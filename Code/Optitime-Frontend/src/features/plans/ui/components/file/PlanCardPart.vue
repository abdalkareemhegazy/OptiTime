<template>
  <div class="ot-form">
    <!-- What it is called -->
    <section class="ot-form__group">
      <header class="ot-form__head">
        <h3 class="ot-form__title">{{ t(`${KEY}.groups.names`) }}</h3>
        <p v-if="editor.mode === 'create'" class="ot-form__hint">
          {{ t(`${KEY}.groups.namesHint`) }}
        </p>
      </header>
      <div class="ot-form__grid">
        <AppTextField
          :error="editor.errors.name_ar"
          :label="t(`${KEY}.nameAr`)"
          :maxlength="editor.limits.NAME_MAX"
          :model-value="editor.draft.name_ar"
          @update:model-value="editor.setField('name_ar', $event)"
        />
        <AppTextField
          :error="editor.errors.name_en"
          :label="t(`${KEY}.nameEn`)"
          ltr
          :maxlength="editor.limits.NAME_MAX"
          :model-value="editor.draft.name_en"
          @update:model-value="editor.setField('name_en', $event)"
        />
        <AppTextField
          :disabled="editor.locked"
          :error="editor.errors.code"
          :hint="t(`${KEY}.codeHint`)"
          icon="bi bi-upc"
          :label="t(`${KEY}.code`)"
          ltr
          :maxlength="editor.limits.CODE_MAX"
          :model-value="editor.draft.code"
          spellcheck="false"
          @update:model-value="editor.setField('code', $event)"
        />
        <AppTextField
          :disabled="editor.locked"
          :error="editor.errors.total_credit_hours"
          :hint="programHours"
          icon="bi bi-hourglass-split"
          inputmode="numeric"
          :label="t(`${KEY}.hours`)"
          ltr
          :maxlength="3"
          :model-value="String(editor.draft.total_credit_hours)"
          @update:model-value="editor.setField('total_credit_hours', $event)"
        />
      </div>
    </section>

    <!-- What is worth knowing of it -->
    <section class="ot-form__group">
      <AppTextField
        :label="t(`${KEY}.notes`)"
        :maxlength="editor.limits.NOTES_MAX"
        :model-value="editor.draft.notes"
        optional
        :placeholder="t(`${KEY}.notesPlaceholder`)"
        :rows="3"
        @update:model-value="editor.setField('notes', $event)"
      />
    </section>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppTextField from '@/components/common/AppTextField.vue'
import { useCounted } from '@/lib/useCounted'

/** A plan's names, code and hours, and its notes. */
const KEY = 'pages.plans.file'

const props = defineProps({ editor: { type: Object, required: true } })

const { t } = useI18n()
const counted = useCounted()
const programHours = computed(() => {
  const hours = props.editor.program?.total_credit_hours
  return hours ? t(`${KEY}.hoursHint`, { hours: counted('pages.plans.hours', hours) }) : ''
})
</script>
