<template>
  <ul class="rules" :aria-label="t('account.password.next')">
    <li
      v-for="rule in rules"
      :key="rule.key"
      class="rules__item"
      :class="{ 'is-met': rule.met, 'is-server': rule.server }"
    >
      <span class="rules__mark" aria-hidden="true">
        <i
          :class="rule.server ? 'bi bi-clock-history' : rule.met ? 'bi bi-check-lg' : 'bi bi-dot'"
        ></i>
      </span>
      <span>{{ t(`account.password.rules.${rule.key}`, { count: minLength }) }}</span>
    </li>
  </ul>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { passwordChecks, passwordMinLength } from '@/features/account/lib/passwordRules'

const props = defineProps({
  value: { type: String, default: '' },
})

const { t } = useI18n()

const minLength = computed(() => passwordMinLength())

const rules = computed(() => {
  const checks = passwordChecks(props.value)
  return [
    { key: 'length', met: checks.length },
    { key: 'letters', met: checks.letters },
    { key: 'numbers', met: checks.numbers },
    // Only the server knows the history; shown so it is no surprise.
    { key: 'different', met: false, server: true },
  ]
})
</script>

<style scoped>
.rules {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 6px var(--ot-s-4);
  margin: 0;
  padding: 0;
  list-style: none;
}

.rules__item {
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
  transition: color var(--ot-d-base) var(--ot-ease);
}

.rules__mark {
  display: grid;
  place-items: center;
  width: 18px;
  height: 18px;
  flex-shrink: 0;
  border-radius: 50%;
  background: var(--ot-surface-2);
  border: 1px solid var(--ot-border);
  font-size: 11px;
  transition:
    background var(--ot-d-base) var(--ot-ease),
    border-color var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-out);
}

.rules__item.is-met {
  color: var(--ot-success);
}

.rules__item.is-met .rules__mark {
  background: color-mix(in srgb, var(--ot-success) 16%, transparent);
  border-color: color-mix(in srgb, var(--ot-success) 50%, transparent);
  color: var(--ot-success);
  transform: scale(1.08);
}

.rules__item.is-server {
  color: var(--ot-text-faint);
}

@media (max-width: 420px) {
  .rules {
    grid-template-columns: minmax(0, 1fr);
  }
}
</style>
