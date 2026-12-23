<template>
  <div class="ot-form">
    <NamesGroup
      code-optional
      :code-hint="t(`${KEY}.codeHint.room`)"
      :code-max="ROOM_CODE_MAX"
      :editor="editor"
      :hint="t(`${KEY}.roomNamesHint`)"
      :name-max="ROOM_NAME_MAX"
    />

    <!-- What kind it is, and whose -->
    <section class="ot-form__group">
      <header class="ot-form__head">
        <h3 class="ot-form__title">{{ t(`${KEY}.groups.kind`) }}</h3>
        <p class="ot-form__hint">{{ t(`${KEY}.groups.kindHint`) }}</p>
      </header>
      <div class="ot-form__grid">
        <RoomTypeField class="is-full" :editor="editor" />
        <AppSelectField
          icon="bi bi-bank"
          :label="t(`${KEY}.faculty`)"
          :model-value="editor.draft.faculty_id"
          @update:model-value="editor.setField('faculty_id', $event)"
        >
          <option value="">{{ t(`${PAGE}.owner.shared`) }}</option>
          <option v-for="faculty in faculties" :key="faculty.id" :value="faculty.id">
            {{ localName(faculty) }}
          </option>
        </AppSelectField>
        <AppSelectField
          :error="editor.errors.department_id"
          :hint="t(`${KEY}.departmentHint`)"
          icon="bi bi-diagram-2"
          :label="t(`${KEY}.department`)"
          :model-value="editor.draft.department_id"
          optional
          @update:model-value="editor.setField('department_id', $event)"
        >
          <option value="">{{ t(`${KEY}.noDepartment`) }}</option>
          <GroupedOptions :groups="departments" />
        </AppSelectField>
      </div>
    </section>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppSelectField from '@/components/common/AppSelectField.vue'
import GroupedOptions from '@/components/common/GroupedOptions.vue'
import NamesGroup from '@/components/common/NamesGroup.vue'
import { ROOM_CODE_MAX, ROOM_NAME_MAX } from '@/features/rooms/lib/roomDrafts'
import { usePlaces } from '@/features/rooms/model/composables/usePlacesRegister'
import RoomTypeField from '@/features/rooms/ui/components/file/RoomTypeField.vue'
import { groupOptions } from '@/lib/groupOptions'
import { localName } from '@/lib/names'

/**
 * A room: its names and code, its kind under its family, and whose it is:
 * shared by every faculty, a faculty's, or first a department's.
 */
const PAGE = 'pages.roomsManagement'
const KEY = `${PAGE}.file`

const props = defineProps({ editor: { type: Object, required: true } })
const { t, locale } = useI18n()
const { faculties } = usePlaces()

/** The departments of its faculty, or of every faculty under its name; a closed one only where it already is. */
const departments = computed(() =>
  groupOptions(
    faculties.value
      .filter(
        (faculty) => !props.editor.draft.faculty_id || faculty.id === props.editor.draft.faculty_id,
      )
      .flatMap((faculty) =>
        faculty.departments
          .filter(
            (department) =>
              department.is_active || department.id === props.editor.draft.department_id,
          )
          .map((department) => ({ ...department, faculty })),
      ),
    {
      value: (department) => department.id,
      label: (department) => localName(department),
      heading: (department) => localName(department.faculty),
      locale: locale.value,
    },
  ),
)
</script>
