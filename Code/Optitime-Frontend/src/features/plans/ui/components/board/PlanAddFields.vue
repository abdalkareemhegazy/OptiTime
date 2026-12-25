<template>
  <AppSelectField
    :hint="t(`${KEY}.intoHint`)"
    icon="bi bi-collection"
    :label="t(`${KEY}.into`)"
    :model-value="board.into"
    @update:model-value="board.setInto($event)"
  >
    <option v-for="group in board.groups" :key="group.key" :value="group.key">
      {{ localName(group) || t(`${KEY}.unnamed`) }}
    </option>
  </AppSelectField>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import AppSelectField from '@/components/common/AppSelectField.vue'
import { useBoard } from '@/features/requirements/model/composables/useDrawingBoard'
import { localName } from '@/lib/names'

/** Where the courses put in the plan from this card go: the group, kept from one asking to the next. */
const KEY = 'pages.plans.board'

const { t } = useI18n()
const board = useBoard()
</script>
