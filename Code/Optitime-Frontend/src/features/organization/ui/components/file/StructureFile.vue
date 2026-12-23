<template>
  <AppFilePanel
    :create-label="t(`${KEY}.create.${editor.kind}`)"
    :editor="editor"
    :eyebrow="t(`${KEY}.titles.${editor.mode}.${editor.kind}`)"
    :icon="KIND_ICONS[editor.kind]"
    :part-of="() => editor.kind"
    :parts="parts"
    :title="localName({ ...editor.draft, code: '' }) || t(`${KEY}.untitled.${editor.kind}`)"
  >
    <template #chips>
      <span v-if="editor.draft.code" class="re__chip" dir="ltr">{{ editor.draft.code }}</span>
      <span v-if="above" class="re__chip">{{ above }}</span>
    </template>

    <template #faculty><FacultyPart :editor="editor" /></template>
    <template #department><DepartmentPart :editor="editor" /></template>
    <template #unit><UnitPart :editor="editor" /></template>
  </AppFilePanel>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppFilePanel from '@/components/common/AppFilePanel.vue'
import { KIND_ICONS } from '@/features/organization/lib/structureView'
import { useStructure } from '@/features/organization/model/composables/useStructureRegister'
import DepartmentPart from '@/features/organization/ui/components/file/DepartmentPart.vue'
import FacultyPart from '@/features/organization/ui/components/file/FacultyPart.vue'
import UnitPart from '@/features/organization/ui/components/file/UnitPart.vue'
import { localName } from '@/lib/names'

/** A faculty's, department's or office's file, to make or change it, in one part. */
const KEY = 'pages.organization.file'

const props = defineProps({
  /** The reactive object useStructureEditor returns. */
  editor: { type: Object, required: true },
})

const { t } = useI18n()
const { faculties, units } = useStructure()

const parts = computed(() => [
  { key: props.editor.kind, label: t(`pages.organization.kinds.${props.editor.kind}`) },
])

/** What a department or an office is under, as its file is filled. */
const above = computed(() => {
  const { kind, draft } = props.editor
  const row =
    kind === 'department'
      ? faculties.value.find((faculty) => faculty.id === draft.faculty_id)
      : kind === 'unit' && units.value.find((unit) => unit.id === draft.parent_id)
  return row ? localName(row) : ''
})
</script>
