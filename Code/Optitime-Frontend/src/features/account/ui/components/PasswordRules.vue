<template>
  <div class="rules" :style="{ '--tone': TONES[strength] }">
    <div class="rules__meter">
      <span class="rules__bars" aria-hidden="true">
        <i
          v-for="step in 4"
          :key="step"
          :class="{ 'is-on': strength >= step }"
          :style="{ '--i': step }"
        ></i>
      </span>
      <span v-if="strength" class="rules__level">
        {{ t(`account.password.strength.${LEVELS[strength]}`) }}
      </span>
    </div>
    <ul class="rules__list" :aria-label="t('account.password.rules.label')">
      <li v-for="(met, key) in checks" :key="key" :class="{ 'is-met': met }">
        <i :class="met ? 'bi bi-check-circle-fill' : 'bi bi-circle'" aria-hidden="true"></i>
        {{ t(`account.password.rules.${key}`, { length: lengthWords }) }}
      </li>
    </ul>
    <!-- Only the server knows the history; said here so it is no surprise. -->
    <p class="rules__history">{{ t('account.password.rules.different') }}</p>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  passwordChecks,
  passwordLengthWords,
  passwordStrength,
} from '@/features/account/lib/passwordRules'

/** What a new password must hold, ticked as it is written, and how strong it is so far. */
const props = defineProps({
  value: { type: String, default: '' },
})

const LEVELS = ['', 'weak', 'fair', 'good', 'strong']
const TONES = ['', '--ot-danger', '--ot-warning', '--ot-brand-500', '--ot-success'].map(
  (token) => token && `var(${token})`,
)

const { t } = useI18n()

const lengthWords = computed(() => passwordLengthWords(t))
const checks = computed(() => passwordChecks(props.value))
const strength = computed(() => passwordStrength(props.value))
</script>

<style scoped>
.rules {
  display: grid;
  gap: var(--ot-s-2);
  font-size: var(--ot-t-xs);
  line-height: var(--ot-lh-snug);
}

.rules__meter {
  display: flex;
  align-items: center;
  gap: var(--ot-s-3);
  block-size: 1.6em;
}

.rules__bars {
  flex: 1;
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: var(--ot-s-1);
}

.rules__bars i {
  position: relative;
  block-size: var(--ot-s-1);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  box-shadow: inset 0 0 0 1px var(--ot-border);
  overflow: hidden;
}

/* One part after another, the way the page reads. */
.rules__bars i::after {
  content: '';
  position: absolute;
  inset: 0;
  background: var(--tone);
  transform: translateX(calc(var(--ot-dir) * 101%));
  transition: transform var(--ot-d-slow) var(--ot-ease-out) calc(var(--i) * var(--ot-stagger));
}

.rules__bars i.is-on::after {
  transform: none;
}

.rules__level {
  min-inline-size: 4em;
  font-weight: 600;
  color: var(--tone);
  text-align: end;
}

.rules__list {
  display: flex;
  flex-wrap: wrap;
  gap: var(--ot-s-1) var(--ot-s-4);
  margin: 0;
  padding: 0;
  list-style: none;
  color: var(--ot-text-muted);
}

.rules__list li {
  display: inline-flex;
  align-items: center;
  gap: var(--ot-s-1);
  transition: color var(--ot-d-base) var(--ot-ease);
}

.rules__list i {
  color: var(--ot-border-control);
  transition: color var(--ot-d-base) var(--ot-ease);
}

.rules__list .is-met,
.rules__list .is-met i {
  color: var(--ot-success);
}

.rules__history {
  margin: 0;
  color: var(--ot-text-faint);
}
</style>
