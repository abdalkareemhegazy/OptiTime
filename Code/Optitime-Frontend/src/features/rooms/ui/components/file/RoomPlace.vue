<template>
  <div class="ot-form">
    <!-- Where it is -->
    <section class="ot-form__group">
      <header class="ot-form__head">
        <h3 class="ot-form__title">{{ t(`${KEY}.groups.where`) }}</h3>
        <p class="ot-form__hint">{{ t(`${KEY}.groups.whereHint`) }}</p>
      </header>
      <div class="ot-form__grid">
        <AppSelectField
          icon="bi bi-buildings"
          :label="t(`${KEY}.building`)"
          :model-value="editor.draft.building_id"
          @update:model-value="editor.setField('building_id', $event)"
        >
          <option value="">{{ t(`${PAGE}.noBuilding`) }}</option>
          <GroupedOptions :groups="choices" />
        </AppSelectField>
        <AppTextField
          :error="editor.errors.floor"
          :hint="t(`${KEY}.floorHint`)"
          icon="bi bi-layers"
          :label="t(`${KEY}.floor`)"
          ltr
          :maxlength="4"
          :model-value="String(editor.draft.floor)"
          optional
          signed
          type="number"
          @update:model-value="editor.setField('floor', $event)"
        />
        <AppTextField
          v-for="field in SPOT"
          :key="field.name"
          :label="t(`${KEY}.${field.label}`)"
          :ltr="field.ltr"
          :maxlength="SPOT_MAX"
          :model-value="editor.draft[field.name]"
          optional
          :rtl="!field.ltr"
          @update:model-value="editor.setField(field.name, $event)"
        />
      </div>
    </section>

    <!-- What is worth knowing of it -->
    <section class="ot-form__group">
      <header class="ot-form__head">
        <h3 class="ot-form__title">{{ t(`${KEY}.groups.notes`) }}</h3>
      </header>
      <div class="ot-form__grid">
        <AppTextField
          v-for="field in NOTES"
          :key="field.name"
          :label="t(`${KEY}.${field.label}`)"
          :ltr="field.ltr"
          :model-value="editor.draft[field.name]"
          optional
          :rows="3"
          :rtl="!field.ltr"
          @update:model-value="editor.setField(field.name, $event)"
        />
      </div>
    </section>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppSelectField from '@/components/common/AppSelectField.vue'
import AppTextField from '@/components/common/AppTextField.vue'
import GroupedOptions from '@/components/common/GroupedOptions.vue'
import { SPOT_MAX } from '@/features/rooms/lib/roomDrafts'
import { usePlaces } from '@/features/rooms/model/composables/usePlacesRegister'
import { groupOptions } from '@/lib/groupOptions'
import { localName } from '@/lib/names'

/**
 * Where a room is: its building under its campus, its floor, and where on
 * it, in both languages; and what is worth knowing of it.
 */
const PAGE = 'pages.roomsManagement'
const KEY = `${PAGE}.file`
const SPOT = [
  { name: 'location_ar', label: 'spotAr', ltr: false },
  { name: 'location_en', label: 'spotEn', ltr: true },
]
const NOTES = [
  { name: 'notes_ar', label: 'notesAr', ltr: false },
  { name: 'notes_en', label: 'notesEn', ltr: true },
]

const props = defineProps({ editor: { type: Object, required: true } })
const { t, locale } = useI18n()
const { campuses, buildings } = usePlaces()

/** The buildings under their campuses; a closed one only where the room already is. */
const choices = computed(() =>
  groupOptions(
    buildings.value.filter(
      (building) => building.is_active || building.id === props.editor.saved?.building_id,
    ),
    {
      value: (building) => building.id,
      label: (building) => `${building.code} · ${localName(building)}`,
      heading: (building) =>
        localName(campuses.value.find((campus) => campus.id === building.campus_id)),
      locale: locale.value,
    },
  ),
)
</script>
