<template>
  <div class="cs" :class="{ 'is-invalid': invalid, 'is-disabled': disabled }">
    <i class="cs__icon" :class="icon" aria-hidden="true"></i>
    <select
      :id="inputId || undefined"
      class="cs__field"
      :aria-describedby="describedBy || undefined"
      :aria-invalid="invalid ? 'true' : undefined"
      :disabled="disabled"
      :value="modelValue || ''"
      @change="$emit('update:modelValue', $event.target.value || '')"
    >
      <option value="">{{ placeholder || t('common.countries.none') }}</option>
      <!-- A code kept from elsewhere that the list no longer offers stays visible -->
      <option v-if="stray" :value="stray">{{ stray }}</option>
      <optgroup v-if="options.first.length" :label="t('common.countries.near')">
        <option v-for="country in options.first" :key="country.code" :value="country.code">
          {{ country.name }}
        </option>
      </optgroup>
      <optgroup :label="t('common.countries.all')">
        <option v-for="country in options.rest" :key="country.code" :value="country.code">
          {{ country.name }}
        </option>
      </optgroup>
    </select>
    <i class="bi bi-chevron-down cs__chev" aria-hidden="true"></i>
  </div>
</template>

<script setup>
/**
 * A country, chosen by its name in the reader's language and kept as its
 * two-letter code. The institution's country and its neighbours come first;
 * the rest follow alphabetically, so typing a name's first letters finds it.
 */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { countryOptions, isCountry, NEAR_COUNTRIES } from '@/lib/countries'

const props = defineProps({
  modelValue: { type: String, default: '' },
  /** Offered first; the institution's own country leads. */
  first: { type: Array, default: () => NEAR_COUNTRIES },
  inputId: { type: String, default: '' },
  describedBy: { type: String, default: '' },
  icon: { type: String, default: 'bi bi-globe2' },
  placeholder: { type: String, default: '' },
  disabled: { type: Boolean, default: false },
  invalid: { type: Boolean, default: false },
})

defineEmits(['update:modelValue'])

const { t, locale } = useI18n()

const options = computed(() => countryOptions(locale.value, props.first))
const stray = computed(() =>
  props.modelValue && !isCountry(props.modelValue) ? props.modelValue : '',
)
</script>

<style scoped>
.cs {
  position: relative;
  display: flex;
  align-items: center;
  height: 40px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
  transition:
    border-color var(--ot-d-fast) var(--ot-ease),
    box-shadow var(--ot-d-fast) var(--ot-ease);
}

.cs:focus-within {
  border-color: var(--cs-tone, var(--ot-brand-500));
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--cs-tone, var(--ot-brand-500)) 18%, transparent);
}

.cs.is-invalid {
  border-color: var(--ot-danger);
}

.cs__icon {
  position: absolute;
  inset-inline-start: 12px;
  color: var(--ot-text-faint);
  font-size: 13px;
  pointer-events: none;
}

.cs__field {
  width: 100%;
  min-width: 0;
  height: 100%;
  padding-inline: 34px;
  border: none;
  border-radius: inherit;
  background: none;
  font: inherit;
  font-size: var(--ot-t-sm);
  color: var(--ot-text);
  appearance: none;
  cursor: pointer;
  text-overflow: ellipsis;
}

.cs__field:focus {
  outline: none;
}

.cs.is-disabled .cs__field {
  color: var(--ot-text-muted);
  cursor: not-allowed;
}

.cs__chev {
  position: absolute;
  inset-inline-end: 12px;
  color: var(--ot-text-faint);
  font-size: 11px;
  pointer-events: none;
}
</style>
