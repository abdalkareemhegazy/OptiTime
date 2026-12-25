<template>
  <AppFilePanel
    :create-label="t(`${KEY}.create`)"
    :editor="editor"
    :eyebrow="t(`${KEY}.titles.${editor.mode === 'create' ? 'create' : 'edit'}`)"
    icon="bi bi-journal-bookmark"
    :part-of="partOf"
    :parts="parts"
    :start-part="startPart"
    :title="localName({ ...editor.draft, code: '' }) || t(`${KEY}.untitled`)"
  >
    <template #chips>
      <span v-if="editor.draft.code" class="re__chip" dir="ltr">{{ editor.draft.code }}</span>
      <span class="re__chip">{{
        t(`${KEY}.section.perWeek`, { count: editor.weeklySessions })
      }}</span>
      <span v-if="placed" class="re__chip">{{
        t(`${KEY}.section.placed`, { count: placed })
      }}</span>
    </template>

    <template #card><FileCard :editor="editor" :faculties="faculties" /></template>
    <template #teaching>
      <FileTeaching :editor="editor" :teacher-index="teacherIndex" :term="term" />
    </template>
    <template #requirements><FileRequirements :editor="editor" /></template>
    <template #extras>
      <FileExtras
        :can-edit-components="canEditComponents"
        :editor="editor"
        :syllabus="syllabus"
        @edit-components="emit('edit-components')"
        @edit-syllabus="emit('edit-syllabus')"
      />
    </template>
  </AppFilePanel>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppFilePanel from '@/components/common/AppFilePanel.vue'
import FileCard from '@/features/courses/ui/components/file/FileCard.vue'
import FileExtras from '@/features/courses/ui/components/file/FileExtras.vue'
import FileRequirements from '@/features/courses/ui/components/file/FileRequirements.vue'
import FileTeaching from '@/features/courses/ui/components/file/FileTeaching.vue'
import { localName } from '@/lib/names'

/**
 * A course's file, to make or change it: its card, its hours and sections,
 * its requirements and equivalents, and (once saved) its syllabus and grade
 * components, a part at a time.
 */
const KEY = 'pages.coursesManagement.editor'
const HOURS = ['credit_hours', 'required_hours', 'room_consumed_hours', 'lab_consumed_hours']

const props = defineProps({
  /** The reactive object useCourseEditor returns. */
  editor: { type: Object, required: true },
  faculties: { type: Array, default: () => [] },
  teacherIndex: { type: Map, required: true },
  term: { type: Object, default: null },
  canEditComponents: { type: Boolean, default: false },
  /** The saved syllabus: { count, lastWeek }. */
  syllabus: { type: Object, default: () => ({ count: 0, lastWeek: 0 }) },
  /** The part to open first: the one a fix on the course's details asked for. */
  startPart: { type: String, default: 'card' },
})
const emit = defineEmits(['edit-components', 'edit-syllabus'])

const { t } = useI18n()

/** A new course has no syllabus or grade components to open yet. */
const parts = computed(() =>
  ['card', 'teaching', 'requirements', ...(props.editor.mode === 'create' ? [] : ['extras'])].map(
    (key) => ({ key, label: t(`${KEY}.parts.${key}`) }),
  ),
)

/** Which part each mistake belongs to. */
function partOf(field) {
  if (field.startsWith('sections') || HOURS.includes(field)) return 'teaching'
  if (/^(requirements|prerequisites|corequisites|equivalencies)/.test(field)) return 'requirements'
  return 'card'
}

/** Lectures of it already in a timetable. */
const placed = computed(() => props.editor.view?.row.sessions_count ?? 0)
</script>
