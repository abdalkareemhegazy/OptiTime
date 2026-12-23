<template>
  <section
    ref="nest"
    class="ot-form__nest is-full"
    :aria-label="t(`${KEY}.${isNew ? 'newTitle' : 'editTitle'}`)"
  >
    <p v-if="isNew" class="ot-form__hint">{{ t(`${KEY}.calendarOnly`) }}</p>
    <div class="ot-form__grid">
      <AppTextField
        v-for="field in FIELDS"
        :key="field.name"
        :error="kinds.errors[field.name]"
        :label="t(`${KEY}.${field.label}`)"
        :ltr="field.ltr"
        :rtl="field.rtl"
        :maxlength="field.max"
        :model-value="kinds.draft[field.name]"
        :optional="field.optional"
        :placeholder="t(`${KEY}.${field.label}Placeholder`)"
        :rows="field.rows"
        @update:model-value="kinds.setField(field.name, $event)"
      />
    </div>

    <fieldset class="ot-form__set">
      <legend class="ot-field__label">{{ t(`${KEY}.audiences`) }}</legend>
      <label v-for="audience in AUDIENCES" :key="audience" class="ot-switch">
        <AppToggleSwitch
          :model-value="kinds.draft.audiences.includes(audience)"
          @update:model-value="kinds.setAudience(audience, $event)"
        />
        <span
          ><b>{{ t(`${KEY}.audience.${audience}`) }}</b></span
        >
      </label>
      <p v-if="kinds.errors.audiences" class="ot-field__error">{{ kinds.errors.audiences }}</p>
    </fieldset>

    <label class="ot-switch">
      <AppToggleSwitch
        :model-value="kinds.draft.announces"
        @update:model-value="kinds.setField('announces', $event)"
      />
      <span>
        <b>{{ t(`${KEY}.announces`) }}</b>
        <small>{{ t(`${KEY}.announcesHint`) }}</small>
      </span>
    </label>
    <label v-if="!isNew" class="ot-switch">
      <AppToggleSwitch
        :model-value="kinds.draft.is_active"
        @update:model-value="kinds.setField('is_active', $event)"
      />
      <span>
        <b>{{ t(`${KEY}.active`) }}</b>
        <small>{{ t(`${KEY}.activeHint`) }}</small>
      </span>
    </label>

    <p v-if="kinds.serverError" class="ot-note is-danger" role="alert">
      <i class="bi bi-exclamation-octagon" aria-hidden="true"></i>{{ kinds.serverError }}
    </p>
    <div class="ot-form__actions">
      <AppButton variant="quiet" @click="kinds.cancel()">{{ t(`${KEY}.cancel`) }}</AppButton>
      <AppButton icon="bi bi-check2" :loading="kinds.saving" variant="primary" @click="save">
        {{ t(`${KEY}.${isNew ? 'add' : 'save'}`) }}
      </AppButton>
    </div>
  </section>
</template>

<script setup>
import { computed, ref } from 'vue'
import AppButton from '@/components/common/AppButton.vue'
import AppTextField from '@/components/common/AppTextField.vue'
import AppToggleSwitch from '@/components/common/AppToggleSwitch.vue'
import { AUDIENCES } from '@/features/semesters/model/composables/useWindowKinds'
import { useTermWords } from '@/features/semesters/model/composables/useTermWords'
import { showFirstWrong } from '@/lib/showFirstWrong'

/**
 * A kind of window written in place, where the kinds are listed: its names,
 * what is done in it, whom it concerns, whether they are told, and, changed
 * later, whether it is still offered.
 */
const KEY = 'pages.semestersManagement.windows.kinds'
const FIELDS = [
  { name: 'name_ar', label: 'nameAr', rtl: true, max: 120, optional: false, rows: 0 },
  { name: 'name_en', label: 'nameEn', ltr: true, max: 120, optional: false, rows: 0 },
  { name: 'about_ar', label: 'aboutAr', rtl: true, max: 300, optional: true, rows: 2 },
  { name: 'about_en', label: 'aboutEn', ltr: true, max: 300, optional: true, rows: 2 },
]

const props = defineProps({
  /** The reactive object useWindowKinds returns. */
  kinds: { type: Object, required: true },
})

const { t } = useTermWords()
const nest = ref(null)
const isNew = computed(() => props.kinds.editing === 'new')

async function save() {
  await props.kinds.save()
  showFirstWrong(nest.value)
}
</script>
