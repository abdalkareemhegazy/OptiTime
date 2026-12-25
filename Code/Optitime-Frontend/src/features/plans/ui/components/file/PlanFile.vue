<template>
  <AppFilePanel
    :create-label="t(`${KEY}.create`)"
    :editor="editor"
    :eyebrow="t(`${KEY}.titles.${editor.mode}`)"
    icon="bi bi-journals"
    :part-of="partOf"
    :parts="parts"
    :start-part="startPart"
    :title="localName({ ...editor.draft, code: '' }) || t(`${KEY}.untitled`)"
  >
    <template #chips>
      <span v-if="editor.draft.code" class="re__chip" dir="ltr">{{ editor.draft.code }}</span>
      <span v-if="editor.program" class="re__chip">{{ localName(editor.program) }}</span>
    </template>

    <template #start><PlanStartPart :editor="editor" /></template>
    <template #card><PlanCardPart :editor="editor" /></template>
  </AppFilePanel>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppFilePanel from '@/components/common/AppFilePanel.vue'
import PlanCardPart from '@/features/plans/ui/components/file/PlanCardPart.vue'
import PlanStartPart from '@/features/plans/ui/components/file/PlanStartPart.vue'
import { localName } from '@/lib/names'

/** A plan's details, to make one or change them: whom it is for and what it starts from, then its names and hours. */
const KEY = 'pages.plans.file'
const START = ['program_id', 'from', 'effective_from_year']

defineProps({
  /** The reactive object usePlanEditor returns. */
  editor: { type: Object, required: true },
  startPart: { type: String, default: 'start' },
})

const { t } = useI18n()
const parts = computed(() =>
  ['start', 'card'].map((key) => ({ key, label: t(`${KEY}.parts.${key}`) })),
)
const partOf = (field) => (START.includes(field) ? 'start' : 'card')
</script>
