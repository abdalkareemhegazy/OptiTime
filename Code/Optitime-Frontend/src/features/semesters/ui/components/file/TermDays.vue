<template>
  <section v-for="group in GROUPS" :key="group.key" class="ot-form__group">
    <header class="ot-form__head">
      <h3 class="ot-form__title">{{ t(`${KEY}.fields.${group.key}`) }}</h3>
      <p class="ot-form__hint">{{ hintOf(group.key) }}</p>
    </header>
    <div class="ot-form__grid">
      <AppTextField
        v-for="field in group.fields"
        :key="field.name"
        :error="editor.errors[field.name]"
        :label="t(`${KEY}.fields.${field.label}`)"
        :model-value="editor.draft[field.name]"
        type="date"
        @update:model-value="editor.setField(field.name, $event)"
      />
      <AppTextField
        v-if="group.key === 'teaching'"
        :error="editor.errors.weeks_count"
        :hint="counted(`${KEY}.fields.weeksHint`, editor.term.teachingWeeks, { zero: true })"
        :label="t(`${KEY}.fields.weeks`)"
        :model-value="String(editor.draft.weeks_count ?? '')"
        optional
        :placeholder="String(editor.term.teachingWeeks || '')"
        type="number"
        @update:model-value="editor.setField('weeks_count', $event)"
      />
    </div>
  </section>
</template>

<script setup>
import AppTextField from '@/components/common/AppTextField.vue'
import { useTermWords } from '@/features/semesters/model/composables/useTermWords'

/**
 * A term's days: the term from its first day to its last, then the teaching
 * weeks inside it, with how many weeks they are counted as when holidays
 * take some.
 */
const M = 'pages.semestersManagement'
const KEY = `${M}.editor`
const GROUPS = [
  {
    key: 'term',
    fields: [
      { name: 'start_date', label: 'startDate' },
      { name: 'end_date', label: 'endDate' },
    ],
  },
  {
    key: 'teaching',
    fields: [
      { name: 'classes_start_date', label: 'classesStart' },
      { name: 'classes_end_date', label: 'classesEnd' },
    ],
  },
]

const props = defineProps({
  /** The reactive object useSemesterEditor returns. */
  editor: { type: Object, required: true },
})

const { t, counted } = useTermWords()

/** What the days written come to. */
function hintOf(key) {
  const { term } = props.editor
  if (key === 'term') {
    return term.days ? counted(`${M}.days`, term.days) : t(`${KEY}.sections.datesHint`)
  }
  return counted(`${M}.teachingWeeks`, term.teachingWeeks, { zero: true })
}
</script>
