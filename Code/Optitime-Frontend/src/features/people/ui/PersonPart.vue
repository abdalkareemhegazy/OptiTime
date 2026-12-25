<template>
  <div class="ot-form">
    <p v-if="reading" class="ot-note">
      <i class="bi bi-hourglass-split" aria-hidden="true"></i>{{ t(`${KEY}.reading`) }}
    </p>

    <!-- How they are reached -->
    <section class="ot-form__group">
      <header class="ot-form__head">
        <h3 class="ot-form__title">{{ t(`${KEY}.groups.contact`) }}</h3>
        <p class="ot-form__hint">{{ t(`${KEY}.groups.contactHint`) }}</p>
      </header>
      <div class="ot-form__grid">
        <AppTextField
          v-for="field in ['phone', 'second_phone']"
          :key="field"
          autocomplete="off"
          :error="errorOf(field)"
          icon="bi bi-telephone"
          inputmode="tel"
          :label="t(`${KEY}.fields.${field}`)"
          ltr
          :maxlength="25"
          :model-value="draft[field]"
          optional
          @update:model-value="set(field, $event)"
        />
      </div>
      <AppTextField
        :error="errorOf('personal_email')"
        icon="bi bi-envelope-at"
        :label="t(`${KEY}.fields.personal_email`)"
        ltr
        :maxlength="LIMITS.email"
        :model-value="draft.personal_email"
        optional
        type="email"
        @update:model-value="set('personal_email', $event)"
      />
    </section>

    <!-- Where home is -->
    <section class="ot-form__group">
      <header class="ot-form__head">
        <h3 class="ot-form__title">{{ t(`${KEY}.groups.home`) }}</h3>
      </header>
      <div class="ot-form__grid">
        <AppSelectField
          icon="bi bi-globe2"
          :label="t(`${KEY}.fields.address_country`)"
          :model-value="draft.address_country"
          @update:model-value="set('address_country', $event)"
        >
          <option value="">{{ t(`${KEY}.none`) }}</option>
          <GroupedOptions :groups="countries" />
        </AppSelectField>
        <AppTextField
          :error="errorOf('address_city')"
          :label="t(`${KEY}.fields.address_city`)"
          :maxlength="LIMITS.city"
          :model-value="draft.address_city"
          optional
          @update:model-value="set('address_city', $event)"
        />
      </div>
      <AppTextField
        :error="errorOf('address_line')"
        icon="bi bi-house"
        :label="t(`${KEY}.fields.address_line`)"
        :maxlength="LIMITS.line"
        :model-value="draft.address_line"
        optional
        :placeholder="t(`${KEY}.linePlaceholder`)"
        @update:model-value="set('address_line', $event)"
      />
    </section>

    <!-- Whom to call -->
    <section class="ot-form__group">
      <header class="ot-form__head">
        <h3 class="ot-form__title">{{ t(`${KEY}.groups.emergency`) }}</h3>
        <p class="ot-form__hint">{{ t(`${KEY}.groups.emergencyHint`) }}</p>
      </header>
      <div class="ot-form__grid">
        <AppTextField
          :error="errorOf('emergency_name')"
          :label="t(`${KEY}.fields.emergency_name`)"
          :maxlength="LIMITS.name"
          :model-value="draft.emergency_name"
          optional
          @update:model-value="set('emergency_name', $event)"
        />
        <AppSelectField
          :label="t(`${KEY}.fields.emergency_relation`)"
          :model-value="draft.emergency_relation"
          @update:model-value="set('emergency_relation', $event)"
        >
          <option value="">{{ t(`${KEY}.none`) }}</option>
          <option v-for="one in RELATIONS" :key="one" :value="one">
            {{ t(`${KEY}.relations.${one}`) }}
          </option>
        </AppSelectField>
      </div>
      <AppTextField
        :error="errorOf('emergency_phone')"
        icon="bi bi-telephone-forward"
        inputmode="tel"
        :label="t(`${KEY}.fields.emergency_phone`)"
        ltr
        :maxlength="25"
        :model-value="draft.emergency_phone"
        optional
        @update:model-value="set('emergency_phone', $event)"
      />
    </section>

    <!-- Who they are -->
    <section class="ot-form__group">
      <header class="ot-form__head">
        <h3 class="ot-form__title">{{ t(`${KEY}.groups.identity`) }}</h3>
      </header>
      <div class="ot-form__grid">
        <AppTextField
          v-for="field in ['father_name', 'mother_name']"
          :key="field"
          :label="t(`${KEY}.fields.${field}`)"
          :maxlength="LIMITS.parent"
          :model-value="draft[field]"
          optional
          @update:model-value="set(field, $event)"
        />
      </div>
      <div class="ot-field">
        <span class="ot-field__label">{{ t(`${KEY}.fields.gender`) }}</span>
        <AppSegments
          :label="t(`${KEY}.fields.gender`)"
          :model-value="draft.gender"
          :options="genders"
          @update:model-value="set('gender', $event)"
        />
      </div>
      <div class="ot-form__grid">
        <AppTextField
          icon="bi bi-calendar3"
          ltr
          type="date"
          :error="errorOf('date_of_birth')"
          :label="t(`${KEY}.fields.date_of_birth`)"
          :model-value="draft.date_of_birth"
          optional
          @update:model-value="set('date_of_birth', $event)"
        />
        <AppTextField
          :label="t(`${KEY}.fields.place_of_birth`)"
          :maxlength="LIMITS.place"
          :model-value="draft.place_of_birth"
          optional
          @update:model-value="set('place_of_birth', $event)"
        />
        <AppSelectField
          icon="bi bi-flag"
          :label="t(`${KEY}.fields.nationality`)"
          :model-value="draft.nationality"
          @update:model-value="set('nationality', $event)"
        >
          <option value="">{{ t(`${KEY}.none`) }}</option>
          <GroupedOptions :groups="countries" />
        </AppSelectField>
        <AppTextField
          icon="bi bi-calendar3"
          ltr
          type="date"
          :error="errorOf('joined_on')"
          :label="t(`${KEY}.fields.joined_on`)"
          :model-value="draft.joined_on"
          optional
          @update:model-value="set('joined_on', $event)"
        />
      </div>
    </section>

    <!-- Their document, kept unreadable -->
    <section class="ot-form__group">
      <header class="ot-form__head">
        <h3 class="ot-form__title">{{ t(`${KEY}.groups.document`) }}</h3>
        <p class="ot-form__hint">{{ t(`${KEY}.document.privacy`) }}</p>
      </header>
      <p v-if="onFile && !draft.id_document_clear" class="ot-note">
        <i class="bi bi-shield-lock" aria-hidden="true"></i>
        {{
          onFile.readable
            ? t(`${KEY}.document.onFile`, {
                type: t(`${KEY}.documents.${onFile.type}`),
                last4: onFile.last4,
              })
            : t(`${KEY}.document.unreadable`)
        }}
      </p>
      <div class="ot-form__grid">
        <AppSelectField
          :error="errorOf('id_document_type')"
          :label="t(`${KEY}.fields.id_document_type`)"
          :model-value="draft.id_document_type"
          @update:model-value="set('id_document_type', $event)"
        >
          <option value="">{{ t(`${KEY}.none`) }}</option>
          <option v-for="one in ID_TYPES" :key="one" :value="one">
            {{ t(`${KEY}.documents.${one}`) }}
          </option>
        </AppSelectField>
        <AppTextField
          autocomplete="off"
          :error="errorOf('id_document_number')"
          :hint="onFile ? t(`${KEY}.document.keep`) : ''"
          :label="t(`${KEY}.fields.id_document_number`)"
          ltr
          :maxlength="40"
          :model-value="draft.id_document_number"
          optional
          spellcheck="false"
          @update:model-value="set('id_document_number', $event)"
        />
      </div>
      <label v-if="onFile" class="ot-switch">
        <AppToggleSwitch
          :model-value="draft.id_document_clear"
          @update:model-value="set('id_document_clear', $event)"
        />
        <span>
          <b>{{ t(`${KEY}.document.remove`) }}</b>
        </span>
      </label>
    </section>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppSegments from '@/components/common/AppSegments.vue'
import AppSelectField from '@/components/common/AppSelectField.vue'
import AppTextField from '@/components/common/AppTextField.vue'
import AppToggleSwitch from '@/components/common/AppToggleSwitch.vue'
import GroupedOptions from '@/components/common/GroupedOptions.vue'
import { GENDERS, ID_TYPES, LIMITS, RELATIONS } from '@/features/people/lib/personDetails'
import { useCountryGroups } from '@/lib/useCountryGroups'

/**
 * A person's own record in a form: how they are reached, where home is, whom
 * to call, who they are, and their identity document, kept unreadable.
 */
const KEY = 'pages.people'

const props = defineProps({
  /** The form as it is written. */
  draft: { type: Object, required: true },
  /** What is wrong, by field: a reason under `pages.people.errors`. */
  errors: { type: Object, default: () => ({}) },
  /** The document kept: its kind and last four. */
  onFile: { type: Object, default: null },
  reading: { type: Boolean, default: false },
})
const emit = defineEmits(['set'])

const { t } = useI18n()
const set = (field, value) => emit('set', field, value)
const errorOf = (field) =>
  props.errors[field]
    ? t(`${KEY}.errors.${props.errors[field]}`, { min: LIMITS.minAge, max: LIMITS.maxAge })
    : ''

const genders = computed(() =>
  GENDERS.map((value) => ({ value, label: t(`${KEY}.genders.${value}`) })),
)
const countries = useCountryGroups()
</script>
