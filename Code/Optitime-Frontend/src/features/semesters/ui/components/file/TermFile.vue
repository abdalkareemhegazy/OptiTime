<template>
  <AppFilePanel
    :create-label="t(`${KEY}.create`)"
    :editor="editor"
    :eyebrow="t(`${KEY}.titles.${editor.mode}`)"
    icon="bi bi-calendar3"
    :part-of="partOf"
    :parts="parts"
    :start-part="editor.part"
    :title="localName(editor.draft, locale) || t(`${KEY}.untitled`)"
  >
    <template v-if="editor.view" #chips>
      <span class="re__chip" dir="ltr">{{ editor.view.code }}</span>
      <span class="re__chip">{{ t(`${M}.phases.status.${editor.view.status}`) }}</span>
    </template>

    <template #term>
      <div class="ot-form">
        <TermNotices :editor="editor" />
        <TermFields :editor="editor" />
      </div>
    </template>
    <template #days>
      <div class="ot-form">
        <TermDays :editor="editor" />
      </div>
    </template>
    <template #exams>
      <div class="ot-form">
        <TermExams :editor="editor" />
      </div>
    </template>
  </AppFilePanel>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppFilePanel from '@/components/common/AppFilePanel.vue'
import TermDays from '@/features/semesters/ui/components/file/TermDays.vue'
import TermExams from '@/features/semesters/ui/components/file/TermExams.vue'
import TermFields from '@/features/semesters/ui/components/file/TermFields.vue'
import TermNotices from '@/features/semesters/ui/components/file/TermNotices.vue'
import { localName } from '@/lib/names'

/**
 * A term's file, to add or change it, a part at a time: the term (its year,
 * kind, names, code, and whether it is the current one), its days (the term
 * and its teaching weeks), and its exam periods.
 */
const M = 'pages.semestersManagement'
const KEY = `${M}.editor`
const DAYS = ['start_date', 'end_date', 'classes_start_date', 'classes_end_date', 'weeks_count']

defineProps({
  /** The reactive object useSemesterEditor returns. */
  editor: { type: Object, required: true },
})

const { t, locale } = useI18n()

const parts = computed(() => [
  { key: 'term', label: t(`${KEY}.parts.term`) },
  { key: 'days', label: t(`${KEY}.parts.days`) },
  { key: 'exams', label: t(`${KEY}.parts.exams`) },
])

/** Which part a field's mistake belongs to. */
const partOf = (field) =>
  field.startsWith('exam_periods') ? 'exams' : DAYS.includes(field) ? 'days' : 'term'
</script>
