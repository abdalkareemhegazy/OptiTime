<template>
  <div class="ot-form">
    <section v-if="adding" class="ot-form__group">
      <header class="ot-form__head">
        <h3 class="ot-form__title">{{ t(`${KEY}.units.title`) }}</h3>
        <p class="ot-form__hint">{{ t(`${KEY}.units.hint`) }}</p>
      </header>
      <div class="ot-form__grid">
        <AppTextField
          :error="editor.errors.count"
          :hint="tags"
          icon="bi bi-123"
          :label="t(`${KEY}.units.count`)"
          ltr
          :maxlength="3"
          :model-value="draft.count"
          type="number"
          @update:model-value="editor.setField('count', $event)"
        />
        <PlaceField
          :label="t(`${KEY}.units.where`)"
          :model-value="draft.room_id"
          :owners="[owner]"
          @update:model-value="editor.setField('room_id', $event)"
        />
      </div>
    </section>
    <section v-else class="ot-form__group">
      <AppSelectField
        :hint="t(`${KEY}.units.kindHint`)"
        icon="bi bi-box-seam"
        :label="t(`${KEY}.kind.which`)"
        :model-value="draft.kind_id"
        @update:model-value="editor.setField('kind_id', $event)"
      >
        <option v-for="kind in alike" :key="kind.id" :value="kind.id">{{ kind.label }}</option>
      </AppSelectField>
    </section>

    <section class="ot-form__group">
      <header class="ot-form__head">
        <h3 class="ot-form__title">{{ t(`${KEY}.units.own`) }}</h3>
        <p v-if="several" class="ot-form__hint">{{ t(`${KEY}.units.several`) }}</p>
      </header>
      <div v-if="!several" class="ot-form__grid">
        <AppTextField
          :error="editor.errors.asset_tag"
          :hint="adding ? t(`${KEY}.units.tagHint`) : ''"
          icon="bi bi-upc"
          :label="t(`${KEY}.units.tag`)"
          ltr
          :maxlength="TAG_MAX"
          :model-value="draft.asset_tag"
          :optional="adding"
          spellcheck="false"
          @update:model-value="editor.setField('asset_tag', $event.toUpperCase())"
        />
        <AppTextField
          :label="t(`${KEY}.units.serial`)"
          ltr
          :maxlength="SERIAL_MAX"
          :model-value="draft.serial_number"
          optional
          spellcheck="false"
          @update:model-value="editor.setField('serial_number', $event)"
        />
      </div>
      <p v-if="twin" class="ot-note is-warning">
        <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
        {{ t(`${KEY}.units.twin`, { tag: twin.tag }) }}
      </p>
      <label class="ot-switch">
        <AppToggleSwitch
          :model-value="draft.is_portable"
          @update:model-value="editor.setField('is_portable', $event)"
        />
        <span>
          <b>{{ t(`${KEY}.units.portable`) }}</b>
          <small>{{ t(`${KEY}.units.portableHint`) }}</small>
        </span>
      </label>
      <AppTextField
        :label="t(`${KEY}.units.notes`)"
        :maxlength="NOTES_MAX"
        :model-value="draft.notes"
        optional
        :rows="3"
        @update:model-value="editor.setField('notes', $event)"
      />
    </section>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import AppSelectField from '@/components/common/AppSelectField.vue'
import AppTextField from '@/components/common/AppTextField.vue'
import AppToggleSwitch from '@/components/common/AppToggleSwitch.vue'
import { TAG_MAX, nextTags } from '@/features/equipment/lib/equipment'
import { NOTES_MAX, SERIAL_MAX } from '@/features/equipment/lib/equipmentDrafts'
import { SHARED } from '@/features/equipment/lib/unitView'
import { useEquipment } from '@/features/equipment/model/composables/useEquipmentRegister'
import { useEquipmentWords } from '@/features/equipment/model/composables/useEquipmentWords'
import PlaceField from '@/features/equipment/ui/components/PlaceField.vue'
import { text } from '@/lib/names'

/**
 * The units themselves: how many are added and where they go, with the tags
 * they will be given; and of one unit its own tag and serial number, whether
 * it is carried about, and what is worth knowing of it.
 */
const PAGE = 'pages.equipment'
const KEY = `${PAGE}.file`

const props = defineProps({ editor: { type: Object, required: true } })
const { t, owner: ownerOf } = useEquipmentWords()
const { units, kinds } = useEquipment()

const draft = computed(() => props.editor.draft)
const adding = computed(() => props.editor.what === 'units')
const several = computed(() => adding.value && Number(draft.value.count) > 1)

/** Whose they will be: the kind's, or the one written with a new kind. */
const owner = computed(
  () => props.editor.kind?.owner ?? (draft.value.fresh ? draft.value.faculty_id || SHARED : SHARED),
)
const tags = computed(() => {
  const count = Number(draft.value.count)
  const category = props.editor.kind?.category ?? (draft.value.fresh && draft.value.category)
  if (!(count >= 1) || !category || (count === 1 && text(draft.value.asset_tag))) return ''
  const [first, last] = nextTags(
    category,
    units.value.map((unit) => unit.tag),
    count,
  )
  return t(`${KEY}.units.${count === 1 ? 'nextTag' : 'nextTags'}`, { first, last })
})

/** A serial number is the maker's own for one device: the same one again is most likely the same device. */
const twin = computed(() => {
  const serial = text(draft.value.serial_number).toLowerCase()
  if (!serial || several.value) return null
  return units.value.find(
    (unit) => unit.id !== props.editor.saved?.id && unit.serial.toLowerCase() === serial,
  )
})

/** One put on record as another kind of the same category is put right here. */
const alike = computed(() =>
  kinds.value
    .filter((kind) => kind.category === props.editor.saved.kind.category)
    .map((kind) => ({ id: kind.id, label: `${kind.name} · ${ownerOf(kind)}` })),
)
</script>
