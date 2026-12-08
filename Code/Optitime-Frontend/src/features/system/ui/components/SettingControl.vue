<template>
  <SettingsRow
    :align="align"
    :for-id="forId"
    :hint="hintText"
    :index="index"
    :label="t(`${KEY}.keys.${slug}.label`)"
  >
    <div class="ctl" :class="{ 'is-changed': changed, 'is-invalid': Boolean(error) }">
      <!-- Whole number with its unit and limits -->
      <div v-if="setting.type === 'int'" class="ctl__number">
        <SettingsInput
          :described-by="error ? `${forId}-err` : ''"
          :disabled="disabled"
          :input-id="forId"
          :invalid="Boolean(error)"
          :model-value="modelValue === null || modelValue === undefined ? '' : String(modelValue)"
          type="number"
          @update:model-value="emitNumber"
        />
        <span v-if="unit" class="ctl__unit">{{ unit }}</span>
      </div>

      <SettingsSwitch
        v-else-if="setting.type === 'bool'"
        :disabled="disabled"
        :label="t(`${KEY}.keys.${slug}.label`)"
        :model-value="Boolean(modelValue)"
        @update:model-value="$emit('update:modelValue', $event)"
      />

      <SettingsSegmented
        v-else-if="setting.type === 'enum'"
        :disabled="disabled"
        :label="t(`${KEY}.keys.${slug}.label`)"
        :model-value="modelValue"
        :options="enumOptions"
        @update:model-value="$emit('update:modelValue', $event)"
      />

      <!-- A set of allowed values, as chips that switch on and off -->
      <div
        v-else-if="setting.type === 'list'"
        class="chips"
        role="group"
        :aria-label="t(`${KEY}.keys.${slug}.label`)"
      >
        <button
          v-for="option in setting.options || []"
          :key="option"
          type="button"
          class="chip"
          :class="{ 'is-on': listValue.includes(option) }"
          :aria-pressed="listValue.includes(option) ? 'true' : 'false'"
          :disabled="disabled"
          @click="toggle(option)"
        >
          <i
            :class="listValue.includes(option) ? 'bi bi-check2' : 'bi bi-plus'"
            aria-hidden="true"
          ></i>
          <span dir="ltr">.{{ option }}</span>
        </button>
      </div>

      <SettingsInput
        v-else
        :described-by="error ? `${forId}-err` : ''"
        :disabled="disabled"
        :input-id="forId"
        :invalid="Boolean(error)"
        :model-value="modelValue ?? ''"
        :placeholder="t(`${KEY}.keys.${slug}.placeholder`)"
        :type="setting.type === 'email' ? 'email' : 'text'"
        @update:model-value="$emit('update:modelValue', $event)"
      />

      <div class="ctl__meta">
        <transition name="fade">
          <p v-if="error" :id="`${forId}-err`" class="ctl__error" role="alert">
            <i class="bi bi-exclamation-circle" aria-hidden="true"></i>
            {{ error }}
          </p>
        </transition>
        <span v-if="!setting.is_default && !changed" class="ctl__badge">
          <i class="bi bi-pencil" aria-hidden="true"></i>
          {{ t(`${KEY}.row.custom`) }}
          <button v-if="!disabled" type="button" class="ctl__reset" @click="$emit('reset')">
            {{ t(`${KEY}.row.reset`, { value: defaultText }) }}
          </button>
        </span>
        <span v-else-if="changed" class="ctl__badge ctl__badge--pending">
          <span class="ctl__dot" aria-hidden="true"></span>
          {{ t(`${KEY}.row.changed`) }}
        </span>
      </div>
    </div>
  </SettingsRow>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import SettingsInput from '@/features/user-settings/ui/components/SettingsInput.vue'
import SettingsRow from '@/features/user-settings/ui/components/SettingsRow.vue'
import SettingsSegmented from '@/features/user-settings/ui/components/SettingsSegmented.vue'
import SettingsSwitch from '@/features/user-settings/ui/components/SettingsSwitch.vue'

const KEY = 'system.settings'

const props = defineProps({
  /** One setting as `/admin/settings` describes it. */
  setting: { type: Object, required: true },
  modelValue: { type: [String, Number, Boolean, Array], default: null },
  error: { type: String, default: '' },
  disabled: { type: Boolean, default: false },
  index: { type: Number, default: 0 },
})

const emit = defineEmits(['update:modelValue', 'reset'])

const { t, te } = useI18n()

/** "security.max_login_attempts" → "security_max_login_attempts" for i18n keys. */
const slug = computed(() => props.setting.key.replace(/\./g, '_'))
const forId = computed(() => `setting-${slug.value}`)
const align = computed(() =>
  props.setting.type === 'bool' ? 'inline' : props.setting.type === 'enum' ? 'end' : 'fill',
)

const unit = computed(() =>
  te(`${KEY}.keys.${slug.value}.unit`) ? t(`${KEY}.keys.${slug.value}.unit`) : '',
)

const hintText = computed(() => {
  const parts = []
  if (te(`${KEY}.keys.${slug.value}.hint`)) parts.push(t(`${KEY}.keys.${slug.value}.hint`))
  if (props.setting.type === 'int' && props.setting.min !== null && props.setting.max !== null) {
    parts.push(t(`${KEY}.row.range`, { min: props.setting.min, max: props.setting.max }))
  }
  return parts.join(' ')
})

const enumOptions = computed(() =>
  (props.setting.options || []).map((value) => ({
    value,
    label: t(`${KEY}.keys.${slug.value}.options.${value}`),
  })),
)

const listValue = computed(() => (Array.isArray(props.modelValue) ? props.modelValue : []))

const changed = computed(
  () => JSON.stringify(props.modelValue ?? null) !== JSON.stringify(props.setting.value ?? null),
)

const defaultText = computed(() => {
  const value = props.setting.default
  if (props.setting.type === 'bool') return value ? t(`${KEY}.row.on`) : t(`${KEY}.row.off`)
  if (props.setting.type === 'enum') return t(`${KEY}.keys.${slug.value}.options.${value}`)
  if (Array.isArray(value)) return value.join(', ')
  if (value === '' || value === null) return t(`${KEY}.row.empty`)
  return String(value)
})

function emitNumber(value) {
  emit('update:modelValue', value === '' ? '' : Number(value))
}

function toggle(option) {
  const next = listValue.value.includes(option)
    ? listValue.value.filter((item) => item !== option)
    : [...listValue.value, option]
  emit('update:modelValue', next)
}
</script>

<style scoped>
.ctl {
  display: grid;
  gap: 6px;
  min-width: 0;
}

.ctl__number {
  display: flex;
  align-items: center;
  gap: 10px;
}

.ctl__number :deep(.inp) {
  flex: 0 1 160px;
}

.ctl__unit {
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: var(--ot-text-muted);
}

.chips {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.chip {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  padding: 5px 11px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: var(--ot-text-muted);
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    border-color var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-fast) var(--ot-ease-spring);
}

.chip:hover:not(:disabled) {
  transform: translateY(-1px);
  border-color: var(--ot-brand-300);
}

.chip.is-on {
  border-color: color-mix(in srgb, var(--ot-brand-500) 40%, transparent);
  background: color-mix(in srgb, var(--ot-brand-500) 10%, var(--ot-surface));
  color: var(--ot-brand-700);
}

.chip:disabled {
  cursor: not-allowed;
  opacity: 0.6;
}

.ctl__meta {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px 12px;
  min-height: 0;
}

.ctl__meta:empty {
  display: none;
}

.ctl__error {
  display: flex;
  align-items: center;
  gap: 5px;
  margin: 0;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: #be123c;
}

.ctl__badge {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  font-size: 0.7rem;
  font-weight: 700;
  color: var(--ot-brand-700);
}

.ctl__badge--pending {
  color: #b45309;
}

.ctl__dot {
  width: 6px;
  height: 6px;
  border-radius: 50%;
  background: var(--ot-amber);
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--ot-amber) 25%, transparent);
}

.ctl__reset {
  padding: 0;
  border: 0;
  background: none;
  font: inherit;
  color: var(--ot-text-muted);
  text-decoration: underline;
  text-underline-offset: 3px;
  cursor: pointer;
}

.ctl__reset:hover {
  color: var(--ot-brand-700);
}

.fade-enter-active,
.fade-leave-active {
  transition: opacity var(--ot-d-fast) var(--ot-ease);
}

.fade-enter-from,
.fade-leave-to {
  opacity: 0;
}
</style>
