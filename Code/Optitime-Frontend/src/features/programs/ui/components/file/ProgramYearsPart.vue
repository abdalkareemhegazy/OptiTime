<template>
  <div class="ot-form">
    <!-- What the degree takes -->
    <section class="ot-form__group">
      <header class="ot-form__head">
        <h3 class="ot-form__title">{{ t(`${KEY}.groups.takes`) }}</h3>
      </header>
      <div class="ot-form__grid is-three">
        <AppTextField
          v-for="field in LENGTHS"
          :key="field.name"
          :error="editor.errors[field.name]"
          :hint="field.hint ? inYears(editor.draft[field.name]) : ''"
          :icon="field.icon"
          :label="t(`pages.programs.facts.${field.label}`)"
          ltr
          :maxlength="3"
          :model-value="String(editor.draft[field.name])"
          type="number"
          @update:model-value="editor.setField(field.name, $event)"
        />
      </div>
      <button
        v-if="suggested !== editor.draft.max_duration_semesters"
        type="button"
        class="ot-link takes__longest"
        @click="editor.useSuggestedLongest()"
      >
        {{ t(`${KEY}.useLongest`, { semesters: counted('pages.programs.semesters', suggested) }) }}
      </button>
    </section>

    <!-- Where each year begins -->
    <section class="ot-form__group">
      <header class="ot-form__head">
        <h3 class="ot-form__title">{{ t(`${KEY}.groups.years`) }}</h3>
        <div class="count" role="group" :aria-label="t(`${KEY}.yearsCount`)">
          <AppButton
            :aria-label="t(`${KEY}.fewer`)"
            :disabled="spans.length <= 1"
            icon="bi bi-dash-lg"
            size="small"
            @click="editor.setYears(spans.length - 1)"
          />
          <b aria-live="polite">{{ counted('pages.programs.years', spans.length) }}</b>
          <AppButton
            :aria-label="t(`${KEY}.more`)"
            :disabled="spans.length >= MAX_YEARS"
            icon="bi bi-plus-lg"
            size="small"
            @click="editor.setYears(spans.length + 1)"
          />
        </div>
        <p class="ot-form__hint">{{ t('pages.programs.details.yearsHint') }}</p>
      </header>

      <div class="strip" aria-hidden="true">
        <span
          v-for="span in spans"
          :key="span.year"
          class="strip__year"
          :class="{ 'is-here': here === span.year }"
          :style="{ '--share': Math.max(0, span.to - span.from + 1) }"
        >
          {{ span.year }}
        </span>
      </div>

      <ol class="ot-lines">
        <li v-for="(span, index) in spans" :key="span.year" class="starts__year">
          <b>{{ t('pages.programs.details.year', { n: span.year }) }}</b>
          <span>{{ t(`${KEY}.startsAt`) }}</span>
          <AppTextField
            class="starts__box"
            :aria-label="t(`${KEY}.startsAtOf`, { n: span.year })"
            :disabled="index === 0"
            ltr
            :maxlength="3"
            :model-value="String(editor.draft.level_thresholds[index])"
            type="number"
            @update:model-value="editor.setThreshold(index, $event)"
          />
          <span>{{ t(`${KEY}.endsAt`, { to: span.to }) }}</span>
        </li>
      </ol>
      <p v-if="editor.errors.level_thresholds" class="ot-field__error" role="alert">
        <i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i
        >{{ editor.errors.level_thresholds }}
      </p>
      <button type="button" class="ot-link spread" @click="editor.setYears(spans.length)">
        <i class="bi bi-distribute-horizontal" aria-hidden="true"></i>{{ t(`${KEY}.spread`) }}
      </button>

      <AppTextField
        v-model="trial"
        class="trial"
        :hint="trial === '' ? '' : t(`${KEY}.trialSaid`, { n: here })"
        icon="bi bi-person"
        :label="t(`${KEY}.trial`)"
        ltr
        :maxlength="3"
        type="number"
      />
    </section>
  </div>
</template>

<script setup>
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppTextField from '@/components/common/AppTextField.vue'
import {
  MAX_YEARS,
  asYears,
  suggestLongest,
  yearAt,
  yearsOf,
} from '@/features/programs/lib/programRules'
import { useCounted } from '@/lib/useCounted'

/**
 * What a degree takes: its hours, how long it runs and the longest a student
 * may stay, and the completed hours at which each year of study begins. A
 * student's hours written in the last box say the year they would be in.
 */
const KEY = 'pages.programs.file'
const LENGTHS = [
  { name: 'total_credit_hours', label: 'hours', icon: 'bi bi-hourglass-split' },
  { name: 'duration_semesters', label: 'semesters', icon: 'bi bi-calendar3', hint: true },
  {
    name: 'max_duration_semesters',
    label: 'longestSemesters',
    icon: 'bi bi-hourglass-bottom',
    hint: true,
  },
]

const props = defineProps({ editor: { type: Object, required: true } })

const { t } = useI18n()
const counted = useCounted()

const inYears = (semesters) =>
  semesters
    ? t(`${KEY}.inYears`, { years: counted('pages.programs.years', asYears(semesters)) })
    : ''
const suggested = computed(() => suggestLongest(props.editor.draft.duration_semesters))
const spans = computed(() =>
  yearsOf(props.editor.draft.level_thresholds, props.editor.draft.total_credit_hours),
)

const trial = ref('')
const here = computed(() =>
  trial.value === '' ? 0 : yearAt(props.editor.draft.level_thresholds, trial.value),
)
</script>

<style scoped>
.takes__longest,
.spread {
  justify-self: start;
}

.count {
  display: inline-flex;
  align-items: center;
  gap: var(--ot-s-3);
  font-size: var(--ot-t-sm);
}

/* ---- The degree as one strip, each year as wide as its hours ---- */

.strip {
  display: flex;
  gap: var(--ot-s-half);
  block-size: var(--ot-s-8);
  overflow: hidden;
  border-radius: var(--ot-r-sm);
}

.strip__year {
  display: grid;
  flex: var(--share) 1 0;
  place-items: center;
  min-inline-size: 0;
  background: var(--ot-brand-100);
  font: 700 var(--ot-t-xs) / 1 var(--ot-font-en);
  color: var(--ot-brand-700);
  transition:
    flex-grow var(--ot-d-slow) var(--ot-ease-drawer),
    background-color var(--ot-d-base) var(--ot-ease),
    color var(--ot-d-base) var(--ot-ease);
}

.strip__year.is-here {
  background: var(--ot-brand-600);
  color: var(--ot-on-brand);
}

/* ---- Where each begins ---- */

.starts__year {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto calc(var(--ot-s-20) + var(--ot-s-2)) minmax(0, 1.4fr);
  align-items: center;
  gap: var(--ot-s-3);
  padding: var(--ot-s-2) var(--ot-s-4);
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
}

.starts__year b {
  font-weight: 600;
  color: var(--ot-text);
}

.trial {
  max-inline-size: 320px;
}

@container form (max-width: 480px) {
  .starts__year {
    grid-template-columns: minmax(0, 1fr) auto calc(var(--ot-s-16) + var(--ot-s-2));
    gap: var(--ot-s-1) var(--ot-s-2);
    padding-inline: var(--ot-s-3);
  }

  .starts__year > :last-child {
    grid-column: 1 / -1;
    font-size: var(--ot-t-xs);
    color: var(--ot-text-faint);
  }
}
</style>
