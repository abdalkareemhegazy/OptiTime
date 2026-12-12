<template>
  <component
    :is="to ? 'RouterLink' : 'div'"
    :to="to || undefined"
    class="tile"
    :style="{ '--i': index, '--tint': tint }"
  >
    <span class="tile__wash" aria-hidden="true"></span>

    <span class="tile__icon"><i :class="icon" aria-hidden="true"></i></span>

    <span class="tile__value">
      <AppCountUp :value="value" :delay="200 + index * 110" />
    </span>

    <span class="tile__label">{{ label }}</span>
    <span v-if="hint" class="tile__hint">{{ hint }}</span>

    <i v-if="to" class="bi bi-arrow-right-short tile__go" aria-hidden="true"></i>
  </component>
</template>

<script setup>
// RouterLink is registered globally by vue-router, so the dynamic
// `:is` below resolves it by name without an import.
import AppCountUp from '@/components/common/AppCountUp.vue'

defineProps({
  icon: { type: String, required: true },
  value: { type: Number, default: 0 },
  label: { type: String, required: true },
  hint: { type: String, default: '' },
  tint: { type: String, default: 'var(--ot-brand-500)' },
  to: { type: [String, Object], default: null },
  index: { type: Number, default: 0 },
})
</script>

<style scoped>
.tile {
  position: relative;
  display: flex;
  flex-direction: column;
  gap: 2px;
  padding: clamp(14px, 1.5vw, 20px);
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface);
  border: 1px solid var(--ot-border);
  box-shadow: var(--ot-shadow-sm);
  text-decoration: none;
  color: inherit;
  overflow: hidden;
  transition:
    transform var(--ot-d-base) var(--ot-ease-out),
    box-shadow var(--ot-d-base) var(--ot-ease),
    border-color var(--ot-d-base) var(--ot-ease);
  animation: tile-in 680ms var(--ot-ease-out) both calc(60ms + var(--i) * 80ms);
}

@keyframes tile-in {
  0% {
    opacity: 0;
    transform: translateY(16px) scale(0.97);
  }
  100% {
    opacity: 1;
    transform: translateY(0) scale(1);
  }
}

.tile__wash {
  position: absolute;
  inset: 0;
  background: radial-gradient(
    120% 90% at 100% 0%,
    color-mix(in srgb, var(--tint) 14%, transparent),
    transparent 62%
  );
  opacity: 0;
  transition: opacity var(--ot-d-base) var(--ot-ease);
}

a.tile:hover,
.tile:hover {
  transform: translateY(-4px);
  border-color: color-mix(in srgb, var(--tint) 40%, transparent);
  box-shadow: var(--ot-shadow-md);
}

.tile:hover .tile__wash {
  opacity: 1;
}

.tile__icon {
  position: relative;
  display: grid;
  place-items: center;
  width: 38px;
  height: 38px;
  margin-bottom: var(--ot-s-3);
  border-radius: 12px;
  background: color-mix(in srgb, var(--tint) 13%, transparent);
  color: var(--tint);
  font-size: 17px;
  transition: transform var(--ot-d-base) var(--ot-ease-spring);
}

.tile:hover .tile__icon {
  transform: scale(1.1) rotate(-6deg);
}

.tile__value {
  position: relative;
  font-size: clamp(1.5rem, 2.1vw, 1.95rem);
  font-weight: 800;
  letter-spacing: -0.035em;
  color: var(--ot-text);
  line-height: 1.05;
}

.tile__label {
  position: relative;
  font-size: var(--ot-t-sm);
  font-weight: 700;
  color: var(--ot-text-muted);
}

.tile__hint {
  position: relative;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
}

.tile__go {
  position: absolute;
  top: 14px;
  inset-inline-end: 12px;
  font-size: 20px;
  color: var(--tint);
  opacity: 0;
  transform: translateX(-6px);
  transition:
    opacity var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-spring);
}

html[dir='rtl'] .tile__go {
  transform: translateX(6px) rotate(180deg);
}

.tile:hover .tile__go {
  opacity: 1;
  transform: translateX(0);
}

html[dir='rtl'] .tile:hover .tile__go {
  transform: translateX(0) rotate(180deg);
}

@media (prefers-reduced-motion: reduce) {
  .tile {
    animation: none;
  }

  .tile:hover {
    transform: none;
  }

  .tile:hover .tile__icon {
    transform: none;
  }
}
</style>
