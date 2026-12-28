<template>
  <div class="ot-form">
    <section class="ot-form__group">
      <header class="ot-form__head">
        <h3 class="ot-form__title">{{ t(`${KEY}.groups.office`) }}</h3>
        <p class="ot-form__hint">{{ t(`${KEY}.groups.officeHint`) }}</p>
      </header>
      <AppTextField
        :error="editor.errors.office_location"
        icon="bi bi-geo-alt"
        :label="t('pages.teachingProfile.fields.officeLocation')"
        :maxlength="150"
        :model-value="editor.draft.office_location"
        optional
        :placeholder="t('pages.teachingProfile.fields.officeLocationPlaceholder')"
        @update:model-value="editor.setField('office_location', $event)"
      />
      <OfficeHoursEditor
        :days="editor.days"
        :disabled="editor.saving || editor.reading"
        :slots="editor.draft.office_hours"
        @add="editor.addSlot()"
        @change="(index, field, value) => editor.changeSlot(index, { [field]: value })"
        @remove="editor.removeSlot($event)"
      />
      <p v-if="editor.errors.office_hours" class="ot-note is-danger">
        {{ editor.errors.office_hours }}
      </p>
    </section>
  </div>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import AppTextField from '@/components/common/AppTextField.vue'
import OfficeHoursEditor from '@/features/instructors/ui/components/OfficeHoursEditor.vue'

/** Where a teacher's office is, and when they are in it, or online, for their students. */
const KEY = 'pages.teachers.file'

defineProps({ editor: { type: Object, required: true } })
const { t } = useI18n()
</script>
