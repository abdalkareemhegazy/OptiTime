<template>
  <span
    class="vst"
    :class="[`is-${status}`, { 'is-small': small }]"
    :title="hint ? statusHint : null"
  >
    <i :class="STATUS_ICONS[status] || 'bi bi-circle'" aria-hidden="true"></i>
    {{ te(`${KEY}.statuses.${status}`) ? t(`${KEY}.statuses.${status}`) : status }}
  </span>
</template>

<script setup>
/** A version's status as a coloured chip: draft, awaiting approval, returned, approved, published, archived. */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { KEY, STATUS_ICONS } from '@/features/schedule-versions/lib/versions'

const props = defineProps({
  status: { type: String, default: 'draft' },
  small: { type: Boolean, default: false },
  /** The status's meaning as the chip's tooltip. */
  hint: { type: Boolean, default: false },
})

const { t, te } = useI18n()

const statusHint = computed(() =>
  te(`${KEY}.statusHints.${props.status}`) ? t(`${KEY}.statusHints.${props.status}`) : '',
)
</script>

<style scoped>
.vst {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  height: 26px;
  padding: 0 10px;
  border-radius: var(--ot-r-pill);
  font-size: var(--ot-t-xs);
  font-weight: 600;
  white-space: nowrap;
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
}

.vst.is-small {
  height: 22px;
  padding: 0 8px;
  font-size: var(--ot-t-2xs);
}

.vst.is-draft {
  background: color-mix(in srgb, #6366f1 12%, transparent);
  color: #4338ca;
}

.vst.is-submitted {
  background: color-mix(in srgb, var(--ot-amber) 16%, transparent);
  color: #b45309;
}

.vst.is-returned {
  background: color-mix(in srgb, #e11d48 12%, transparent);
  color: #be123c;
}

.vst.is-approved {
  background: color-mix(in srgb, #0d9488 14%, transparent);
  color: #0f766e;
}

.vst.is-published {
  background: color-mix(in srgb, var(--ot-emerald) 16%, transparent);
  color: #047857;
}

.vst.is-archived {
  background: var(--ot-surface-3);
  color: var(--ot-text-faint);
}

.vst.is-submitted i {
  animation: nudge 2.4s var(--ot-ease-in-out) infinite;
}

@keyframes nudge {
  50% {
    transform: translateX(2px);
  }
}

html[dir='rtl'] .vst.is-submitted i {
  transform: scaleX(-1);
  animation: none;
}

@media (prefers-reduced-motion: reduce) {
  .vst.is-submitted i {
    animation: none;
  }
}
</style>
