<template>
  <aside class="sp" :aria-label="t(`${KEY}.panel.label`)">
    <div class="sp__tabs" role="tablist">
      <button
        v-for="tab in tabs"
        :key="tab.key"
        type="button"
        role="tab"
        class="sp__tab"
        :class="[{ 'is-on': modelValue === tab.key }, tab.tone ? `is-${tab.tone}` : '']"
        :aria-selected="modelValue === tab.key ? 'true' : 'false'"
        :title="tab.label"
        @click="$emit('update:modelValue', tab.key)"
      >
        <i :class="tab.icon" aria-hidden="true"></i>
        <span class="sp__tab-label">{{ tab.label }}</span>
        <small v-if="tab.badge" class="sp__badge">{{ tab.badge }}</small>
      </button>
      <button
        type="button"
        class="sp__close"
        :title="t(`${KEY}.panel.close`)"
        :aria-label="t(`${KEY}.panel.close`)"
        @click="$emit('close')"
      >
        <i class="bi bi-layout-sidebar-inset-reverse" aria-hidden="true"></i>
      </button>
    </div>
    <div class="sp__body">
      <slot :name="modelValue"></slot>
    </div>
  </aside>
</template>

<script setup>
/**
 * The studio's side panel: the lecture picked, the week's problems, its
 * figures, and the generator — one at a time, each a tab.
 */
import { useI18n } from 'vue-i18n'

const KEY = 'pages.timetableStudio'

defineProps({
  /** [{ key, icon, label, badge?, tone? }] */
  tabs: { type: Array, default: () => [] },
  modelValue: { type: String, default: '' },
})

defineEmits(['update:modelValue', 'close'])

const { t } = useI18n()
</script>

<style scoped>
.sp {
  display: flex;
  flex-direction: column;
  min-width: 0;
  min-height: 0;
  overflow: hidden;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-sm);
}

.sp__tabs {
  display: flex;
  align-items: stretch;
  gap: 2px;
  padding: 6px;
  border-bottom: 1px solid var(--ot-border);
  background: color-mix(in srgb, var(--ot-surface) 90%, var(--ot-brand-50));
}

.sp__tab {
  position: relative;
  display: inline-flex;
  flex: 1 1 0;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 2px;
  min-width: 0;
  padding: 6px 4px;
  border: 0;
  border-radius: 12px;
  background: transparent;
  font: inherit;
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: var(--ot-text-muted);
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease);
}

.sp__tab i {
  font-size: var(--ot-t-base);
}

.sp__tab-label {
  max-width: 100%;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.sp__tab:hover {
  color: var(--ot-text);
}

.sp__tab.is-on {
  background: var(--ot-surface);
  color: var(--ot-brand-700, #4a32cf);
  box-shadow: 0 2px 10px -4px rgba(40, 30, 120, 0.35);
}

.sp__tab:focus-visible,
.sp__close:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.sp__badge {
  position: absolute;
  top: 2px;
  inset-inline-end: 6px;
  min-width: 18px;
  padding: 0 5px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-brand-500);
  color: #fff;
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  line-height: var(--ot-lh-snug);
}

.sp__tab.is-critical .sp__badge {
  background: #d03b3b;
}

.sp__tab.is-good .sp__badge {
  background: #0ca30c;
}

.sp__close {
  display: grid;
  flex: none;
  place-items: center;
  width: 34px;
  border: 0;
  border-radius: 12px;
  background: transparent;
  color: var(--ot-text-faint);
  cursor: pointer;
}

.sp__close:hover {
  background: var(--ot-surface-2, #f7f8fd);
  color: var(--ot-text);
}

.sp__body {
  flex: 1 1 auto;
  min-height: 0;
  overflow: auto;
  scrollbar-width: thin;
}

@media (prefers-reduced-motion: reduce) {
  .sp__tab {
    transition: none;
  }
}
</style>
