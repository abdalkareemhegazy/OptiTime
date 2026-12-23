<template>
  <AppFilePanel
    :create-label="t(`${KEY}.create`)"
    :editor="editor"
    :eyebrow="t(`${KEY}.titles.${editor.mode}`)"
    icon="bi bi-calendar-range"
    :part-of="() => 'card'"
    :parts="PARTS"
    :title="editor.draft.code || t(`${KEY}.untitled`)"
  >
    <template #card>
      <div class="ot-form">
        <section class="ot-form__group">
          <header class="ot-form__head">
            <h3 class="ot-form__title">{{ t(`${KEY}.sections.year`) }}</h3>
            <p class="ot-form__hint">{{ t(`${KEY}.sections.yearHint`) }}</p>
          </header>
          <AppTextField
            :error="editor.errors.code"
            :hint="t(`${KEY}.fields.codeHint`)"
            icon="bi bi-calendar3"
            :label="t(`${KEY}.fields.code`)"
            ltr
            :model-value="editor.draft.code"
            :placeholder="t(`${KEY}.fields.codePlaceholder`)"
            @blur="editor.tidyCode()"
            @update:model-value="editor.setField('code', $event)"
          />
          <div class="ot-form__grid">
            <AppTextField
              v-for="field in DAYS"
              :key="field"
              :error="editor.errors[field]"
              :label="t(`${KEY}.fields.${field === 'starts_on' ? 'startsOn' : 'endsOn'}`)"
              :model-value="editor.draft[field]"
              type="date"
              @update:model-value="editor.setField(field, $event)"
            />
          </div>
          <p v-if="editor.length" class="ot-form__hint">
            {{ counted('pages.semestersManagement.days', editor.length) }}
          </p>
        </section>
      </div>
    </template>
  </AppFilePanel>
</template>

<script setup>
import AppFilePanel from '@/components/common/AppFilePanel.vue'
import AppTextField from '@/components/common/AppTextField.vue'
import { useTermWords } from '@/features/semesters/model/composables/useTermWords'

/** An academic year's file, to add or change it: its two years and its first and last day. */
const KEY = 'pages.semestersManagement.yearEditor'
const PARTS = [{ key: 'card', label: '' }]
const DAYS = ['starts_on', 'ends_on']

defineProps({
  /** The reactive object useAcademicYearEditor returns. */
  editor: { type: Object, required: true },
})

const { t, counted } = useTermWords()
</script>
