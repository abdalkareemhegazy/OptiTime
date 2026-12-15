<template>
  <nav v-if="terms.length > 1" class="tp" :aria-label="t(`${KEY}.terms.label`)">
    <button
      v-for="item in terms"
      :key="item.id"
      type="button"
      class="tp__term"
      :class="{ 'is-on': item.id === current }"
      :aria-current="item.id === current ? 'true' : undefined"
      :disabled="disabled"
      @click="$emit('pick', item.id)"
    >
      <i
        class="tp__lock"
        :class="item.entry?.open ? 'bi bi-unlock' : 'bi bi-lock'"
        :title="item.entry?.open ? t(`${KEY}.terms.open`) : t(`${KEY}.terms.shut`)"
        aria-hidden="true"
      ></i>
      <span class="tp__name">{{ localName(item) }}</span>
      <span class="tp__mine" :class="`is-${item.mine?.status ?? 'none'}`">
        {{ t(`${KEY}.status.short.${item.mine?.status ?? 'none'}`) }}
      </span>
    </button>
  </nav>
</template>

<script setup>
/**
 * The terms a teacher can give their week for, each with where theirs stands
 * (handed in, a draft, not started) and whether it takes availability now.
 */
import { useI18n } from 'vue-i18n'
import { KEY } from '@/features/instructor-preferences/lib/availability'
import { localName } from '@/lib/names'

defineProps({
  terms: { type: Array, default: () => [] },
  current: { type: String, default: '' },
  disabled: { type: Boolean, default: false },
})

defineEmits(['pick'])

const { t } = useI18n()
</script>

<style scoped>
.tp {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.tp__term {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  min-width: 0;
  max-width: 100%;
  height: 40px;
  padding: 0 14px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  color: var(--ot-text);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  cursor: pointer;
  transition:
    border-color var(--ot-d-fast) var(--ot-ease),
    box-shadow var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-fast) var(--ot-ease-spring);
}

.tp__term:hover:not(:disabled) {
  transform: translateY(-1px);
  border-color: var(--ot-border-strong);
}

.tp__term.is-on {
  border-color: color-mix(in srgb, var(--ot-emerald) 55%, transparent);
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--ot-emerald) 16%, transparent);
}

.tp__term:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.tp__lock {
  flex: none;
  font-size: 11px;
  color: var(--ot-text-faint);
}

.tp__term.is-on .tp__lock {
  color: #047857;
}

.tp__name {
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.tp__mine {
  flex: none;
  padding: 2px 8px;
  border-radius: var(--ot-r-pill);
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
}

.tp__mine.is-submitted {
  background: color-mix(in srgb, var(--ot-emerald) 15%, transparent);
  color: #047857;
}

.tp__mine.is-draft {
  background: color-mix(in srgb, var(--ot-amber) 18%, transparent);
  color: #92400e;
}

@media (prefers-reduced-motion: reduce) {
  .tp__term:hover:not(:disabled) {
    transform: none;
  }
}
</style>
