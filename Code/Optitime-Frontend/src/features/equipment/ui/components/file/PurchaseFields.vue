<template>
  <section v-for="(fields, group) in GROUPS" :key="group" class="ot-form__group">
    <header class="ot-form__head">
      <h3 class="ot-form__title">{{ t(`${KEY}.groups.${group}`) }}</h3>
      <p v-if="group === 'device' && hint" class="ot-form__hint">{{ hint }}</p>
    </header>
    <div class="ot-form__grid">
      <template v-for="field in fields" :key="field">
        <AppSelectField
          v-if="field === 'currency'"
          :label="t(`${KEY}.currency`)"
          :model-value="draft.currency"
          @update:model-value="emit('set', 'currency', $event)"
        >
          <option v-for="currency in CURRENCIES" :key="currency" :value="currency">
            {{ t(`pages.equipment.currencies.${currency}`) }}
          </option>
        </AppSelectField>
        <AppTextField
          v-else
          :error="errors[field]"
          :label="t(`${KEY}.${field}`)"
          :maxlength="PURCHASE[field]"
          :model-value="draft[field]"
          optional
          v-bind="SHAPES[field]"
          @update:model-value="emit('set', field, $event)"
        />
      </template>
    </div>
  </section>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import AppSelectField from '@/components/common/AppSelectField.vue'
import AppTextField from '@/components/common/AppTextField.vue'
import { CURRENCIES } from '@/features/equipment/lib/equipment'
import { PURCHASE } from '@/features/equipment/lib/equipmentDrafts'

/**
 * Which device it is, what was paid for it and to whom, and how long it is
 * covered and expected to last. Every one of them may be left out.
 */
const KEY = 'pages.equipment.file.purchase'
const GROUPS = {
  device: ['manufacturer', 'model'],
  bought: ['supplier', 'invoice_number', 'price', 'currency'],
  lasts: ['purchased_on', 'warranty_until', 'life_years'],
}
const SHAPES = {
  manufacturer: { icon: 'bi bi-tag' },
  price: { type: 'number', decimals: 2, ltr: true, icon: 'bi bi-cash-coin' },
  invoice_number: { ltr: true },
  purchased_on: { type: 'date' },
  warranty_until: { type: 'date' },
  life_years: { type: 'number', ltr: true },
}

defineProps({
  draft: { type: Object, required: true },
  errors: { type: Object, required: true },
  hint: { type: String, default: '' },
})
const emit = defineEmits(['set'])
const { t } = useI18n()
</script>
