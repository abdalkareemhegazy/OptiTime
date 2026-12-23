<template>
  <section
    ref="nest"
    class="ot-form__nest"
    :aria-label="t(`${KEY}.${holidays.draft.id ? 'editTitle' : 'newTitle'}`)"
  >
    <div class="ot-form__grid">
      <AppTextField
        v-for="name in NAMES"
        :key="name.field"
        :error="holidays.errors[name.field]"
        :label="t(`${KEY}.${name.label}`)"
        :ltr="name.ltr"
        :rtl="name.rtl"
        :model-value="holidays.draft[name.field]"
        :placeholder="t(`${KEY}.${name.label}Placeholder`)"
        @update:model-value="holidays.setField(name.field, $event)"
      />
      <AppTextField
        v-for="day in DAYS"
        :key="day.field"
        :error="holidays.errors[day.field]"
        :label="t(`${KEY}.${day.label}`)"
        :model-value="holidays.draft[day.field]"
        type="date"
        @update:model-value="holidays.setField(day.field, $event)"
      />
    </div>
    <p v-if="holidays.length" class="ot-form__hint">
      {{ counted('pages.semestersManagement.days', holidays.length) }}
    </p>
    <div class="ot-field">
      <span class="ot-field__label">{{ t(`${KEY}.category`) }}</span>
      <AppSegments
        :label="t(`${KEY}.category`)"
        :model-value="holidays.draft.category"
        :options="categories"
        @update:model-value="holidays.setField('category', $event)"
      />
    </div>
    <fieldset class="ot-form__set">
      <legend class="ot-field__label">{{ t(`${KEY}.affects`) }}</legend>
      <label v-for="what in STOPS" :key="what" class="ot-switch">
        <AppToggleSwitch
          :model-value="holidays.draft[`affects_${what}`]"
          @update:model-value="holidays.setField(`affects_${what}`, $event)"
        />
        <span
          ><b>{{ t(`${M}.holidays.affects.${what}`) }}</b></span
        >
      </label>
      <p v-if="holidays.errors.affects" class="ot-field__error">{{ holidays.errors.affects }}</p>
    </fieldset>
    <p v-if="holidays.serverError" class="ot-note is-danger" role="alert">
      <i class="bi bi-exclamation-octagon" aria-hidden="true"></i>{{ holidays.serverError }}
    </p>
    <div class="ot-form__actions">
      <AppButton variant="quiet" @click="holidays.cancelForm()">{{ t(`${KEY}.cancel`) }}</AppButton>
      <AppButton icon="bi bi-check2" :loading="holidays.saving" variant="primary" @click="save">
        {{ t(`${KEY}.${holidays.draft.id ? 'save' : 'add'}`) }}
      </AppButton>
    </div>
  </section>
</template>

<script setup>
import { computed, ref } from 'vue'
import AppButton from '@/components/common/AppButton.vue'
import AppSegments from '@/components/common/AppSegments.vue'
import AppTextField from '@/components/common/AppTextField.vue'
import AppToggleSwitch from '@/components/common/AppToggleSwitch.vue'
import { useTermWords } from '@/features/semesters/model/composables/useTermWords'
import { showFirstWrong } from '@/lib/showFirstWrong'

/** A holiday written in place, in the year's list: its names, its days, its kind, and what it stops. */
const M = 'pages.semestersManagement'
const KEY = `${M}.holidays.form`
const NAMES = [
  { field: 'name_ar', label: 'nameAr', rtl: true },
  { field: 'name_en', label: 'nameEn', ltr: true },
]
const DAYS = [
  { field: 'starts_on', label: 'startsOn' },
  { field: 'ends_on', label: 'endsOn' },
]
const STOPS = ['classes', 'exams', 'staff']

const props = defineProps({
  /** The reactive object useHolidays returns. */
  holidays: { type: Object, required: true },
})

const { t, counted } = useTermWords()
const nest = ref(null)

async function save() {
  await props.holidays.save()
  showFirstWrong(nest.value)
}
const categories = computed(() =>
  ['official', 'institutional', 'break'].map((value) => ({
    value,
    label: t(`${M}.holidays.categories.${value}`),
  })),
)
</script>
