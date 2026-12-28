<template>
  <AppFilePanel
    :create-label="t(`${KEY}.create`)"
    :editor="editor"
    :eyebrow="t(`${KEY}.titles.${editor.mode}`)"
    icon="bi bi-person-video3"
    :part-of="editor.partOf"
    :parts="parts"
    :start-part="startPart"
    :title="String(editor.draft.full_name ?? '').trim() || t(`${KEY}.untitled`)"
  >
    <template #chips>
      <span v-if="editor.draft.employee_number" class="re__chip" dir="ltr">{{
        editor.draft.employee_number
      }}</span>
      <span v-if="editor.reading" class="re__chip">{{ t(`${KEY}.reading`) }}</span>
    </template>

    <template #account><TeacherAccountPart :editor="editor" /></template>
    <template #person>
      <PersonPart
        :draft="editor.person"
        :errors="editor.personErrors"
        :on-file="editor.personOnFile"
        :reading="editor.personReading"
        @set="editor.setPerson"
      />
    </template>
    <template #teaching><TeacherTeachingPart :editor="editor" /></template>
    <template #degrees><TeacherDegrees :editor="editor" /></template>
    <template #courses><TeacherCoursesPart :editor="editor" /></template>
    <template #office><TeacherOfficePart :editor="editor" /></template>
  </AppFilePanel>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppFilePanel from '@/components/common/AppFilePanel.vue'
import TeacherAccountPart from '@/features/instructors/ui/components/file/TeacherAccountPart.vue'
import TeacherCoursesPart from '@/features/instructors/ui/components/file/TeacherCoursesPart.vue'
import TeacherDegrees from '@/features/instructors/ui/components/file/TeacherDegrees.vue'
import TeacherOfficePart from '@/features/instructors/ui/components/file/TeacherOfficePart.vue'
import TeacherTeachingPart from '@/features/instructors/ui/components/file/TeacherTeachingPart.vue'
import PersonPart from '@/features/people/ui/PersonPart.vue'

/** A teacher's file, a part for each thing kept by its own keeper: the account, their own record, the teaching, the degrees, the courses, the office hours. */
const KEY = 'pages.teachers.file'

const props = defineProps({
  /** The reactive object useTeacherEditor returns. */
  editor: { type: Object, required: true },
  startPart: { type: String, default: '' },
})

const { t } = useI18n()
const parts = computed(() =>
  props.editor.parts.map((key) => ({ key, label: t(`${KEY}.parts.${key}`) })),
)
</script>
