<template>
  <div class="ot-form">
    <NamesGroup
      :code-hint="t(`${KEY}.codeHint.campus`)"
      :code-max="PLACE_CODE_MAX"
      :editor="editor"
      :name-max="NAME_MAX"
    />

    <!-- Where it is -->
    <section class="ot-form__group">
      <header class="ot-form__head">
        <h3 class="ot-form__title">{{ t(`${KEY}.groups.address`) }}</h3>
        <p class="ot-form__hint">{{ t(`${KEY}.groups.addressHint`) }}</p>
      </header>
      <div class="ot-form__grid">
        <AppTextField
          v-for="field in ADDRESS"
          :key="field.name"
          :label="t(`${KEY}.${field.label}`)"
          :ltr="field.ltr"
          :maxlength="ADDRESS_MAX"
          :model-value="editor.draft[field.name]"
          optional
          :rtl="!field.ltr"
          @update:model-value="editor.setField(field.name, $event)"
        />
      </div>
    </section>

    <OpenSwitch
      :editor="editor"
      :hint="t(`${KEY}.openHint.campus`)"
      :label="t(`${KEY}.open.campus`)"
    />
  </div>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import AppTextField from '@/components/common/AppTextField.vue'
import NamesGroup from '@/components/common/NamesGroup.vue'
import OpenSwitch from '@/components/common/OpenSwitch.vue'
import { ADDRESS_MAX, NAME_MAX, PLACE_CODE_MAX } from '@/features/rooms/lib/placeDrafts'

/** A campus: its names and code, its address in both languages, and whether it is open. */
const KEY = 'pages.roomsManagement.file'
const ADDRESS = [
  { name: 'address_ar', label: 'addressAr', ltr: false },
  { name: 'address_en', label: 'addressEn', ltr: true },
]

defineProps({ editor: { type: Object, required: true } })
const { t } = useI18n()
</script>
