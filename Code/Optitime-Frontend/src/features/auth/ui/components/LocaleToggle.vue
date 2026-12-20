<template>
  <div class="locale" role="group" :aria-label="t('common.language')">
    <span
      class="locale__thumb"
      :class="{ 'is-second': uiStore.locale === 'en' }"
      aria-hidden="true"
    ></span>
    <button
      v-for="option in OPTIONS"
      :key="option.locale"
      type="button"
      class="locale__option"
      :lang="option.locale"
      :aria-pressed="uiStore.locale === option.locale"
      @click="uiStore.setLocale(option.locale)"
    >
      {{ option.name }}
    </button>
  </div>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import { useUiStore } from '@/store/ui.store'

/** Each language by its own name, so whoever reads only one finds it. */
const OPTIONS = [
  { locale: 'ar', name: 'العربية' },
  { locale: 'en', name: 'English' },
]

const { t } = useI18n()
const uiStore = useUiStore()
</script>

<style scoped>
.locale {
  position: relative;
  display: inline-grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  padding: var(--ot-s-1);
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
}

/* The chosen language stands on a sheet that slides to it, the way the page reads. */
.locale__thumb {
  position: absolute;
  inset-block: var(--ot-s-1);
  inset-inline-start: var(--ot-s-1);
  inline-size: calc(50% - var(--ot-s-1));
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-sm);
  transition: transform var(--ot-d-base) var(--ot-ease-in-out);
}

.locale__thumb.is-second {
  transform: translateX(calc(var(--ot-dir) * -100%));
}

.locale__option {
  position: relative;
  min-block-size: var(--ot-control-sm);
  padding-inline: var(--ot-s-4);
  border: 0;
  border-radius: var(--ot-r-pill);
  background: none;
  font: 600 var(--ot-t-xs) / var(--ot-lh-snug) var(--ot-font-ui);
  color: var(--ot-text-muted);
  cursor: pointer;
  transition: color var(--ot-d-base) var(--ot-ease);
}

.locale__option[aria-pressed='true'] {
  color: var(--ot-brand-700);
}

.locale__option:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}
</style>
