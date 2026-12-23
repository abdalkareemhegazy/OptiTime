<template>
  <div class="pane">
    <!-- ---- Which certificate ----------------------------------------------------------- -->
    <section class="sec">
      <header class="sec__head">
        <span class="sec__mark" aria-hidden="true"><i class="bi bi-award"></i></span>
        <div>
          <h3 :id="`${uid}-certificate`" class="sec__title">{{ t(`${KEY}.certificate.kind`) }}</h3>
          <p class="sec__hint">{{ t(`${KEY}.certificate.kindHint`) }}</p>
        </div>
      </header>

      <div v-for="group in CERTIFICATE_GROUPS" :key="group.id" class="group">
        <p :id="`${uid}-group-${group.id}`" class="group__label">
          {{ t(`${KEY}.certificate.groups.${group.id}`) }}
        </p>
        <div
          class="types"
          role="radiogroup"
          :aria-labelledby="`${uid}-certificate ${uid}-group-${group.id}`"
        >
          <button
            v-for="type in group.types"
            :key="type"
            type="button"
            class="card type"
            :class="{ 'is-on': draft.certificate_type === type }"
            role="radio"
            :aria-checked="draft.certificate_type === type ? 'true' : 'false'"
            :disabled="editor.readOnly"
            @click="set('certificate_type', draft.certificate_type === type ? '' : type)"
          >
            <span class="card__icon" aria-hidden="true"
              ><i :class="CERTIFICATE_ICONS[type]"></i
            ></span>
            <span class="card__text">
              <strong>{{ t(`${KEY}.options.certificate.${type}`) }}</strong>
            </span>
            <i class="bi bi-check-circle-fill card__tick" aria-hidden="true"></i>
          </button>
        </div>
      </div>
    </section>

    <!-- ---- When, and how well ------------------------------------------------------------- -->
    <section class="sec">
      <header class="sec__head">
        <span class="sec__mark" aria-hidden="true"><i class="bi bi-graph-up-arrow"></i></span>
        <div>
          <h3 class="sec__title">{{ t(`${KEY}.certificate.result`) }}</h3>
          <p class="sec__hint">{{ t(`${KEY}.certificate.resultHint`) }}</p>
        </div>
      </header>

      <div class="grid">
        <div class="field field--full">
          <label class="field__label" :for="`${uid}-certyear`">{{
            t(`${KEY}.fields.certificateYear`)
          }}</label>
          <SettingsInput
            :disabled="editor.readOnly"
            icon="bi bi-calendar-check"
            :input-id="`${uid}-certyear`"
            :invalid="Boolean(errors.certificate_year)"
            :model-value="draft.certificate_year"
            :placeholder="String(thisYear)"
            type="number"
            @update:model-value="set('certificate_year', $event)"
          />
          <p v-if="errors.certificate_year" class="field__error">{{ errors.certificate_year }}</p>
          <p v-else-if="yearsSince !== null" class="field__hint">
            {{
              yearsSince === 0
                ? t(`${KEY}.certificate.thisYear`)
                : t(countKey(`${KEY}.certificate.yearsAgo`, yearsSince), { count: yearsSince })
            }}
          </p>
        </div>

        <div class="field">
          <label class="field__label" :for="`${uid}-score`">{{
            t(`${KEY}.fields.certificateScore`)
          }}</label>
          <SettingsInput
            :disabled="editor.readOnly"
            icon="bi bi-123"
            :input-id="`${uid}-score`"
            :invalid="Boolean(errors.certificate_score)"
            :model-value="draft.certificate_score"
            placeholder="2210"
            @update:model-value="set('certificate_score', $event)"
          />
          <p v-if="errors.certificate_score" class="field__error">{{ errors.certificate_score }}</p>
        </div>

        <div class="field">
          <label class="field__label" :for="`${uid}-scale`">{{
            t(`${KEY}.fields.certificateScale`)
          }}</label>
          <SettingsInput
            :disabled="editor.readOnly"
            icon="bi bi-rulers"
            :input-id="`${uid}-scale`"
            :invalid="Boolean(errors.certificate_score_max)"
            :model-value="draft.certificate_score_max"
            placeholder="2400"
            @update:model-value="set('certificate_score_max', $event)"
          />
          <p v-if="errors.certificate_score_max" class="field__error">
            {{ errors.certificate_score_max }}
          </p>
          <div
            v-if="!editor.readOnly"
            class="scales"
            role="group"
            :aria-label="t(`${KEY}.certificate.scales`)"
          >
            <button
              v-for="scale in SCORE_SCALES"
              :key="scale"
              type="button"
              class="scales__chip"
              :class="{ 'is-on': Number(draft.certificate_score_max) === scale }"
              @click="set('certificate_score_max', String(scale))"
            >
              {{ t(`${KEY}.certificate.outOf`, { scale }) }}
            </button>
          </div>
        </div>

        <!-- How the score stands on its scale -->
        <div
          v-if="percent !== null"
          class="field field--full meter"
          role="img"
          :aria-label="meterLabel"
        >
          <div class="meter__track" aria-hidden="true">
            <span class="meter__fill" :style="{ inlineSize: `${percent}%` }"></span>
          </div>
          <span class="meter__value">{{ formatPercent(percent) }}</span>
        </div>
      </div>
    </section>

    <!-- ---- Where from --------------------------------------------------------------------- -->
    <section class="sec">
      <header class="sec__head">
        <span class="sec__mark" aria-hidden="true"><i class="bi bi-bank2"></i></span>
        <div>
          <h3 class="sec__title">{{ t(`${KEY}.certificate.source`) }}</h3>
          <p class="sec__hint">{{ t(`${KEY}.certificate.sourceHint`) }}</p>
        </div>
      </header>

      <div class="grid">
        <div class="field">
          <label class="field__label" :for="`${uid}-certcountry`">{{
            t(`${KEY}.fields.certificateCountry`)
          }}</label>
          <CountrySelect
            :disabled="editor.readOnly"
            :first="nearCountries"
            icon="bi bi-globe2"
            :input-id="`${uid}-certcountry`"
            :invalid="Boolean(errors.certificate_country)"
            :model-value="draft.certificate_country"
            style="--cs-tone: var(--ot-amber)"
            @update:model-value="set('certificate_country', $event)"
          />
        </div>

        <div class="field">
          <label class="field__label" :for="`${uid}-school`">{{
            t(`${KEY}.fields.certificateInstitution`)
          }}</label>
          <SettingsInput
            :disabled="editor.readOnly"
            icon="bi bi-building"
            :input-id="`${uid}-school`"
            :model-value="draft.certificate_institution"
            :placeholder="t(`${KEY}.certificate.schoolPlaceholder`)"
            @update:model-value="set('certificate_institution', $event)"
          />
        </div>
      </div>

      <p v-if="foreignNote" class="note">
        <i class="bi bi-info-circle" aria-hidden="true"></i>
        {{
          t(`${KEY}.certificate.foreignNote`, {
            country: countryName(draft.certificate_country, locale),
          })
        }}
      </p>
    </section>
  </div>
</template>

<script setup>
/**
 * The certificate the student was admitted on: its kind, the year it was
 * obtained, the score on its own scale (with what that is as a share), the
 * country and the school or institution that gave it.
 */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import CountrySelect from '@/components/common/CountrySelect.vue'
import { countKey } from '@/lib/countKey'
import { countryName, NEAR_COUNTRIES } from '@/lib/countries'
import {
  CERTIFICATE_GROUPS,
  CERTIFICATE_ICONS,
  SCORE_SCALES,
  scorePercent,
} from '@/features/students/lib/studentDetails'
import SettingsInput from '@/features/user-settings/ui/components/SettingsInput.vue'
import { numberFormat } from '@/lib/formats'

const KEY = 'pages.studentsManagement.editor.details'

const props = defineProps({
  /** The reactive object returned by useStudentEditor. */
  editor: { type: Object, required: true },
  uid: { type: String, required: true },
})

const { t, locale } = useI18n()

const draft = computed(() => props.editor.draft)
const errors = computed(() => props.editor.errors)
const thisYear = new Date().getFullYear()

function set(field, value) {
  props.editor.setField(field, value)
}

const nearCountries = computed(() => [props.editor.homeCountry, ...NEAR_COUNTRIES].filter(Boolean))

const yearsSince = computed(() => {
  const year = Number(draft.value.certificate_year)
  return Number.isInteger(year) && year >= 1950 && year <= thisYear ? thisYear - year : null
})

const percent = computed(() =>
  errors.value.certificate_score || errors.value.certificate_score_max
    ? null
    : scorePercent(draft.value.certificate_score, draft.value.certificate_score_max),
)

function formatPercent(value) {
  return (
    numberFormat(locale.value, {
      maximumFractionDigits: 1,
    }).format(value) + '%'
  )
}

const meterLabel = computed(() =>
  t(`${KEY}.certificate.meter`, { percent: formatPercent(percent.value ?? 0) }),
)

/** A certificate from another country than the institution's is usually equivalenced. */
const foreignNote = computed(
  () =>
    draft.value.certificate_country &&
    props.editor.homeCountry &&
    draft.value.certificate_country !== props.editor.homeCountry,
)
</script>

<style scoped src="../styles/studentForm.css"></style>

<style scoped>
.group + .group {
  margin-top: 14px;
}

.group__label {
  margin: 0 0 8px;
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  letter-spacing: var(--ot-track-wide);
  color: var(--ot-text-faint);
}

.types {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
  gap: 8px;
}

.type {
  padding: 10px 12px;
}

.type .card__icon {
  width: 32px;
  height: 32px;
  border-radius: 10px;
  font-size: 15px;
}

.scales {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.scales__chip {
  height: 24px;
  padding: 0 10px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  color: var(--ot-text-muted);
  font: inherit;
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  cursor: pointer;
  transition:
    border-color var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease),
    background var(--ot-d-fast) var(--ot-ease);
}

.scales__chip:hover,
.scales__chip.is-on {
  border-color: var(--ot-amber);
  color: #92400e;
  background: color-mix(in srgb, var(--ot-amber) 10%, var(--ot-surface));
}

.scales__chip:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.meter {
  display: flex;
  align-items: center;
  gap: 12px;
}

.meter__track {
  position: relative;
  flex: 1;
  height: 10px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-2);
  box-shadow: inset 0 1px 2px rgba(15, 23, 42, 0.08);
  overflow: hidden;
}

.meter__fill {
  position: absolute;
  inset-block: 0;
  inset-inline-start: 0;
  border-radius: inherit;
  background: linear-gradient(90deg, #fbbf24, #f59e0b 55%, #ea580c);
  box-shadow: 0 0 14px -2px color-mix(in srgb, #f59e0b 70%, transparent);
  transition: inline-size var(--ot-d-slow, 420ms) var(--ot-ease-out);
}

.meter__value {
  flex: none;
  min-width: 4.5ch;
  font-size: var(--ot-t-sm);
  font-weight: 700;
  color: #92400e;
  font-variant-numeric: tabular-nums;
  text-align: end;
}

@media (prefers-reduced-motion: reduce) {
  .meter__fill {
    transition: none;
  }
}
</style>
