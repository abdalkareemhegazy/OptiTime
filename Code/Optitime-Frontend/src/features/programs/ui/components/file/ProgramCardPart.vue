<template>
  <div class="ot-form">
    <!-- Who awards it, and what -->
    <section class="ot-form__group">
      <header class="ot-form__head">
        <h3 class="ot-form__title">{{ t(`${KEY}.groups.place`) }}</h3>
        <p class="ot-form__hint">{{ t(`${KEY}.groups.placeHint`) }}</p>
      </header>
      <AppSelectField
        :disabled="!editor.canMove"
        :error="editor.errors.department_id"
        :hint="editor.canMove ? '' : t(`${KEY}.departmentStays`)"
        icon="bi bi-diagram-3"
        :label="t('pages.programs.facts.department')"
        :model-value="editor.draft.department_id"
        @update:model-value="editor.setField('department_id', $event)"
      >
        <option value="">{{ t(`${KEY}.chooseDepartment`) }}</option>
        <GroupedOptions :groups="departments" />
      </AppSelectField>
      <div class="ot-field">
        <span class="ot-field__label">{{ t(`${KEY}.degree`) }}</span>
        <AppChoiceCards
          :label="t(`${KEY}.degree`)"
          :model-value="editor.draft.degree_level"
          :options="degrees"
          @update:model-value="editor.setField('degree_level', $event)"
        />
      </div>
    </section>

    <!-- What it is called -->
    <section class="ot-form__group">
      <header class="ot-form__head">
        <h3 class="ot-form__title">{{ t(`${KEY}.groups.names`) }}</h3>
        <p v-if="editor.mode === 'create'" class="ot-form__hint">
          {{ t(`${KEY}.groups.namesHint`) }}
        </p>
      </header>
      <div class="ot-form__grid">
        <AppTextField
          :error="editor.errors.name_ar"
          :label="t(`${KEY}.nameAr`)"
          :maxlength="MAX_NAME"
          :model-value="editor.draft.name_ar"
          @update:model-value="editor.setField('name_ar', $event)"
        />
        <AppTextField
          :error="editor.errors.name_en"
          :label="t(`${KEY}.nameEn`)"
          ltr
          :maxlength="MAX_NAME"
          :model-value="editor.draft.name_en"
          @update:model-value="editor.setField('name_en', $event)"
        />
        <AppTextField
          :error="editor.errors.code"
          :hint="t(`${KEY}.codeHint`)"
          icon="bi bi-upc"
          :label="t('pages.programs.facts.code')"
          ltr
          :maxlength="CODE_MAX"
          :model-value="editor.draft.code"
          spellcheck="false"
          @update:model-value="editor.setField('code', $event)"
        />
      </div>
    </section>

    <!-- How its students are marked, and whether it takes new ones -->
    <section class="ot-form__group">
      <header class="ot-form__head">
        <h3 class="ot-form__title">{{ t(`${KEY}.groups.students`) }}</h3>
      </header>
      <div class="ot-form__grid">
        <AppSelectField
          :hint="t(`${KEY}.schemeHint`)"
          icon="bi bi-award"
          :label="t('pages.programs.facts.scheme')"
          :model-value="editor.draft.grading_scheme_id"
          @update:model-value="editor.setField('grading_scheme_id', $event)"
        >
          <option v-for="scheme in choices" :key="scheme.value" :value="scheme.value">
            {{ scheme.label }}
          </option>
        </AppSelectField>
      </div>
      <label class="ot-switch">
        <AppToggleSwitch
          :model-value="editor.draft.is_active"
          @update:model-value="editor.setField('is_active', $event)"
        />
        <span>
          <b>{{ t(`${KEY}.open`) }}</b>
          <small>{{ t('pages.programs.details.closeHint') }}</small>
        </span>
      </label>
    </section>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppChoiceCards from '@/components/common/AppChoiceCards.vue'
import AppSelectField from '@/components/common/AppSelectField.vue'
import AppTextField from '@/components/common/AppTextField.vue'
import AppToggleSwitch from '@/components/common/AppToggleSwitch.vue'
import GroupedOptions from '@/components/common/GroupedOptions.vue'
import { CODE_MAX, DEGREES, DEGREE_ICONS, MAX_NAME } from '@/features/programs/lib/programRules'
import { localName } from '@/lib/names'

/** What a programme is: the department that awards it, its degree, its names and code, its scheme, and whether it is open. */
const KEY = 'pages.programs.file'

const props = defineProps({
  editor: { type: Object, required: true },
  faculties: { type: Array, default: () => [] },
  schemes: { type: Array, default: () => [] },
})

const { t } = useI18n()

const departments = computed(() =>
  props.faculties.map((faculty) => ({
    label: localName(faculty),
    options: faculty.departments.map((one) => ({ value: one.id, label: localName(one) })),
  })),
)
const degrees = computed(() =>
  DEGREES.map((value) => ({
    value,
    icon: DEGREE_ICONS[value],
    label: t(`pages.programs.degree.${value}`),
  })),
)
/** The default one is no scheme of its own: it follows whichever is the default. */
const choices = computed(() =>
  props.schemes.map((scheme) => ({
    value: scheme.is_default ? '' : scheme.id,
    label: t(`${KEY}.${scheme.is_default ? 'defaultScheme' : 'scheme'}`, {
      name: localName(scheme),
      mark: Number(scheme.pass_mark),
    }),
  })),
)
</script>
