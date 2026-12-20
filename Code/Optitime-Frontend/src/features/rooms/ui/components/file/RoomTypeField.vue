<template>
  <AppSelectField
    :icon="plain ? '' : iconForType(editor.draft.type)"
    :label="t(`${KEY}.file.type`)"
    :model-value="editor.draft.type"
    @update:model-value="editor.setField('type', $event)"
  >
    <optgroup v-for="family in FAMILY_ORDER" :key="family" :label="t(`${KEY}.families.${family}`)">
      <option v-for="type in typesOf(family)" :key="type" :value="type">
        {{ t(`${KEY}.types.${type}`) }}
      </option>
    </optgroup>
  </AppSelectField>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import AppSelectField from '@/components/common/AppSelectField.vue'
import { FAMILY_ORDER, iconForType, typesOf } from '@/features/rooms/lib/roomDirectory'

/** What kind a room is, each under its family. */
const KEY = 'pages.roomsManagement'
defineProps({
  /** The reactive object usePlaceEditor returns. */
  editor: { type: Object, required: true },
  /** Its sign is beside it already. */
  plain: { type: Boolean, default: false },
})
const { t } = useI18n()
</script>
