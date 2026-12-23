<template>
  <div class="ot-form">
    <!-- Where it sits -->
    <section class="ot-form__group">
      <header class="ot-form__head">
        <h3 class="ot-form__title">{{ t(`${KEY}.groups.parent`) }}</h3>
        <p class="ot-form__hint">{{ t(`${KEY}.groups.parentHint`) }}</p>
      </header>
      <AppSelectField
        :error="editor.errors.parent_id"
        icon="bi bi-diagram-3"
        :label="t(`${KEY}.parent`)"
        :model-value="editor.draft.parent_id"
        @update:model-value="editor.setField('parent_id', $event)"
      >
        <option value="">{{ t(`${KEY}.atTop`) }}</option>
        <option v-for="unit in parents" :key="unit.id" :value="unit.id">{{ unit.label }}</option>
      </AppSelectField>
    </section>

    <NamesGroup
      :code-hint="t(`${KEY}.codeHint.${editor.kind}`)"
      :code-max="CODE_MAX"
      :editor="editor"
      :name-max="NAME_MAX"
    />

    <!-- Where it is, and how it is reached -->
    <section class="ot-form__group">
      <header class="ot-form__head">
        <h3 class="ot-form__title">{{ t(`${KEY}.groups.reach`) }}</h3>
      </header>
      <div class="ot-form__grid">
        <BuildingField :editor="editor" />
        <AppTextField
          :error="editor.errors.email"
          icon="bi bi-envelope"
          :label="t(`${KEY}.email`)"
          ltr
          :maxlength="190"
          :model-value="editor.draft.email"
          optional
          type="email"
          @update:model-value="editor.setField('email', $event)"
        />
        <AppTextField
          :error="editor.errors.phone"
          icon="bi bi-telephone"
          :label="t(`${KEY}.phone`)"
          ltr
          :maxlength="30"
          :model-value="editor.draft.phone"
          optional
          type="tel"
          @update:model-value="editor.setField('phone', $event)"
        />
      </div>
    </section>

    <OpenSwitch
      :editor="editor"
      :hint="t(`${KEY}.openHint.${editor.kind}`)"
      :label="t(`${KEY}.open.${editor.kind}`)"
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
import { NAME_MAX } from '@/features/organization/lib/structureDrafts'
import { CODE_MAX, parentOptions } from '@/features/organization/lib/units'
import { useStructure } from '@/features/organization/model/composables/useStructureRegister'
import BuildingField from '@/features/organization/ui/components/file/BuildingField.vue'

/** An office: the one it is under, its names and code, its building, how it is reached, and whether it is open. */
const KEY = 'pages.organization.file'

const props = defineProps({ editor: { type: Object, required: true } })
const { t, locale } = useI18n()
const { units } = useStructure()

/** Any office but itself and those under it, a step in for each level. */
const parents = computed(() => parentOptions(units.value, locale.value, props.editor.saved?.id))
</script>
