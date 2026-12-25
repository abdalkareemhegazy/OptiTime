<template>
  <header class="free">
    <div class="free__strip">
      <p class="free__said">
        {{
          board.stageless
            ? counted(boardKey('yearless'), board.stageless)
            : t(boardKey(board.drawing.courses.size ? 'allYears' : 'nothingYet'))
        }}
      </p>
      <AppButton icon="bi bi-plus-lg" size="small" @click="board.askFor(null)">
        {{ t(boardKey('add.title')) }}
      </AppButton>
      <AppButton
        v-if="board.stageless"
        icon="bi bi-layout-three-columns"
        size="small"
        :title="t(boardKey('toolHints.share'))"
        variant="primary"
        @click="board.share()"
      >
        {{ t(boardKey('share')) }}
      </AppButton>
    </div>
  </header>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import { useBoard } from '@/features/requirements/model/composables/useDrawingBoard'
import { useRequirementWords } from '@/features/requirements/model/composables/useRequirementWords'

/** Over the free board, where the years would be: how many courses have none yet, and the press that gives them. */
const { t } = useI18n()
const { counted, boardKey } = useRequirementWords()
const board = useBoard()
</script>

<style scoped>
/* In sight wherever the board is scrolled to. */
.free {
  position: sticky;
  inset-block-start: calc(var(--ot-s-4) * -1);
  inset-inline-start: 0;
  z-index: 2;
  inline-size: fit-content;
  block-size: 0;
}

.free__strip {
  display: flex;
  align-items: center;
  gap: var(--ot-s-2);
  inline-size: max-content;
  padding: var(--ot-s-2);
  padding-inline-start: var(--ot-s-4);
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-md);
  background: color-mix(in oklab, var(--ot-surface) 92%, transparent);
  box-shadow: var(--ot-shadow-sm);
  backdrop-filter: blur(3px);
}

.free__said {
  margin: 0;
  margin-inline-end: var(--ot-s-2);
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
}
</style>
