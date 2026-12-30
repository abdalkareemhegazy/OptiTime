<template>
  <div class="ot-form__set">
    <span class="ot-field__label">{{ label }}</span>
    <div class="line">
      <AppSegments v-model="span" :label="label" :options="spans" />
      <AppTextField
        v-if="model !== null"
        v-model="model"
        :aria-label="t(`${KEY}.date`)"
        class="line__date"
        :error="error"
        :min="toYmd()"
        type="date"
      />
    </div>
    <p class="ot-field__help">
      {{
        model === null ? t(`${KEY}.noneHint`) : model && t(`${KEY}.on`, { date: sayDate(model) })
      }}
    </p>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppSegments from '@/components/common/AppSegments.vue'
import AppTextField from '@/components/common/AppTextField.vue'
import { addDays, toYmd } from '@/lib/clock'
import { sayDate } from '@/lib/formats'

/**
 * When what is lent comes back: in a week, two or a month, or on a day
 * written; or on none, kept until it is asked for.
 */
const KEY = 'pages.equipment.acts.due'
const NONE = 'none'
/** The days of each, from today. */
const SPANS = { week: 7, fortnight: 14, month: 30 }

defineProps({
  label: { type: String, required: true },
  error: { type: String, default: '' },
})
/** The day, as "2026-12-20"; '' while it is not written; null for what is kept until it is asked for. */
const model = defineModel({ type: String, default: null })

const { t } = useI18n()
const dayOf = (key) => addDays(toYmd(), SPANS[key])

const spans = computed(() =>
  [...Object.keys(SPANS), NONE].map((value) => ({ value, label: t(`${KEY}.${value}`) })),
)
const span = computed({
  get: () =>
    model.value === null
      ? NONE
      : (Object.keys(SPANS).find((key) => dayOf(key) === model.value) ?? ''),
  set: (key) => (model.value = key === NONE ? null : dayOf(key)),
})
</script>

<style scoped>
.line {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-start;
  gap: var(--ot-s-3);
}

.line__date {
  flex: 0 1 12rem;
}
</style>
