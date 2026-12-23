<template>
  <AppLine :open="open" @toggle="emit('toggle')">
    <span class="ot-line__said">
      <b :class="{ 'ot-lack': wrong }">{{ examPeriodName(period, locale) }}</b>
      <small>{{ said }}</small>
    </span>

    <template #more>
      <AppTextField
        v-for="field in DAYS"
        :key="field.name"
        :error="errorOf(field.name)"
        :label="t(`${KEY}.${field.label}`)"
        :model-value="period[field.name]"
        type="date"
        @update:model-value="set(field.name, $event)"
      />
      <AppSelectField
        class="is-words"
        :error="errorOf('type')"
        :label="t(`${KEY}.type`)"
        :model-value="period.type"
        @update:model-value="set('type', $event)"
      >
        <option v-for="type in EXAM_TYPES" :key="type" :value="type">
          {{ t(`${KEY}.types.${type}`) }}
        </option>
      </AppSelectField>
      <label class="ot-switch is-words">
        <AppToggleSwitch
          :model-value="period.suspends_classes"
          @update:model-value="set('suspends_classes', $event)"
        />
        <span>
          <b>{{ t(`${KEY}.pauses`) }}</b>
          <small>{{ t(`${KEY}.${period.suspends_classes ? 'pausesOn' : 'pausesOff'}`) }}</small>
        </span>
      </label>
      <AppTextField
        v-for="(field, at) in NAMES"
        :key="field.name"
        class="is-words"
        :error="errorOf(field.name)"
        :label="t(`${KEY}.${field.label}`)"
        :ltr="field.ltr"
        :rtl="field.rtl"
        :model-value="period[field.name]"
        optional
        :placeholder="DEFAULT_NAMES[period.type][at]"
        @update:model-value="set(field.name, $event)"
      />
      <div class="ot-line__foot">
        <AppButton
          icon="bi bi-trash3"
          size="small"
          variant="danger"
          @click="editor.removePeriod(period.key)"
        >
          {{ t(`${KEY}.removeShort`) }}
        </AppButton>
      </div>
    </template>
  </AppLine>
</template>

<script setup>
import { computed } from 'vue'
import AppButton from '@/components/common/AppButton.vue'
import AppLine from '@/components/common/AppLine.vue'
import AppSelectField from '@/components/common/AppSelectField.vue'
import AppTextField from '@/components/common/AppTextField.vue'
import AppToggleSwitch from '@/components/common/AppToggleSwitch.vue'
import {
  DEFAULT_NAMES,
  EXAM_TYPES,
  examPeriodName,
  periodDays,
} from '@/features/semesters/lib/examPeriods'
import { useTermWords } from '@/features/semesters/model/composables/useTermWords'
import { factLine } from '@/lib/formats'

/**
 * One exam period on its line: its name, and its days said under it. Opened,
 * its days are written first, then its kind beside whether lectures stop on
 * them, then the names it is shown by when not its kind's own.
 */
const KEY = 'pages.semestersManagement.editor.periods'
const DAYS = [
  { name: 'starts_on', label: 'startsOn' },
  { name: 'ends_on', label: 'endsOn' },
]
const NAMES = [
  { name: 'name_ar', label: 'nameAr', rtl: true },
  { name: 'name_en', label: 'nameEn', ltr: true },
]

const props = defineProps({
  editor: { type: Object, required: true },
  period: { type: Object, required: true },
  index: { type: Number, required: true },
  open: { type: Boolean, default: false },
})
const emit = defineEmits(['toggle'])

const { t, locale, counted, range } = useTermWords()
const set = (field, value) => props.editor.setPeriodField(props.period.key, field, value)
const errorOf = (field) => props.editor.errors[`exam_periods.${props.index}.${field}`] ?? ''
const wrong = computed(() =>
  Object.keys(props.editor.errors).some((key) => key.startsWith(`exam_periods.${props.index}.`)),
)

const said = computed(() => {
  const days = periodDays(props.period)
  return factLine([
    range(props.period.starts_on, props.period.ends_on),
    days && counted('pages.semestersManagement.days', days),
  ])
})
</script>
