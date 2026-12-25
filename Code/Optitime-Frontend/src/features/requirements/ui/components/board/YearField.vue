<template>
  <AppSelectField
    icon="bi bi-calendar3"
    :label="t(boardKey('course.year'))"
    :model-value="course.stage === null ? '' : String(course.stage)"
    @update:model-value="board.place(course.id, $event ? Number($event) : null)"
  >
    <option v-for="stage in count" :key="stage" :value="String(stage)">
      {{ stageOf(stage) }}
    </option>
    <option value="">{{ stageOf(null) }}</option>
  </AppSelectField>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppSelectField from '@/components/common/AppSelectField.vue'
import { lastStage } from '@/features/requirements/lib/drawing'
import { useBoard } from '@/features/requirements/model/composables/useDrawingBoard'
import { useRequirementWords } from '@/features/requirements/model/composables/useRequirementWords'

/** The year a course is suggested for: the same as carrying it there by hand. */
defineProps({ course: { type: Object, required: true } })

const { t } = useI18n()
const board = useBoard()
const { stageOf, boardKey } = useRequirementWords()
/** A plan's terms: those there are and one more, not all twenty. */
const count = computed(() =>
  board.sheet.kind === 'term' ? Math.min(board.most, lastStage(board.drawing) + 1) : board.most,
)
</script>
