<template>
  <div class="locale" role="group" :aria-label="t('common.language')">
    <span class="locale__thumb" :style="{ '--index': activeIndex }" aria-hidden="true"></span>

    <button
      v-for="option in options"
      :key="option.value"
      type="button"
      class="locale__option"
      :class="{ 'is-active': uiStore.locale === option.value }"
      :aria-pressed="uiStore.locale === option.value"
      @click="uiStore.setLocale(option.value)"
    >
      <span class="locale__code">{{ option.code }}</span>
      <span class="locale__name">{{ t(option.labelKey) }}</span>
    </button>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useUiStore } from '@/store/ui.store'

const { t } = useI18n()
const uiStore = useUiStore()

const options = [
  { value: 'ar', code: 'ع', labelKey: 'common.arabic' },
  { value: 'en', code: 'EN', labelKey: 'common.english' },
]

const activeIndex = computed(() => options.findIndex((option) => option.value === uiStore.locale))
</script>

<style scoped>
.locale {
  position: relative;
  display: inline-grid;
  grid-template-columns: repeat(2, 1fr);
  gap: 2px;
  padding: 4px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-glass-strong);
  border: 1px solid var(--ot-border);
  box-shadow: var(--ot-shadow-sm);
  backdrop-filter: blur(14px);
  -webkit-backdrop-filter: blur(14px);
}

.locale__thumb {
  position: absolute;
  top: 4px;
  bottom: 4px;
  inset-inline-start: 4px;
  width: calc(50% - 4px);
  border-radius: var(--ot-r-pill);
  background: linear-gradient(120deg, var(--ot-brand-500), var(--ot-brand-700));
  box-shadow: var(--ot-shadow-glow-soft);
  transform: translateX(calc(var(--index) * 100%));
  transition: transform var(--ot-d-base) var(--ot-ease-spring);
}

html[dir='rtl'] .locale__thumb {
  transform: translateX(calc(var(--index) * -100%));
}

.locale__option {
  position: relative;
  z-index: 1;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  padding: 7px 14px;
  border: none;
  border-radius: var(--ot-r-pill);
  background: transparent;
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: var(--ot-text-faint);
  cursor: pointer;
  white-space: nowrap;
  transition: color var(--ot-d-base) var(--ot-ease);
}

.locale__option:hover:not(.is-active) {
  color: var(--ot-text-muted);
}

.locale__option.is-active {
  color: #fff;
}

.locale__code {
  font-weight: 800;
  opacity: 0.75;
}

.locale__option.is-active .locale__code {
  opacity: 1;
}

.locale__option:focus-visible {
  outline: 2px solid var(--ot-brand-500);
  outline-offset: 2px;
}

.sr-only {
  position: absolute;
  width: 1px;
  height: 1px;
  overflow: hidden;
  clip: rect(0 0 0 0);
  white-space: nowrap;
}

@media (hover: none) {
  .locale__option {
    min-height: 40px;
    padding-inline: 18px;
  }
}

@media (max-width: 400px) {
  .locale__name {
    display: none;
  }
}

@media (prefers-reduced-motion: reduce) {
  .locale__thumb {
    transition: none;
  }
}
</style>
