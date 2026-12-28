<template>
  <div class="ot-form">
    <!-- Who they are, and what they sign in with -->
    <section class="ot-form__group">
      <header class="ot-form__head">
        <h3 class="ot-form__title">{{ t(`${KEY}.groups.who`) }}</h3>
        <p class="ot-form__hint">{{ t(`${KEY}.groups.whoHint`) }}</p>
      </header>
      <AppTextField
        :error="editor.errors.full_name"
        :label="t(`${KEY}.name`)"
        :maxlength="150"
        :model-value="editor.draft.full_name"
        @update:model-value="editor.setField('full_name', $event)"
      />
      <div class="ot-form__grid">
        <AppTextField
          autocomplete="off"
          :error="editor.errors.email"
          icon="bi bi-envelope"
          :label="t(`${KEY}.email`)"
          ltr
          :maxlength="190"
          :model-value="editor.draft.email"
          type="email"
          @update:model-value="editor.setField('email', $event)"
        />
        <AppTextField
          :error="editor.errors.employee_number"
          :hint="t(`${KEY}.numberHint`)"
          icon="bi bi-upc"
          :label="t(`${KEY}.number`)"
          ltr
          :maxlength="30"
          :model-value="editor.draft.employee_number"
          optional
          spellcheck="false"
          @update:model-value="editor.setField('employee_number', $event)"
        />
      </div>
      <AppTextField
        autocomplete="new-password"
        :error="editor.errors.password"
        :hint="t(`${KEY}.${editor.mode === 'create' ? 'passwordHint' : 'passwordKeep'}`)"
        icon="bi bi-key"
        :label="t(`${KEY}.${editor.mode === 'create' ? 'password' : 'newPassword'}`)"
        ltr
        :model-value="editor.draft.password"
        :optional="editor.mode !== 'create'"
        type="password"
        @update:model-value="editor.setField('password', $event)"
      />
    </section>

    <!-- Where they teach -->
    <section class="ot-form__group">
      <header class="ot-form__head">
        <h3 class="ot-form__title">{{ t(`${KEY}.groups.where`) }}</h3>
      </header>
      <AppSelectField
        icon="bi bi-diagram-3"
        :label="t(`${KEY}.department`)"
        :model-value="editor.draft.department_id"
        @update:model-value="editor.setField('department_id', $event)"
      >
        <option value="">{{ t(`${KEY}.noDepartment`) }}</option>
        <GroupedOptions :groups="departments" />
      </AppSelectField>
      <!-- Whoever does not keep the teaching profile still gives a new teacher these. -->
      <template v-if="!hasTeaching">
        <SpecializationField :editor="editor" />
        <HoursFields :editor="editor" />
      </template>
      <label class="ot-switch">
        <AppToggleSwitch
          :model-value="editor.draft.is_active"
          @update:model-value="editor.setField('is_active', $event)"
        />
        <span>
          <b>{{ t(`${KEY}.active`) }}</b>
          <small>{{ t(`${KEY}.activeHint`) }}</small>
        </span>
      </label>
    </section>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppSelectField from '@/components/common/AppSelectField.vue'
import AppTextField from '@/components/common/AppTextField.vue'
import AppToggleSwitch from '@/components/common/AppToggleSwitch.vue'
import GroupedOptions from '@/components/common/GroupedOptions.vue'
import { useTeachersStore } from '@/features/instructors/model/stores/teachers.store'
import HoursFields from '@/features/instructors/ui/components/file/HoursFields.vue'
import SpecializationField from '@/features/instructors/ui/components/file/SpecializationField.vue'
import { localName } from '@/lib/names'

/** A teacher's account: their name, what they sign in with, their department, and whether it is on. */
const KEY = 'pages.teachers.file'

const props = defineProps({ editor: { type: Object, required: true } })

const { t } = useI18n()
const store = useTeachersStore()
const hasTeaching = computed(() => props.editor.parts.includes('teaching'))
const departments = computed(() =>
  store.faculties.map((faculty) => ({
    label: localName(faculty),
    options: faculty.departments.map((one) => ({ value: one.id, label: localName(one) })),
  })),
)
</script>
