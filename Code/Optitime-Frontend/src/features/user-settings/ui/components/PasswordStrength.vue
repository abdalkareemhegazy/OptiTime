<template>
  <div class="ps" :style="{ '--tone': tone }">
    <div class="ps__bar">
      <div class="ps__meter" aria-hidden="true">
        <span
          v-for="step in 4"
          :key="step"
          class="ps__seg"
          :class="{ 'is-on': score >= step }"
          :style="{ '--i': step - 1 }"
        ></span>
      </div>
      <transition name="ps-swap" mode="out-in">
        <span :key="levelKey" class="ps__level">
          {{ t(`pages.userSettings.strength.levels.${levelKey}`) }}
        </span>
      </transition>
    </div>

    <ul class="ps__rules" :aria-label="t('pages.userSettings.strength.label')">
      <li v-for="rule in rules" :key="rule.key" class="ps__rule" :class="{ 'is-met': rule.met }">
        <span class="ps__tick" aria-hidden="true">
          <i class="bi bi-check" />
        </span>
        {{ t(`pages.userSettings.strength.rules.${rule.key}`) }}
      </li>
    </ul>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

const props = defineProps({
  password: { type: String, default: '' },
})

const { t } = useI18n()

const rules = computed(() => {
  const value = props.password || ''
  return [
    { key: 'length', met: value.length >= 8 },
    { key: 'case', met: /[a-z]/.test(value) && /[A-Z]/.test(value) },
    { key: 'digit', met: /\d/.test(value) },
    { key: 'symbol', met: /[^\w\s]/.test(value) },
  ]
})

const score = computed(() => (props.password ? rules.value.filter((rule) => rule.met).length : 0))

const levelKey = computed(() => {
  if (!props.password) return 'empty'
  return ['weak', 'weak', 'fair', 'good', 'strong'][score.value]
})

const tone = computed(() => {
  if (!props.password) return 'var(--ot-text-faint)'
  return [
    'var(--ot-danger)',
    'var(--ot-danger)',
    'var(--ot-amber)',
    'var(--ot-brand-500)',
    'var(--ot-emerald)',
  ][score.value]
})
</script>

<style scoped>
.ps {
  display: grid;
  gap: 10px;
}

.ps__bar {
  display: flex;
  align-items: center;
  gap: 12px;
}

.ps__meter {
  flex: 1;
  display: grid;
  grid-template-columns: repeat(4, 1fr);
  gap: 5px;
}

.ps__seg {
  position: relative;
  height: 5px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-border);
  overflow: hidden;
}

/* Each lit segment fills from the reading edge, one after another. */
.ps__seg::after {
  content: '';
  position: absolute;
  inset: 0;
  border-radius: inherit;
  background: var(--tone);
  transform: scaleX(0);
  transform-origin: left center;
  transition:
    transform var(--ot-d-slow) var(--ot-ease-spring),
    background var(--ot-d-base) var(--ot-ease);
  transition-delay: calc(var(--i) * 50ms);
}

html[dir='rtl'] .ps__seg::after {
  transform-origin: right center;
}

.ps__seg.is-on::after {
  transform: scaleX(1);
}

.ps__level {
  min-width: 64px;
  font-size: var(--ot-t-xs);
  font-weight: 800;
  text-align: end;
  color: var(--tone);
  transition: color var(--ot-d-base) var(--ot-ease);
}

.ps__rules {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 6px 14px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.ps__rule {
  display: flex;
  align-items: center;
  gap: 7px;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-faint);
  transition: color var(--ot-d-base) var(--ot-ease);
}

.ps__rule.is-met {
  color: var(--ot-text-muted);
}

.ps__tick {
  display: grid;
  place-items: center;
  width: 16px;
  height: 16px;
  flex-shrink: 0;
  border-radius: 50%;
  border: 1.5px solid var(--ot-border-strong);
  color: transparent;
  font-size: 13px;
  transition:
    background var(--ot-d-base) var(--ot-ease),
    border-color var(--ot-d-base) var(--ot-ease),
    color var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-slow) var(--ot-ease-spring);
}

.ps__rule.is-met .ps__tick {
  background: var(--ot-emerald);
  border-color: var(--ot-emerald);
  color: #fff;
  transform: scale(1.12);
}

.ps-swap-enter-active,
.ps-swap-leave-active {
  transition:
    opacity var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-fast) var(--ot-ease-out);
}

.ps-swap-enter-from {
  opacity: 0;
  transform: translateY(5px);
}

.ps-swap-leave-to {
  opacity: 0;
  transform: translateY(-5px);
}

@media (max-width: 420px) {
  .ps__rules {
    grid-template-columns: minmax(0, 1fr);
  }
}
</style>
