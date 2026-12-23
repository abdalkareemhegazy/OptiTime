<template>
  <AppFilePanel
    :create-label="t(`${KEY}.create`)"
    :editor="editor"
    :eyebrow="t(`${KEY}.titles.${editor.mode}`)"
    icon="bi bi-award"
    :part-of="partOf"
    :parts="parts"
    :start-part="editor.part"
    :title="localName(editor.draft) || t(`${KEY}.untitled`)"
  >
    <template #chips>
      <span class="re__chip">
        {{ t('pages.gradingSchemes.passFrom', { mark: number(editor.draft.pass_mark) }) }}
      </span>
      <span v-if="editor.programs" class="re__chip">
        {{ counted('pages.gradingSchemes.programs', editor.programs) }}
      </span>
    </template>

    <template #card><SchemeCardPart :editor="editor" /></template>
    <template #letters><SchemeLettersPart :editor="editor" /></template>
    <template #codes><SchemeCodesPart :editor="editor" /></template>
  </AppFilePanel>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppFilePanel from '@/components/common/AppFilePanel.vue'
import SchemeCardPart from '@/features/grading/ui/components/file/SchemeCardPart.vue'
import SchemeCodesPart from '@/features/grading/ui/components/file/SchemeCodesPart.vue'
import SchemeLettersPart from '@/features/grading/ui/components/file/SchemeLettersPart.vue'
import { number } from '@/lib/formats'
import { localName } from '@/lib/names'
import { useCounted } from '@/lib/useCounted'

/** A grading scheme's file, to make or change it: what it is called, its letters, its codes. */
const KEY = 'pages.gradingSchemes.file'

defineProps({
  /** The reactive object useSchemeEditor returns. */
  editor: { type: Object, required: true },
})

const { t } = useI18n()
const counted = useCounted()
const parts = computed(() =>
  ['card', 'letters', 'codes'].map((key) => ({ key, label: t(`${KEY}.parts.${key}`) })),
)

function partOf(field) {
  if (field.startsWith('codes')) return 'codes'
  return field.startsWith('letters') || field === 'pass_mark' ? 'letters' : 'card'
}
</script>
