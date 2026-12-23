<template>
  <div class="ot-form">
    <!-- The faculty it is in -->
    <section class="ot-form__group">
      <header class="ot-form__head">
        <h3 class="ot-form__title">{{ t(`${KEY}.groups.faculty`) }}</h3>
      </header>
      <AppSelectField
        :error="editor.errors.faculty_id"
        icon="bi bi-bank"
        :label="t(`${KEY}.faculty`)"
        :model-value="editor.draft.faculty_id"
        @update:model-value="editor.setField('faculty_id', $event)"
      >
        <option value="">{{ t(`${KEY}.chooseFaculty`) }}</option>
        <option v-for="faculty in choices" :key="faculty.value" :value="faculty.value">
          {{ faculty.label }}
        </option>
      </AppSelectField>
      <p v-if="editor.moving" class="ot-note">
        <i class="bi bi-info-circle" aria-hidden="true"></i>{{ t(`${KEY}.moving`) }}
      </p>
    </section>

    <NamesGroup
      :code-hint="t(`${KEY}.codeHint.${editor.kind}`)"
      :code-max="4"
      :editor="editor"
      :name-max="NAME_MAX"
    />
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
import NamesGroup from '@/components/common/NamesGroup.vue'
import OpenSwitch from '@/components/common/OpenSwitch.vue'
import { NAME_MAX } from '@/features/organization/lib/structureDrafts'
import { useStructure } from '@/features/organization/model/composables/useStructureRegister'
import { localName } from '@/lib/names'

/** A department: the faculty it is in, its names and code, and whether it is open. */
const KEY = 'pages.organization.file'

const props = defineProps({ editor: { type: Object, required: true } })
const { t } = useI18n()
const { faculties } = useStructure()

/** A closed faculty takes no new department; one already in it stays where it is. */
const choices = computed(() =>
  faculties.value
    .filter((faculty) => faculty.is_active || faculty.id === props.editor.saved?.faculty_id)
    .map((faculty) => ({ value: faculty.id, label: `${faculty.code} · ${localName(faculty)}` })),
)
</script>
