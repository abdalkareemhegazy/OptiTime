<template>
  <AppSelectField
    :error="editor.errors.building_id"
    icon="bi bi-building"
    :label="t(`${KEY}.building`)"
    :model-value="editor.draft.building_id"
    optional
    @update:model-value="editor.setField('building_id', $event)"
  >
    <option value="">{{ t(`${KEY}.noBuilding`) }}</option>
    <GroupedOptions :groups="choices" />
  </AppSelectField>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppSelectField from '@/components/common/AppSelectField.vue'
import GroupedOptions from '@/components/common/GroupedOptions.vue'
import { useStructure } from '@/features/organization/model/composables/useStructureRegister'
import { groupOptions } from '@/lib/groupOptions'
import { localName } from '@/lib/names'

/** The building a faculty or an office is in, under its campus; a closed one stays only where it already is. */
const KEY = 'pages.organization.file'

const props = defineProps({ editor: { type: Object, required: true } })
const { t, locale } = useI18n()
const { buildings } = useStructure()

const choices = computed(() =>
  groupOptions(
    buildings.value.filter(
      (building) => building.is_active || building.id === props.editor.draft.building_id,
    ),
    {
      value: (building) => building.id,
      label: (building) => `${building.code} · ${localName(building)}`,
      heading: (building) => localName(building.campus),
      locale: locale.value,
    },
  ),
)
</script>
