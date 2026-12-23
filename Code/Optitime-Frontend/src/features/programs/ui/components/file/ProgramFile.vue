<template>
  <AppFilePanel
    :create-label="t(`${KEY}.create`)"
    :editor="editor"
    :eyebrow="t(`${KEY}.titles.${editor.mode}`)"
    :icon="DEGREE_ICONS[editor.draft.degree_level] ?? 'bi bi-mortarboard'"
    :part-of="partOf"
    :parts="parts"
    :start-part="startPart"
    :title="localName({ ...editor.draft, code: '' }) || t(`${KEY}.untitled`)"
  >
    <template #chips>
      <span v-if="editor.draft.code" class="re__chip" dir="ltr">{{ editor.draft.code }}</span>
      <span v-if="editor.students" class="re__chip">
        {{ counted('pages.programs.students', editor.students) }}
      </span>
    </template>

    <template #card>
      <ProgramCardPart :editor="editor" :faculties="faculties" :schemes="schemes" />
    </template>
    <template #years><ProgramYearsPart :editor="editor" /></template>
  </AppFilePanel>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppFilePanel from '@/components/common/AppFilePanel.vue'
import { DEGREE_ICONS } from '@/features/programs/lib/programRules'
import ProgramCardPart from '@/features/programs/ui/components/file/ProgramCardPart.vue'
import ProgramYearsPart from '@/features/programs/ui/components/file/ProgramYearsPart.vue'
import { localName } from '@/lib/names'
import { useCounted } from '@/lib/useCounted'

/** A programme's file, to make or change it: what it is, then its hours and its years. */
const KEY = 'pages.programs.file'
const YEARS = [
  'total_credit_hours',
  'duration_semesters',
  'max_duration_semesters',
  'level_thresholds',
]

defineProps({
  /** The reactive object useProgramEditor returns. */
  editor: { type: Object, required: true },
  faculties: { type: Array, default: () => [] },
  schemes: { type: Array, default: () => [] },
  startPart: { type: String, default: 'card' },
})

const { t } = useI18n()
const counted = useCounted()
const parts = computed(() =>
  ['card', 'years'].map((key) => ({ key, label: t(`${KEY}.parts.${key}`) })),
)
const partOf = (field) => (YEARS.includes(field) ? 'years' : 'card')
</script>
