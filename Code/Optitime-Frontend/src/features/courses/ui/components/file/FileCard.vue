<template>
  <div class="ot-form">
    <!-- What the course is called, and where it belongs -->
    <section class="ot-form__group">
      <header class="ot-form__head">
        <h3 class="ot-form__title">{{ t(`${KEY}.sections.identity`) }}</h3>
        <p class="ot-form__hint">{{ t(`${KEY}.sections.identityHint`) }}</p>
      </header>
      <div class="ot-form__grid">
        <AppTextField
          :error="editor.errors.code"
          :hint="t(`${KEY}.fields.codeHint`)"
          icon="bi bi-upc"
          :label="t(`${KEY}.fields.code`)"
          ltr
          :model-value="editor.draft.code"
          :placeholder="t(`${KEY}.fields.codePlaceholder`)"
          spellcheck="false"
          @update:model-value="editor.setField('code', $event)"
        />
        <AppSelectField
          icon="bi bi-bank"
          :label="t(`${KEY}.fields.faculty`)"
          :model-value="editor.draft.faculty_id"
          @update:model-value="editor.setField('faculty_id', $event)"
        >
          <option value="">{{ t(`${KEY}.fields.anyFaculty`) }}</option>
          <option v-for="faculty in faculties" :key="faculty.id" :value="faculty.id">
            {{ localName(faculty, locale) }}
          </option>
        </AppSelectField>
        <AppSelectField
          class="is-full"
          :error="editor.errors.department_id"
          icon="bi bi-diagram-3"
          :label="t(`${KEY}.fields.department`)"
          :model-value="editor.draft.department_id"
          @update:model-value="editor.setField('department_id', $event)"
        >
          <option value="">{{ t(`${KEY}.fields.chooseDepartment`) }}</option>
          <GroupedOptions :groups="departmentGroups" />
        </AppSelectField>
        <AppTextField
          :error="editor.errors.name_ar"
          :label="t(`${KEY}.fields.nameAr`)"
          :maxlength="MAX_NAME"
          :model-value="editor.draft.name_ar"
          :placeholder="t(`${KEY}.fields.nameArPlaceholder`)"
          @update:model-value="editor.setField('name_ar', $event)"
        />
        <AppTextField
          :error="editor.errors.name_en"
          :label="t(`${KEY}.fields.nameEn`)"
          ltr
          :maxlength="MAX_NAME"
          :model-value="editor.draft.name_en"
          :placeholder="t(`${KEY}.fields.nameEnPlaceholder`)"
          @update:model-value="editor.setField('name_en', $event)"
        />
      </div>
    </section>

    <!-- What kind of course it is, and how it is graded -->
    <section class="ot-form__group">
      <header class="ot-form__head">
        <h3 class="ot-form__title">{{ t(`${KEY}.sections.nature`) }}</h3>
        <p class="ot-form__hint">{{ t(`${KEY}.sections.natureHint`) }}</p>
      </header>

      <AppChoiceCards
        :label="t(`${KEY}.fields.category`)"
        :model-value="editor.draft.category"
        :options="kinds"
        @update:model-value="editor.setField('category', $event)"
      />
      <p v-if="editor.errors.category" class="ot-field__error" role="alert">
        <i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i>{{ editor.errors.category }}
      </p>

      <div class="ot-form__grid">
        <AppSelectField
          :error="editor.errors.level"
          :hint="t(`${KEY}.fields.levelHint`)"
          icon="bi bi-signpost-2"
          :label="t(`${KEY}.fields.level`)"
          :model-value="String(editor.draft.level ?? '')"
          @update:model-value="editor.setField('level', $event)"
        >
          <option value="">{{ t(`${KEY}.fields.noLevel`) }}</option>
          <option v-for="year in years" :key="year" :value="String(year)">
            {{ t(`${KEY}.fields.levelOption`, { year }) }}
          </option>
        </AppSelectField>

        <div class="ot-field">
          <span class="ot-field__label">{{ t(`${KEY}.fields.grading`) }}</span>
          <AppSegments
            class="grading"
            :label="t(`${KEY}.fields.grading`)"
            :model-value="editor.draft.grading_mode"
            :options="gradings"
            @update:model-value="editor.setField('grading_mode', $event)"
          />
          <p class="ot-field__help">{{ t(`${KEY}.gradingHints.${editor.draft.grading_mode}`) }}</p>
        </div>
      </div>

      <label class="ot-switch">
        <AppToggleSwitch
          :model-value="editor.draft.is_repeatable"
          @update:model-value="editor.setField('is_repeatable', $event)"
        />
        <span>
          <b>{{ t(`${KEY}.fields.repeatable`) }}</b>
          <small>{{ t(`${KEY}.fields.repeatableHint`) }}</small>
        </span>
      </label>
    </section>

    <!-- Who may take it -->
    <section class="ot-form__group">
      <header class="ot-form__head">
        <h3 class="ot-form__title">{{ t(`${KEY}.sections.audience`) }}</h3>
        <p class="ot-form__hint">
          {{ t(`${KEY}.sections.audienceHint`) }}
          <template v-if="editor.programmeYears">
            {{ t(`${KEY}.fields.programmeYears`, { count: editor.programmeYears }) }}
          </template>
        </p>
      </header>
      <div class="ot-form__grid">
        <AppTextField
          v-for="field in YEAR_FIELDS"
          :key="field.name"
          :error="editor.errors[field.name]"
          :icon="field.icon"
          inputmode="numeric"
          :label="t(`${KEY}.fields.${field.label}`)"
          ltr
          :model-value="String(editor.draft[field.name] ?? '')"
          optional
          :placeholder="t(`${KEY}.fields.anyYear`)"
          maxlength="2"
          type="number"
          @update:model-value="editor.setField(field.name, $event)"
        />
      </div>
    </section>

    <!-- What it is about -->
    <section class="ot-form__group">
      <header class="ot-form__head">
        <h3 class="ot-form__title">{{ t(`${PAGE}.register.card.description`) }}</h3>
      </header>
      <div class="ot-form__grid">
        <AppTextField
          v-for="field in DESCRIPTIONS"
          :key="field.name"
          :error="editor.errors[field.name]"
          :label="t(`${KEY}.fields.${field.label}`)"
          :ltr="field.ltr"
          :maxlength="MAX_DESCRIPTION"
          :model-value="editor.draft[field.name]"
          optional
          :placeholder="t(`${KEY}.fields.descriptionPlaceholder`)"
          :rows="4"
          @update:model-value="editor.setField(field.name, $event)"
        />
      </div>
    </section>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppChoiceCards from '@/components/common/AppChoiceCards.vue'
import AppSegments from '@/components/common/AppSegments.vue'
import AppSelectField from '@/components/common/AppSelectField.vue'
import AppTextField from '@/components/common/AppTextField.vue'
import AppToggleSwitch from '@/components/common/AppToggleSwitch.vue'
import GroupedOptions from '@/components/common/GroupedOptions.vue'
import {
  CATEGORIES,
  GRADING_MODES,
  MAX_DESCRIPTION,
  MAX_LEVEL,
  MAX_NAME,
} from '@/features/courses/lib/courseRules'
import { localName } from '@/lib/names'
import { useOptionGroups } from '@/lib/useOptionGroups'

/** The course's card: its code and names and department, its kind and grading, who may take it, what it is about. */
const KEY = 'pages.coursesManagement.editor'
const PAGE = 'pages.coursesManagement'
const KIND_ICONS = {
  theoretical: 'bi bi-easel2',
  practical: 'bi bi-pc-display-horizontal',
  mixed: 'bi bi-layers',
}
const YEAR_FIELDS = [
  { name: 'min_student_year_level', label: 'minYear', icon: 'bi bi-arrow-down-short' },
  { name: 'max_student_year_level', label: 'maxYear', icon: 'bi bi-arrow-up-short' },
]
const DESCRIPTIONS = [
  { name: 'description_ar', label: 'descriptionAr', ltr: false },
  { name: 'description_en', label: 'descriptionEn', ltr: true },
]

const props = defineProps({
  editor: { type: Object, required: true },
  faculties: { type: Array, default: () => [] },
})

const { t, locale } = useI18n()

const kinds = computed(() =>
  CATEGORIES.map((value) => ({
    value,
    icon: KIND_ICONS[value],
    label: t(`${PAGE}.categories.${value}`),
    hint: t(`${KEY}.categoryHints.${value}`),
  })),
)
const gradings = computed(() =>
  GRADING_MODES.map((value) => ({ value, label: t(`${PAGE}.grading.${value}`) })),
)

/** The departments under their college, as every department list shows them. */
const { groupChoices } = useOptionGroups()
const departmentGroups = computed(() =>
  groupChoices(props.editor.departmentOptions, {
    value: (option) => option.id,
    label: (option) => localName(option.entity, locale.value),
    heading: (option) => localName(option.faculty, locale.value),
  }),
)

/** The years a course can be meant for: its programme's, or up to the most there are. */
const years = computed(() => {
  const most = Math.min(MAX_LEVEL, Math.max(props.editor.programmeYears || 0, 6))
  return Array.from({ length: most }, (_, index) => index + 1)
})
</script>

<style scoped>
.grading {
  justify-self: start;
}
</style>
