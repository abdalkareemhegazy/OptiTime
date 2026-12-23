<template>
  <AppLine :begin="row.name_ar ? '' : 'input'" :open="open" @toggle="emit('toggle')">
    <template #before>
      <span class="ot-line__mark">{{ number(index + 1) }}</span>
    </template>

    <span class="ot-line__said">
      <b :class="{ 'ot-lack': wrong }">{{ localName(row, locale) || t(`${KEY}.untitled`) }}</b>
      <small>{{ said }}</small>
    </span>

    <template #more>
      <AppTextField
        :error="errorOf('name_ar')"
        :label="t(`${KEY}.fields.nameAr`)"
        :model-value="row.name_ar"
        rtl
        @update:model-value="turns.setField(row.key, 'name_ar', $event)"
      />
      <AppTextField
        :error="errorOf('name_en')"
        :label="t(`${KEY}.fields.nameEn`)"
        ltr
        :model-value="row.name_en"
        @update:model-value="turns.setField(row.key, 'name_en', $event)"
      />
      <AppTextField
        class="is-full"
        :error="errorOf('opens')"
        :label="t(`${KEY}.fields.opens`)"
        :model-value="row.opens"
        type="datetime-local"
        @update:model-value="turns.setField(row.key, 'opens', $event)"
      />

      <fieldset class="ot-form__set is-full">
        <legend class="ot-field__label">{{ t(`${KEY}.criteria.title`) }}</legend>
        <label class="ot-switch">
          <AppToggleSwitch
            :model-value="row.criteria.expected_graduation"
            @update:model-value="turns.setCriterion(row.key, 'expected_graduation', $event)"
          />
          <span
            ><b>{{ t(`${KEY}.criteria.graduating`) }}</b></span
          >
        </label>
        <AppTextField
          v-if="row.criteria.expected_graduation"
          :error="errorOf('max_remaining_hours')"
          :label="t(`${KEY}.criteria.remaining`)"
          :model-value="String(row.criteria.max_remaining_hours)"
          type="number"
          @update:model-value="turns.setCriterion(row.key, 'max_remaining_hours', $event)"
        />
        <div class="who__years" role="group" :aria-label="t(`${KEY}.criteria.years`)">
          <label v-for="level in levels" :key="level.level" class="ot-switch">
            <AppToggleSwitch
              :model-value="row.criteria.levels.includes(level.level)"
              @update:model-value="turns.toggleLevel(row.key, level.level)"
            />
            <span>
              <b>{{ t(`${KEY}.criteria.year`, { level: number(level.level) }) }}</b>
              <small>{{ counted(`${M}.students`, level.count, { zero: true }) }}</small>
            </span>
          </label>
        </div>
        <AppTextField
          :error="errorOf('min_completed_hours')"
          :label="t(`${KEY}.criteria.minHours`)"
          :model-value="row.criteria.min_completed_hours"
          optional
          :placeholder="t(`${KEY}.criteria.anyHours`)"
          type="number"
          @update:model-value="turns.setCriterion(row.key, 'min_completed_hours', $event)"
        />
      </fieldset>

      <div class="ot-line__foot">
        <span class="ot-presses">
          <AppButton
            :disabled="index === 0"
            icon="bi bi-arrow-up"
            size="small"
            variant="quiet"
            @click="turns.move(row.key, -1)"
          >
            {{ t(`${KEY}.moveUp`) }}
          </AppButton>
          <AppButton
            :disabled="index === turns.rows.length - 1"
            icon="bi bi-arrow-down"
            size="small"
            variant="quiet"
            @click="turns.move(row.key, 1)"
          >
            {{ t(`${KEY}.moveDown`) }}
          </AppButton>
        </span>
        <AppButton
          icon="bi bi-trash3"
          size="small"
          variant="danger"
          @click="turns.removeGroup(row.key)"
        >
          {{ t(`${KEY}.remove`) }}
        </AppButton>
      </div>
    </template>
  </AppLine>
</template>

<script setup>
import { computed } from 'vue'
import AppButton from '@/components/common/AppButton.vue'
import AppLine from '@/components/common/AppLine.vue'
import AppTextField from '@/components/common/AppTextField.vue'
import AppToggleSwitch from '@/components/common/AppToggleSwitch.vue'
import { describeCriteria } from '@/features/semesters/lib/priorityGroups'
import { sayMoment } from '@/features/semesters/lib/windows'
import { useTermWords } from '@/features/semesters/model/composables/useTermWords'
import { factLine, number } from '@/lib/formats'
import { localName } from '@/lib/names'

/** One registration turn on its line: its name, when it opens and who belongs to it; opened, each is written. */
const M = 'pages.semestersManagement'
const KEY = `${M}.turns`

const props = defineProps({
  turns: { type: Object, required: true },
  row: { type: Object, required: true },
  index: { type: Number, required: true },
  open: { type: Boolean, default: false },
})
const emit = defineEmits(['toggle'])

const { t, locale, counted } = useTermWords()

const errorOf = (field) => props.turns.errors[`${props.index}.${field}`] ?? ''
const wrong = computed(() =>
  Object.keys(props.turns.errors).some((key) => key.startsWith(`${props.index}.`)),
)

/** The years there are students in, each with how many. */
const levels = computed(() => props.turns.info?.levels ?? [])

const said = computed(() =>
  factLine([
    props.row.opens
      ? t(`${KEY}.opensAt`, { at: sayMoment(props.row.opens, locale.value) })
      : t(`${KEY}.noMoment`),
    describeCriteria(props.row.criteria, t, KEY, locale.value),
    counted(`${M}.students`, props.row.count, { zero: true }),
  ]),
)
</script>

<style scoped>
.who__years {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(12rem, 100%), 1fr));
  gap: var(--ot-s-2) var(--ot-s-4);
}
</style>
