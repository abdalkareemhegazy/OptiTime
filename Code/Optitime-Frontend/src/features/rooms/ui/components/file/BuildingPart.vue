<template>
  <div class="ot-form">
    <NamesGroup
      :code-hint="t(`${KEY}.codeHint.building`)"
      :code-max="PLACE_CODE_MAX"
      :editor="editor"
      :name-max="NAME_MAX"
    />

    <!-- Where it stands, and how high -->
    <section class="ot-form__group">
      <header class="ot-form__head">
        <h3 class="ot-form__title">{{ t(`${KEY}.groups.stands`) }}</h3>
      </header>
      <div class="ot-form__grid">
        <AppSelectField
          :error="editor.errors.campus_id"
          icon="bi bi-geo-alt"
          :label="t(`${KEY}.campus`)"
          :model-value="editor.draft.campus_id"
          @update:model-value="editor.setField('campus_id', $event)"
        >
          <option disabled value="">{{ t(`${KEY}.chooseCampus`) }}</option>
          <option v-for="campus in choices" :key="campus.id" :value="campus.id">
            {{ campus.code }} · {{ localName(campus) }}
          </option>
        </AppSelectField>
        <AppTextField
          :error="editor.errors.floors_count"
          icon="bi bi-layers"
          :label="t(`${KEY}.floors`)"
          ltr
          :maxlength="3"
          :model-value="String(editor.draft.floors_count)"
          type="number"
          @update:model-value="editor.setField('floors_count', $event)"
        />
      </div>
    </section>

    <!-- On the map -->
    <section class="ot-form__group">
      <header class="ot-form__head">
        <h3 class="ot-form__title">{{ t(`${KEY}.groups.map`) }}</h3>
        <p class="ot-form__hint">{{ t(`${KEY}.groups.mapHint`) }}</p>
      </header>
      <div class="ot-form__grid">
        <AppTextField
          v-for="field in POINT"
          :key="field"
          :decimals="7"
          :error="editor.errors[field]"
          :label="t(`${KEY}.${field}`)"
          ltr
          :maxlength="12"
          :model-value="editor.draft[field]"
          optional
          signed
          type="number"
          @update:model-value="editor.setField(field, $event)"
        />
      </div>
      <a v-if="map" class="ot-link" :href="map" rel="noopener" target="_blank">
        {{ t(`${KEY}.seeOnMap`) }} <i class="bi bi-box-arrow-up-left" aria-hidden="true"></i>
      </a>
    </section>

    <OpenSwitch
      :editor="editor"
      :hint="t(`${KEY}.openHint.building`)"
      :label="t(`${KEY}.open.building`)"
    />
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppSelectField from '@/components/common/AppSelectField.vue'
import AppTextField from '@/components/common/AppTextField.vue'
import NamesGroup from '@/components/common/NamesGroup.vue'
import OpenSwitch from '@/components/common/OpenSwitch.vue'
import { NAME_MAX, PLACE_CODE_MAX } from '@/features/rooms/lib/placeDrafts'
import { mapLinkOf } from '@/features/rooms/lib/placeView'
import { usePlaces } from '@/features/rooms/model/composables/usePlacesRegister'
import { localName } from '@/lib/names'

/**
 * A building: its names and code, its campus and floors, its point on the
 * map, which can be looked at before it is saved, and whether it is open.
 */
const KEY = 'pages.roomsManagement.file'
const POINT = ['latitude', 'longitude']

const props = defineProps({ editor: { type: Object, required: true } })
const { t } = useI18n()
const { campuses } = usePlaces()

/** A closed campus stays only where the building already is. */
const choices = computed(() =>
  campuses.value.filter(
    (campus) => campus.is_active || campus.id === props.editor.saved?.campus_id,
  ),
)
const map = computed(() => (props.editor.errors.latitude ? '' : mapLinkOf(props.editor.draft)))
</script>
