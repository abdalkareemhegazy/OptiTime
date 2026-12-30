<template>
  <div class="ot-form">
    <section v-if="editor.what === 'units'" class="ot-form__group">
      <AppSegments
        v-if="kinds.length"
        :label="t(`${KEY}.kind.label`)"
        :model-value="draft.fresh ? 'fresh' : 'there'"
        :options="ways"
        @update:model-value="editor.setField('fresh', $event === 'fresh')"
      />
      <AppSelectField
        v-if="!draft.fresh"
        :error="editor.errors.kind_id"
        :hint="chosen"
        icon="bi bi-box-seam"
        :label="t(`${KEY}.kind.which`)"
        :model-value="draft.kind_id"
        @update:model-value="editor.setField('kind_id', $event)"
      >
        <option disabled value="">{{ t(`${KEY}.kind.choose`) }}</option>
        <GroupedOptions :groups="choices" />
      </AppSelectField>
    </section>

    <section v-if="draft.fresh || editor.what === 'kind'" class="ot-form__group">
      <header class="ot-form__head">
        <h3 class="ot-form__title">{{ t(`${KEY}.kind.names`) }}</h3>
        <p class="ot-form__hint">{{ t(`${KEY}.kind.hint.${editor.mode}`) }}</p>
      </header>
      <div class="ot-form__grid">
        <AppTextField
          v-for="field in NAMES"
          :key="field.name"
          :error="editor.errors[field.name]"
          :label="t(`common.file.${field.label}`)"
          :maxlength="NAME_MAX"
          :model-value="draft[field.name]"
          v-bind="field.is"
          @update:model-value="editor.setField(field.name, $event)"
        />
        <AppSelectField
          :error="editor.errors.category"
          icon="bi bi-tags"
          :label="t(`${KEY}.kind.category`)"
          :model-value="draft.category"
          @update:model-value="editor.setField('category', $event)"
        >
          <option disabled value="">{{ t(`${KEY}.kind.chooseCategory`) }}</option>
          <option v-for="category in CATEGORIES" :key="category" :value="category">
            {{ t(`${PAGE}.categories.${category}`) }}
          </option>
        </AppSelectField>
        <AppSelectField
          :hint="t(`${KEY}.kind.ownerHint`)"
          icon="bi bi-bank"
          :label="t(`${KEY}.kind.owner`)"
          :model-value="draft.faculty_id"
          @update:model-value="editor.setField('faculty_id', $event)"
        >
          <option value="">{{ t(`${PAGE}.owner.shared`) }}</option>
          <option v-for="faculty in faculties" :key="faculty.id" :value="faculty.id">
            {{ localName(faculty) }}
          </option>
        </AppSelectField>
      </div>
      <p v-if="same" class="ot-note">
        <i class="bi bi-info-circle" aria-hidden="true"></i>{{ told('joins', same) }}
      </p>
      <p v-else-if="near" class="ot-note is-warning">
        <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>{{ told('near', near) }}
      </p>
    </section>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import AppSegments from '@/components/common/AppSegments.vue'
import AppSelectField from '@/components/common/AppSelectField.vue'
import AppTextField from '@/components/common/AppTextField.vue'
import GroupedOptions from '@/components/common/GroupedOptions.vue'
import { CATEGORIES } from '@/features/equipment/lib/equipment'
import { NAME_MAX, nearKind, sameKind } from '@/features/equipment/lib/equipmentDrafts'
import { useEquipment } from '@/features/equipment/model/composables/useEquipmentRegister'
import { useEquipmentWords } from '@/features/equipment/model/composables/useEquipmentWords'
import { groupOptions } from '@/lib/groupOptions'
import { localName } from '@/lib/names'

/**
 * What kind of thing it is: one there is already, or a new one with its two
 * names, its category and whose it is. A kind is those four, so one written
 * as another is on record is that kind, which is said before it is saved; so
 * is one that only its category or its other name tells apart.
 */
const PAGE = 'pages.equipment'
const KEY = `${PAGE}.file`
const NAMES = [
  { name: 'name_ar', label: 'nameAr', is: { rtl: true } },
  { name: 'name_en', label: 'nameEn', is: { ltr: true } },
]

const props = defineProps({ editor: { type: Object, required: true } })
const { t, locale, owner, devices } = useEquipmentWords()
const { kinds, faculties, unitsOf } = useEquipment()

const draft = computed(() => props.editor.draft)
const ways = computed(() =>
  ['there', 'fresh'].map((value) => ({ value, label: t(`${KEY}.kind.${value}`) })),
)
/** Two colleges may each have a kind of the same names: then whose it is stands beside it. */
const choices = computed(() =>
  groupOptions(kinds.value, {
    value: (kind) => kind.id,
    label: (kind) => `${kind.name} · ${owner(kind)}`,
    heading: (kind) => t(`${PAGE}.categories.${kind.category}`),
    locale: locale.value,
  }),
)
const held = (kind) => devices(unitsOf(kind.id).filter((unit) => unit.inService).length)
const chosen = computed(() =>
  props.editor.kind ? t(`${KEY}.kind.held`, { devices: held(props.editor.kind) }) : '',
)
const others = computed(() => kinds.value.filter((kind) => kind.id !== props.editor.saved?.id))
const same = computed(() => sameKind(others.value, draft.value))
const near = computed(() => nearKind(others.value, draft.value))
const told = (how, kind) =>
  t(`${KEY}.kind.${how}`, {
    name: kind.name,
    devices: held(kind),
    category: t(`${PAGE}.categories.${kind.category}`),
  })
</script>
