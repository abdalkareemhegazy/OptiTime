<template>
  <div class="ot-form">
    <NamesGroup
      :code-hint="t(`${KEY}.codeHint.${editor.kind}`)"
      :code-max="FACULTY_CODE_MAX"
      :editor="editor"
      :name-max="NAME_MAX"
    />

    <!-- How it is told apart -->
    <section class="ot-form__group">
      <header class="ot-form__head">
        <h3 class="ot-form__title">{{ t(`${KEY}.groups.look`) }}</h3>
        <p class="ot-form__hint">{{ t(`${KEY}.groups.lookHint`) }}</p>
      </header>
      <AppSwatchPicker
        :custom-label="t(`${KEY}.customColor`)"
        :label="t(`${KEY}.color`)"
        :model-value="editor.draft.color"
        :palette="ORG_PALETTE"
        @update:model-value="editor.setField('color', $event)"
      />
    </section>

    <!-- How long its students study, and where it is -->
    <section class="ot-form__group">
      <header class="ot-form__head">
        <h3 class="ot-form__title">{{ t(`${KEY}.groups.study`) }}</h3>
        <p class="ot-form__hint">{{ t(`${KEY}.groups.studyHint`) }}</p>
      </header>
      <div class="ot-form__grid">
        <AppTextField
          :error="editor.errors.studying_level"
          icon="bi bi-calendar3"
          :label="t(`${KEY}.years`)"
          ltr
          :maxlength="2"
          :model-value="String(editor.draft.studying_level)"
          type="number"
          @update:model-value="editor.setField('studying_level', $event)"
        />
        <AppTextField
          :error="editor.errors.graduation_hours"
          :hint="t(`${KEY}.hoursHint`)"
          icon="bi bi-hourglass-split"
          :label="t(`${KEY}.hours`)"
          ltr
          :maxlength="3"
          :model-value="String(editor.draft.graduation_hours)"
          type="number"
          @update:model-value="editor.setField('graduation_hours', $event)"
        />
        <BuildingField :editor="editor" />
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
import { useI18n } from 'vue-i18n'
import AppSwatchPicker from '@/components/common/AppSwatchPicker.vue'
import AppTextField from '@/components/common/AppTextField.vue'
import NamesGroup from '@/components/common/NamesGroup.vue'
import OpenSwitch from '@/components/common/OpenSwitch.vue'
import { ORG_PALETTE } from '@/features/organization/lib/orgStructure'
import { FACULTY_CODE_MAX, NAME_MAX } from '@/features/organization/lib/structureDrafts'
import BuildingField from '@/features/organization/ui/components/file/BuildingField.vue'

/** A faculty: its names and code, its colour, how long its students study, its building, and whether it is open. */
const KEY = 'pages.organization.file'

defineProps({ editor: { type: Object, required: true } })
const { t } = useI18n()
</script>
