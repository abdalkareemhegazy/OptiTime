<template>
  <div class="pane">
    <!-- ---- Who they are ------------------------------------------------------------- -->
    <section class="sec">
      <header class="sec__head">
        <span class="sec__mark" aria-hidden="true"><i class="bi bi-person-heart"></i></span>
        <div>
          <h3 class="sec__title">{{ t(`${KEY}.personal.who`) }}</h3>
          <p class="sec__hint">{{ t(`${KEY}.personal.whoHint`) }}</p>
        </div>
      </header>

      <div class="grid">
        <div class="field">
          <span :id="`${uid}-gender`" class="field__label">{{ t(`${KEY}.fields.gender`) }}</span>
          <div class="seg" role="radiogroup" :aria-labelledby="`${uid}-gender`">
            <button
              v-for="option in GENDERS"
              :key="option"
              type="button"
              class="seg__item"
              :class="{ 'is-on': draft.gender === option }"
              role="radio"
              :aria-checked="draft.gender === option ? 'true' : 'false'"
              :disabled="editor.readOnly"
              @click="set('gender', draft.gender === option ? '' : option)"
            >
              <i :class="GENDER_ICONS[option]" aria-hidden="true"></i>
              {{ t(`${KEY}.options.gender.${option}`) }}
            </button>
          </div>
        </div>

        <div class="field">
          <label class="field__label" :for="`${uid}-dob`">{{
            t(`${KEY}.fields.dateOfBirth`)
          }}</label>
          <div class="date" :class="{ 'is-invalid': Boolean(errors.date_of_birth) }">
            <i class="bi bi-calendar-heart date__icon" aria-hidden="true"></i>
            <input
              :id="`${uid}-dob`"
              class="date__field"
              :aria-describedby="`${uid}-dob-note`"
              :aria-invalid="errors.date_of_birth ? 'true' : undefined"
              dir="ltr"
              :disabled="editor.readOnly"
              :max="latestBirth"
              :min="earliestBirth"
              type="date"
              :value="draft.date_of_birth"
              @input="set('date_of_birth', $event.target.value)"
            />
          </div>
          <p v-if="errors.date_of_birth" :id="`${uid}-dob-note`" class="field__error">
            {{ errors.date_of_birth }}
          </p>
          <p v-else-if="age !== null" :id="`${uid}-dob-note`" class="field__hint dob">
            <span class="dob__age">{{
              t(countKey(`${KEY}.personal.age`, age), { count: age })
            }}</span>
            <span class="dob__next" :class="{ 'is-today': untilBirthday === 0 }">
              <i class="bi bi-cake2" aria-hidden="true"></i>
              {{
                untilBirthday === 0
                  ? t(`${KEY}.personal.birthdayToday`)
                  : t(countKey(`${KEY}.personal.birthdayIn`, untilBirthday), {
                      count: untilBirthday,
                    })
              }}
            </span>
          </p>
          <p v-else :id="`${uid}-dob-note`" class="field__hint">
            {{ t(`${KEY}.personal.dobHint`) }}
          </p>
        </div>

        <div class="field">
          <label class="field__label" :for="`${uid}-birthplace`">{{
            t(`${KEY}.fields.placeOfBirth`)
          }}</label>
          <SettingsInput
            :disabled="editor.readOnly"
            icon="bi bi-geo-alt"
            :input-id="`${uid}-birthplace`"
            :list-id="draft.nationality === 'SY' ? `${uid}-cities` : ''"
            :model-value="draft.place_of_birth"
            :placeholder="t(`${KEY}.personal.placeOfBirthPlaceholder`)"
            @update:model-value="set('place_of_birth', $event)"
          />
        </div>

        <div class="field">
          <label class="field__label" :for="`${uid}-nationality`">{{
            t(`${KEY}.fields.nationality`)
          }}</label>
          <CountrySelect
            :disabled="editor.readOnly"
            :first="nearCountries"
            icon="bi bi-flag"
            :input-id="`${uid}-nationality`"
            :invalid="Boolean(errors.nationality)"
            :model-value="draft.nationality"
            style="--cs-tone: var(--ot-amber)"
            @update:model-value="set('nationality', $event)"
          />
          <p v-if="errors.nationality" class="field__error">{{ errors.nationality }}</p>
        </div>
      </div>
    </section>

    <!-- ---- Local or international ----------------------------------------------------- -->
    <section class="sec">
      <header class="sec__head">
        <span class="sec__mark" aria-hidden="true"><i class="bi bi-globe-europe-africa"></i></span>
        <div>
          <h3 :id="`${uid}-residency`" class="sec__title">{{ t(`${KEY}.personal.residency`) }}</h3>
          <p class="sec__hint">{{ t(`${KEY}.personal.residencyHint`) }}</p>
        </div>
      </header>

      <div class="cards" role="radiogroup" :aria-labelledby="`${uid}-residency`">
        <button
          v-for="option in RESIDENCIES"
          :key="option"
          type="button"
          class="card"
          :class="[`is-${option}`, { 'is-on': draft.residency === option }]"
          :style="{ '--tone': RESIDENCY_TONES[option] }"
          role="radio"
          :aria-checked="draft.residency === option ? 'true' : 'false'"
          :disabled="editor.readOnly"
          @click="set('residency', option)"
        >
          <span class="card__icon" aria-hidden="true"
            ><i :class="RESIDENCY_ICONS[option]"></i
          ></span>
          <span class="card__text">
            <strong>{{ t(`${KEY}.options.residency.${option}`) }}</strong>
            <small>{{
              t(`${KEY}.personal.residencyCard.${option}`, { country: homeName || '—' })
            }}</small>
          </span>
          <i class="bi bi-check-circle-fill card__tick" aria-hidden="true"></i>
        </button>
      </div>
      <p v-if="mismatch" class="note">
        <i class="bi bi-info-circle" aria-hidden="true"></i>
        {{
          t(`${KEY}.personal.mismatch.${draft.residency}`, {
            country: countryName(draft.nationality, locale),
            home: homeName,
          })
        }}
      </p>
    </section>

    <!-- ---- The identity document --------------------------------------------------------- -->
    <section class="sec">
      <header class="sec__head">
        <span class="sec__mark" aria-hidden="true"><i class="bi bi-shield-lock"></i></span>
        <div>
          <h3 class="sec__title">{{ t(`${KEY}.personal.document`) }}</h3>
          <p class="sec__hint">{{ t(`${KEY}.personal.documentHint`) }}</p>
        </div>
      </header>

      <div class="grid">
        <div class="field">
          <span :id="`${uid}-doctype`" class="field__label">{{
            t(`${KEY}.fields.documentType`)
          }}</span>
          <div class="seg" role="radiogroup" :aria-labelledby="`${uid}-doctype`">
            <button
              v-for="option in ID_TYPES"
              :key="option"
              type="button"
              class="seg__item"
              :class="{ 'is-on': draft.id_document_type === option }"
              role="radio"
              :aria-checked="draft.id_document_type === option ? 'true' : 'false'"
              :disabled="editor.readOnly || draft.id_document_clear"
              @click="set('id_document_type', option)"
            >
              <i :class="ID_ICONS[option]" aria-hidden="true"></i>
              {{ t(`${KEY}.options.document.${option}`) }}
            </button>
          </div>
        </div>

        <div class="field">
          <label class="field__label" :for="`${uid}-docnumber`">{{
            t(`${KEY}.fields.documentNumber`)
          }}</label>
          <SettingsInput
            :disabled="editor.readOnly || draft.id_document_clear"
            icon="bi bi-123"
            :input-id="`${uid}-docnumber`"
            :invalid="Boolean(errors.id_document_number)"
            :model-value="draft.id_document_number"
            :placeholder="
              onFile && !draft.id_document_clear
                ? t(`${KEY}.personal.documentKeep`)
                : t(`${KEY}.personal.documentPlaceholder.${draft.id_document_type}`)
            "
            @update:model-value="set('id_document_number', $event)"
          />
          <p v-if="errors.id_document_number || errors.id_document_type" class="field__error">
            {{ errors.id_document_number || errors.id_document_type }}
          </p>
          <p v-else class="field__hint">{{ t(`${KEY}.personal.documentPrivacy`) }}</p>
        </div>
      </div>

      <!-- What is kept: the kind and last four characters, never the number -->
      <div v-if="onFile" class="kept" :class="{ 'is-going': draft.id_document_clear }">
        <i
          :class="draft.id_document_clear ? 'bi bi-shield-x' : 'bi bi-shield-check'"
          aria-hidden="true"
        ></i>
        <span class="kept__text">
          <template v-if="draft.id_document_clear">{{
            t(`${KEY}.personal.documentGoing`)
          }}</template>
          <template v-else-if="onFile.readable === false">{{
            t(`${KEY}.personal.documentUnreadable`)
          }}</template>
          <template v-else>
            {{
              t(`${KEY}.personal.documentOnFile`, {
                kind: t(`${KEY}.options.document.${onFile.type}`),
              })
            }}
            <bdi class="kept__digits" dir="ltr">•••• {{ onFile.last4 }}</bdi>
          </template>
        </span>
        <button
          v-if="!editor.readOnly"
          type="button"
          class="linkish"
          @click="draft.id_document_clear ? editor.keepDocument() : editor.clearDocument()"
        >
          {{
            draft.id_document_clear
              ? t(`${KEY}.personal.documentKeepIt`)
              : t(`${KEY}.personal.documentRemove`)
          }}
        </button>
      </div>
    </section>

    <!-- ---- Home ------------------------------------------------------------------------------- -->
    <section class="sec">
      <header class="sec__head">
        <span class="sec__mark" aria-hidden="true"><i class="bi bi-house-heart"></i></span>
        <div>
          <h3 class="sec__title">{{ t(`${KEY}.personal.home`) }}</h3>
          <p class="sec__hint">{{ t(`${KEY}.personal.homeHint`) }}</p>
        </div>
      </header>

      <div class="grid">
        <div class="field">
          <label class="field__label" :for="`${uid}-homecountry`">{{
            t(`${KEY}.fields.addressCountry`)
          }}</label>
          <CountrySelect
            :disabled="editor.readOnly"
            :first="nearCountries"
            icon="bi bi-pin-map"
            :input-id="`${uid}-homecountry`"
            :invalid="Boolean(errors.address_country)"
            :model-value="draft.address_country"
            style="--cs-tone: var(--ot-amber)"
            @update:model-value="set('address_country', $event)"
          />
        </div>

        <div class="field">
          <label class="field__label" :for="`${uid}-city`">{{
            t(`${KEY}.fields.addressCity`)
          }}</label>
          <SettingsInput
            :disabled="editor.readOnly"
            icon="bi bi-buildings"
            :input-id="`${uid}-city`"
            :list-id="draft.address_country === 'SY' ? `${uid}-cities` : ''"
            :model-value="draft.address_city"
            :placeholder="t(`${KEY}.personal.cityPlaceholder`)"
            @update:model-value="set('address_city', $event)"
          />
        </div>

        <div class="field field--full">
          <label class="field__label" :for="`${uid}-street`">{{
            t(`${KEY}.fields.addressLine`)
          }}</label>
          <SettingsInput
            :disabled="editor.readOnly"
            icon="bi bi-signpost"
            :input-id="`${uid}-street`"
            :model-value="draft.address_line"
            :placeholder="t(`${KEY}.personal.streetPlaceholder`)"
            @update:model-value="set('address_line', $event)"
          />
        </div>
      </div>
    </section>

    <!-- ---- Whom to call ------------------------------------------------------------------------- -->
    <section class="sec">
      <header class="sec__head">
        <span class="sec__mark" aria-hidden="true"><i class="bi bi-telephone-plus"></i></span>
        <div>
          <h3 class="sec__title">{{ t(`${KEY}.personal.guardian`) }}</h3>
          <p class="sec__hint">{{ t(`${KEY}.personal.guardianHint`) }}</p>
        </div>
      </header>

      <div class="grid">
        <div class="field field--full">
          <label class="field__label" :for="`${uid}-guardian`">{{
            t(`${KEY}.fields.guardianName`)
          }}</label>
          <SettingsInput
            :disabled="editor.readOnly"
            icon="bi bi-person"
            :input-id="`${uid}-guardian`"
            :model-value="draft.guardian_name"
            :placeholder="t(`${KEY}.personal.guardianPlaceholder`)"
            @update:model-value="set('guardian_name', $event)"
          />
        </div>

        <div class="field">
          <label class="field__label" :for="`${uid}-relation`">{{
            t(`${KEY}.fields.guardianRelation`)
          }}</label>
          <div class="select">
            <i class="bi bi-people select__icon" aria-hidden="true"></i>
            <select
              :id="`${uid}-relation`"
              class="select__field"
              :disabled="editor.readOnly"
              :value="draft.guardian_relation"
              @change="set('guardian_relation', $event.target.value)"
            >
              <option value="">{{ t(`${KEY}.personal.relationNone`) }}</option>
              <option v-for="option in GUARDIAN_RELATIONS" :key="option" :value="option">
                {{ t(`${KEY}.options.relation.${option}`) }}
              </option>
            </select>
            <i class="bi bi-chevron-down select__chev" aria-hidden="true"></i>
          </div>
        </div>

        <div class="field">
          <label class="field__label" :for="`${uid}-guardianphone`">{{
            t(`${KEY}.fields.guardianPhone`)
          }}</label>
          <SettingsInput
            :disabled="editor.readOnly"
            icon="bi bi-phone"
            :input-id="`${uid}-guardianphone`"
            :invalid="Boolean(errors.guardian_phone)"
            :model-value="draft.guardian_phone"
            placeholder="09XX XXX XXX"
            type="tel"
            @update:model-value="set('guardian_phone', $event)"
          />
          <p v-if="errors.guardian_phone" class="field__error">{{ errors.guardian_phone }}</p>
        </div>
      </div>
    </section>

    <datalist :id="`${uid}-cities`">
      <option
        v-for="city in SYRIAN_GOVERNORATES"
        :key="city.en"
        :value="city[locale === 'en' ? 'en' : 'ar']"
      ></option>
    </datalist>
  </div>
</template>

<script setup>
/**
 * The person behind the account: gender, birth, nationality, whether they are
 * local or international, their identity document, home, and whom to call.
 * The document's number is only ever typed here; what is kept shows as its
 * kind and last four characters, and can be removed.
 */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import CountrySelect from '@/components/common/CountrySelect.vue'
import { countKey } from '@/lib/countKey'
import { countryName, NEAR_COUNTRIES } from '@/lib/countries'
import {
  ageOn,
  daysToBirthday,
  GENDERS,
  GUARDIAN_RELATIONS,
  ID_TYPES,
  LIMITS,
  RESIDENCIES,
  SYRIAN_GOVERNORATES,
} from '@/features/students/lib/studentDetails'
import SettingsInput from '@/features/user-settings/ui/components/SettingsInput.vue'
import { toYmd } from '@/lib/clock'

const KEY = 'pages.studentsManagement.editor.details'

const GENDER_ICONS = { male: 'bi bi-gender-male', female: 'bi bi-gender-female' }
const RESIDENCY_ICONS = { local: 'bi bi-house-heart', international: 'bi bi-airplane' }
const RESIDENCY_TONES = { local: '#d97706', international: '#0284c7' }
const ID_ICONS = { national_id: 'bi bi-person-vcard', passport: 'bi bi-passport' }

const props = defineProps({
  /** The reactive object returned by useStudentEditor. */
  editor: { type: Object, required: true },
  uid: { type: String, required: true },
})

const { t, locale } = useI18n()

const draft = computed(() => props.editor.draft)
const errors = computed(() => props.editor.errors)
const onFile = computed(() => props.editor.documentOnFile)

function set(field, value) {
  props.editor.setField(field, value)
}

/** The institution's country leads, then its neighbours. */
const nearCountries = computed(() => [props.editor.homeCountry, ...NEAR_COUNTRIES].filter(Boolean))
const homeName = computed(() => countryName(props.editor.homeCountry, locale.value))

const today = new Date()
const latestBirth = (() => {
  const day = new Date(today)
  day.setFullYear(day.getFullYear() - LIMITS.minAge)
  return toYmd(day)
})()
const earliestBirth = (() => {
  const day = new Date(today)
  day.setFullYear(day.getFullYear() - LIMITS.maxAge)
  return toYmd(day)
})()

const age = computed(() => {
  const value = ageOn(draft.value.date_of_birth, today)
  return value !== null && value >= 0 ? value : null
})
const untilBirthday = computed(() => daysToBirthday(draft.value.date_of_birth, today))

/** The nationality says one thing and the choice another: said, never corrected. */
const mismatch = computed(() => {
  const nationality = draft.value.nationality
  const home = props.editor.homeCountry
  if (!nationality || !home || !draft.value.residency) return false
  return (draft.value.residency === 'local') !== (nationality === home)
})
</script>

<style scoped src="../styles/studentForm.css"></style>

<style scoped>
.dob {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px 10px;
}

.dob__age {
  font-weight: 600;
  color: var(--ot-text-muted);
}

.dob__next {
  display: inline-flex;
  align-items: center;
  gap: 4px;
}

.dob__next.is-today {
  color: #be185d;
  font-weight: 600;
}

.kept {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px 10px;
  margin-top: 12px;
  padding: 10px 12px;
  border-radius: var(--ot-r-md);
  background: color-mix(in srgb, var(--ot-emerald) 9%, transparent);
  color: #065f46;
  font-size: var(--ot-t-xs);
  font-weight: 600;
}

.kept.is-going {
  background: color-mix(in srgb, #e11d48 8%, transparent);
  color: #9f1239;
}

.kept__text {
  flex: 1 1 200px;
  min-width: 0;
}

.kept__digits {
  margin-inline-start: 4px;
  font-variant-numeric: tabular-nums;
  letter-spacing: var(--ot-track-wide);
}
</style>
