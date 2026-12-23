<template>
  <section class="ot-form__group">
    <header class="ot-form__head">
      <h3 class="ot-form__title">{{ t(`${KEY}.sections.identity`) }}</h3>
      <p class="ot-form__hint">{{ t(`${KEY}.sections.identityHint`) }}</p>
    </header>
    <p v-if="editor.mode === 'create'" class="ot-note">
      <i class="bi bi-magic" aria-hidden="true"></i>{{ t(`${KEY}.suggested`) }}
    </p>
    <div class="ot-form__grid">
      <AppSelectField
        :error="editor.errors.academic_year_id"
        :hint="yearHint"
        icon="bi bi-calendar3"
        :label="t(`${KEY}.fields.academicYear`)"
        :model-value="editor.draft.academic_year_id"
        @update:model-value="editor.setField('academic_year_id', $event)"
      >
        <option value="" disabled>{{ t(`${KEY}.fields.chooseYear`) }}</option>
        <option v-for="year in years" :key="year.id" :value="year.id">
          {{ year.is_current ? t(`${KEY}.fields.yearCurrent`, { code: year.code }) : year.code }}
        </option>
      </AppSelectField>
      <div class="ot-field">
        <span class="ot-field__label">{{ t(`${KEY}.fields.type`) }}</span>
        <AppSegments
          :label="t(`${KEY}.fields.type`)"
          :model-value="editor.draft.type"
          :options="types"
          @update:model-value="editor.setField('type', $event)"
        />
      </div>
      <AppTextField
        v-for="name in NAMES"
        :key="name.field"
        :error="editor.errors[name.field]"
        :label="t(`${KEY}.fields.${name.label}`)"
        :ltr="name.ltr"
        :rtl="name.rtl"
        :maxlength="MAX_NAME_LENGTH"
        :model-value="editor.draft[name.field]"
        @update:model-value="editor.setField(name.field, $event)"
      />
      <AppTextField
        :error="editor.errors.code"
        :hint="t(`${KEY}.fields.codeHint`)"
        icon="bi bi-upc-scan"
        :label="t(`${KEY}.fields.code`)"
        ltr
        :maxlength="50"
        :model-value="editor.draft.code"
        @update:model-value="editor.setField('code', $event)"
      />
    </div>
  </section>

  <section class="ot-form__group">
    <header class="ot-form__head">
      <h3 class="ot-form__title">{{ t(`${KEY}.sections.current`) }}</h3>
      <p class="ot-form__hint">{{ t(`${KEY}.sections.currentHint`) }}</p>
    </header>
    <label class="ot-switch">
      <AppToggleSwitch
        :model-value="editor.draft.is_active"
        @update:model-value="editor.setField('is_active', $event)"
      />
      <span
        ><b>{{ t(`${KEY}.fields.isCurrent`) }}</b></span
      >
    </label>
  </section>
</template>

<script setup>
import { computed } from 'vue'
import AppSegments from '@/components/common/AppSegments.vue'
import AppSelectField from '@/components/common/AppSelectField.vue'
import AppTextField from '@/components/common/AppTextField.vue'
import AppToggleSwitch from '@/components/common/AppToggleSwitch.vue'
import { MAX_NAME_LENGTH } from '@/features/semesters/lib/semesterCalendar'
import { useSemestersStore } from '@/features/semesters/model/stores/semesters.store'
import { useTermWords } from '@/features/semesters/model/composables/useTermWords'
import { SEMESTER_TYPES } from '@/lib/semesters'

/** What a term is: the year it belongs to, its kind, its two names and its code; and whether it is the current term. */
const M = 'pages.semestersManagement'
const KEY = `${M}.editor`
const NAMES = [
  { field: 'name_ar', label: 'nameAr', rtl: true },
  { field: 'name_en', label: 'nameEn', ltr: true },
]

const props = defineProps({
  /** The reactive object useSemesterEditor returns. */
  editor: { type: Object, required: true },
})

const { t, range } = useTermWords()
const store = useSemestersStore()

const years = computed(() =>
  [...store.years].sort((a, b) => b.starts_on.localeCompare(a.starts_on)),
)
const types = computed(() =>
  SEMESTER_TYPES.map((type) => ({ value: type, label: t(`${M}.types.${type}`) })),
)
const yearHint = computed(() => {
  const { year } = props.editor
  return year ? range(year.starts_on, year.ends_on) : ''
})
</script>
